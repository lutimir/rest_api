<?php
/**
 * ==========================================================================
 * private/import.php — Import CSV dát a správa olympijských záznamov [BOD 2]
 * ==========================================================================
 *
 * ÚČEL:
 *   Privátna stránka (len pre prihlásených) na:
 *   1) Nahrávanie 2 CSV súborov (OHH + športovci) do databázy
 *   2) Vymazanie všetkých olympijských dát (cez clear_data.php)
 *
 * ZODPOVEDÁ ZA BODY:
 *   (2) — „Dynamický import dát z CSV" (fgetcsv, INSERT do DB)
 *   (1) — Tabuľky s cudzími kľúčmi (countries, olympic_games, athletes,
 *          disciplines, medal_types, athlete_medals)
 *   (6) — Prístup len pre prihlásených (auth_check.php)
 *   (5) — Flash správy po akcii (import/vymazanie)
 *
 * KONCEPT — CSV (Comma-Separated Values):
 *   Textový súbor kde každý riadok = 1 záznam, stĺpce oddelené čiarkami.
 *   Prvý riadok = hlavičky (názvy stĺpcov).
 *   fgetcsv() — PHP funkcia na čítanie CSV riadok po riadku.
 *
 * KONCEPT — multipart/form-data:
 *   Keď formulár obsahuje <input type="file">, musí mať enctype="multipart/form-data".
 *   Server prijme súbor do $_FILES['csv_file'] aj s tmp_name, size, error...
 *
 * KONCEPT — require_once:
 *   Načíta súbor JEDENKRÁT. Ak bol už načítaný, preskočí.
 *   Používame na zdieľané funkcie (db_helpers) a komponenty (head, navbar).
 */

// Načítame konfiguráciu (DB, session)
require_once __DIR__ . '/../config.php';

// Kontrola prihlásenia — ak nie je user_id, redirect na login [BOD 6]
require_once __DIR__ . '/../includes/auth_check.php';

// Pomocné funkcie na prácu s DB [BOD 1, 2]
require_once __DIR__ . '/../includes/db_helpers.php';

// Pripojíme sa k databáze
$conn = connectDatabase($hostname, $database, $username, $password);

// Premenné pre výsledok operácie (zobrazenie alertu)
$message = '';      // Text správy
$messageType = '';  // 'success' alebo 'error' (pre farbu alertu)

/**
 * Pomocná funkcia na načítanie CSV hlavičiek a dát.
 * Vyčistí BOM, prázdne stĺpce a vráti pole asociatívnych polí.
 *
 * @param  string $filePath  — cesta k CSV súboru
 * @param  string $delimiter — oddeľovač
 * @return array              — [headers, handle, headerCount]
 */
function openCsvWithHeaders(string $filePath, string $delimiter): array {
    $handle = fopen($filePath, 'r');
    $headers = fgetcsv($handle, 0, $delimiter);

    // Odstránenie BOM znaku (Byte Order Mark)
    if ($headers) {
        $headers[0] = ltrim($headers[0], "\xEF\xBB\xBF");
    }

    // Čistenie prázdnych stĺpcov z CSV (Excel pridáva extra stĺpce)
    if ($headers) {
        $headers = array_values(array_filter($headers, function($h) {
            return trim($h) !== '';
        }));
    }

    return [$headers, $handle, count($headers)];
}

// ==========================================================================
// SPRACOVANIE POST — Import 2 CSV súborov [BOD 2]
// ==========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    /**
     * KONCEPT — $_FILES['...']['error'] — PHP upload chybové kódy:
     *   0 = UPLOAD_ERR_OK         — žiadna chyba, súbor bol úspešne nahraný
     *   1 = UPLOAD_ERR_INI_SIZE   — súbor prekračuje upload_max_filesize v php.ini
     *   2 = UPLOAD_ERR_FORM_SIZE  — súbor prekračuje MAX_FILE_SIZE v HTML formulári
     *   3 = UPLOAD_ERR_PARTIAL    — súbor bol nahraný len čiastočne (prerušené spojenie)
     *   4 = UPLOAD_ERR_NO_FILE    — žiadny súbor nebol nahraný (prázdny input)
     *   6 = UPLOAD_ERR_NO_TMP_DIR — chýba dočasný priečinok na serveri
     *   7 = UPLOAD_ERR_CANT_WRITE — nepodarilo sa zapísať súbor na disk
     *   8 = UPLOAD_ERR_EXTENSION  — PHP rozšírenie zastavilo nahrávanie
     *   (kód 5 neexistuje — je vynechaný v PHP špecifikácii)
     */
    $uploadErrors = [
        UPLOAD_ERR_INI_SIZE   => 'Súbor je príliš veľký (prekračuje limit servera).',
        UPLOAD_ERR_FORM_SIZE  => 'Súbor je príliš veľký (prekračuje limit formulára).',
        UPLOAD_ERR_PARTIAL    => 'Súbor bol nahraný len čiastočne. Skúste znova.',
        UPLOAD_ERR_NO_TMP_DIR => 'Chyba servera: chýba dočasný priečinok.',
        UPLOAD_ERR_CANT_WRITE => 'Chyba servera: nepodarilo sa zapísať súbor na disk.',
        UPLOAD_ERR_EXTENSION  => 'Nahrávanie bolo zastavené PHP rozšírením.',
    ];

    // Kontrola upload chýb pre oba súbory
    $uploadError = '';
    foreach (['csv_ohh' => 'OHH', 'csv_athletes' => 'Športovci'] as $field => $label) {
        if (isset($_FILES[$field]) && $_FILES[$field]['error'] !== UPLOAD_ERR_OK && $_FILES[$field]['error'] !== UPLOAD_ERR_NO_FILE) {
            $errCode = $_FILES[$field]['error'];
            $errMsg = $uploadErrors[$errCode] ?? "Neznáma chyba pri nahrávaní (kód $errCode).";
            $uploadError .= "$label: $errMsg ";
        }
    }

    if ($uploadError) {
        $message = trim($uploadError);
        $messageType = 'error';
    } else {

    $hasOhh     = isset($_FILES['csv_ohh']) && $_FILES['csv_ohh']['error'] === UPLOAD_ERR_OK;
    $hasPeople  = isset($_FILES['csv_athletes']) && $_FILES['csv_athletes']['error'] === UPLOAD_ERR_OK;

    // Musí byť nahratý aspoň jeden CSV
    if (!$hasOhh && !$hasPeople) {
        $message = 'Nahrajte aspoň jeden CSV súbor.';
        $messageType = 'error';
    } else {

        // Validácia prípon
        $valid = true;
        if ($hasOhh) {
            $ext = strtolower(pathinfo($_FILES['csv_ohh']['name'], PATHINFO_EXTENSION));
            if ($ext !== 'csv') { $valid = false; }
        }
        if ($hasPeople) {
            $ext = strtolower(pathinfo($_FILES['csv_athletes']['name'], PATHINFO_EXTENSION));
            if ($ext !== 'csv') { $valid = false; }
        }

        if (!$valid) {
            $message = 'Povolené sú iba CSV súbory.';
            $messageType = 'error';
        } else {

            $importedOhh   = 0;
            $skippedOhh    = 0;
            $importedPeople = 0;
            $skippedPeople  = 0;

            // ==============================================================
            // KROK 1: Spracovanie OHH.csv (olympijské hry + krajiny)
            // ==============================================================
            if ($hasOhh) {
                $delimiter = detectCsvDelimiter($_FILES['csv_ohh']['tmp_name']);
                [$headers, $handle, $headerCount] = openCsvWithHeaders($_FILES['csv_ohh']['tmp_name'], $delimiter);

                // Validácia hlavičiek — overíme, či súbor obsahuje očakávané stĺpce
                $requiredOhh = ['country', 'code', 'year', 'type', 'city'];
                $missingOhh = array_diff($requiredOhh, $headers);
                if (!empty($missingOhh)) {
                    fclose($handle);
                    $message = 'CSV súbor s olympijskými hrami neobsahuje očakávané stĺpce: '
                             . implode(', ', $missingOhh) . '. Skontrolujte, či ste nevymenili súbory.';
                    $messageType = 'error';
                    $hasOhh = false;
                    $hasPeople = false; // Zastavíme aj druhý import
                }
            }

            if ($hasOhh) {
                $consecutiveEmpty = 0;

                while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
                    $row = array_slice($row, 0, $headerCount);

                    // Prázdny riadok — počítame za sebou idúce
                    if (trim(implode('', $row)) === '') {
                        $consecutiveEmpty++;
                        // Ak viac ako 2 prázdne riadky za sebou → koniec súboru (Excel trailing)
                        if ($consecutiveEmpty > 2) break;
                        continue;
                    }
                    $consecutiveEmpty = 0; // Reset počítadla

                    if (count($row) !== $headerCount) { $skippedOhh++; continue; }

                    $data = array_combine($headers, $row);

                    try {
                        // Krajina konania OH (s kódom)
                        $countryId = getOrCreateCountry($conn, trim($data['country']), trim($data['code']));

                        // Olympijské hry
                        getOrCreateGames(
                            $conn,
                            trim($data['year']),
                            trim($data['type']),
                            trim($data['city']),
                            $countryId
                        );

                        $importedOhh++;
                    } catch (PDOException $e) {
                        $skippedOhh++;
                    }
                }
                fclose($handle);
            }

            // ==============================================================
            // KROK 2: Spracovanie people.csv (športovci + medaily)
            // ==============================================================
            if ($hasPeople) {
                $delimiter = detectCsvDelimiter($_FILES['csv_athletes']['tmp_name']);
                [$headers, $handle, $headerCount] = openCsvWithHeaders($_FILES['csv_athletes']['tmp_name'], $delimiter);

                // Validácia hlavičiek — overíme, či súbor obsahuje očakávané stĺpce
                $requiredPeople = ['oh_year', 'oh_type', 'oh_city', 'oh_country', 'name', 'surname'];
                $missingPeople = array_diff($requiredPeople, $headers);
                if (!empty($missingPeople)) {
                    fclose($handle);
                    $message = 'CSV súbor so športovcami neobsahuje očakávané stĺpce: '
                             . implode(', ', $missingPeople) . '. Skontrolujte, či ste nevymenili súbory.';
                    $messageType = 'error';
                    $hasPeople = false;
                }
            }

            if ($hasPeople) {
                $consecutiveEmpty = 0;

                while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
                    $row = array_slice($row, 0, $headerCount);

                    // Prázdny riadok — počítame za sebou idúce
                    if (trim(implode('', $row)) === '') {
                        $consecutiveEmpty++;
                        // Ak viac ako 2 prázdne riadky za sebou → koniec súboru (Excel trailing)
                        if ($consecutiveEmpty > 2) break;
                        continue;
                    }
                    $consecutiveEmpty = 0; // Reset počítadla

                    if (count($row) !== $headerCount) { $skippedPeople++; continue; }

                    $data = array_combine($headers, $row);

                    try {
                        // --- 1) Krajina konania OH ---
                        $gameCountryId = getOrCreateCountry($conn, trim($data['oh_country']));

                        // --- 2) Olympijské hry ---
                        $gameId = getOrCreateGames(
                            $conn,
                            trim($data['oh_year']),
                            trim($data['oh_type']),
                            trim($data['oh_city']),
                            $gameCountryId
                        );

                        // --- 3) Krajina narodenia a úmrtia atleta ---
                        $birthCountryId = getOrCreateCountry($conn, $data['birth_country']);
                        $deathCountryId = getOrCreateCountry($conn, $data['death_country']);

                        // --- 4) Konverzia dátumov ---
                        $birthDate = convertDate($data['birth_day']);
                        $deathDate = convertDate($data['death_day']);

                        // --- 5) Atlet ---
                        $athleteId = getOrCreateAthlete(
                            $conn,
                            trim($data['name']),
                            trim($data['surname']),
                            $birthDate,
                            trim($data['birth_place']),
                            $birthCountryId,
                            $deathDate,
                            trim($data['death_place']),
                            $deathCountryId
                        );

                        // --- 6) Disciplína ---
                        $disciplineId = getOrCreateDiscipline($conn, trim($data['discipline']));

                        // --- 7) Typ medaily / umiestnenie ---
                        $medalTypeId = getOrCreateMedalType($conn, (int)$data['placing']);

                        // --- 8) Záznam medaily (athlete_medals) — s kontrolou duplicít ---
                        $stmt = $conn->prepare("
                            SELECT id FROM athlete_medals
                            WHERE athlete_id = :aid AND olympic_games_id = :gid
                              AND discipline_id = :did AND medal_type_id = :mid
                            LIMIT 1
                        ");
                        $stmt->execute([
                            ':aid' => $athleteId,
                            ':gid' => $gameId,
                            ':did' => $disciplineId,
                            ':mid' => $medalTypeId,
                        ]);

                        if (!$stmt->fetchColumn()) {
                            // Záznam ešte neexistuje → INSERT
                            $stmt = $conn->prepare("
                                INSERT INTO athlete_medals (athlete_id, olympic_games_id, discipline_id, medal_type_id)
                                VALUES (:aid, :gid, :did, :mid)
                            ");
                            $stmt->execute([
                                ':aid' => $athleteId,
                                ':gid' => $gameId,
                                ':did' => $disciplineId,
                                ':mid' => $medalTypeId,
                            ]);
                        } else {
                            $skippedPeople++;
                            $importedPeople--; // Kompenzácia, lebo nižšie sa pridá
                        }

                        $importedPeople++;

                    } catch (PDOException $e) {
                        $skippedPeople++;
                    }
                }
                fclose($handle);
            }

            // Zostavenie výslednej správy — len ak nebola nastavená chybová správa validáciou
            if (empty($message)) {
                $parts = [];
                if ($hasOhh) {
                    $parts[] = "OHH: $importedOhh importovaných, $skippedOhh preskočených";
                }
                if ($hasPeople) {
                    $parts[] = "Športovci: $importedPeople importovaných, $skippedPeople preskočených";
                }
                if (!empty($parts)) {
                    $message = "Import dokončený. " . implode(' | ', $parts);
                    $messageType = 'success';
                }
            }
        }
    }
    } // koniec upload error check
}

// Nastavenie pre layout [BOD 10]
$pageTitle  = 'Import dát | Olympionici SR';
$activePage = 'import'; // Pre zvýraznenie aktívnej položky v navbare
?>
<!DOCTYPE html>
<html lang="sk">
<head>
    <!-- Spoločná <head> sekcia (Bootstrap, fonts, CSS) [BOD 10] -->
    <?php require_once __DIR__ . '/../includes/head.php'; ?>
</head>
<body>

<!-- Zdieľaný navbar s auth badge [BOD 4, 6, 10] -->
<?php require_once __DIR__ . '/../includes/navbar.php'; ?>

<div class="container mt-4">

    <h1 class="mb-4">Import a správa dát</h1>

    <!-- ================================================================ -->
    <!-- Flash správa z clear_data.php (po vymazaní dát) [BOD 5] -->
    <!-- ================================================================ -->
    <?php
    if (!empty($_SESSION['flash_success'])):
    ?>
        <div class="alert alert-success"><?= htmlspecialchars($_SESSION['flash_success']) ?></div>
    <?php
        unset($_SESSION['flash_success']);
    endif;
    ?>

    <!-- Výsledok importu (ak práve prebehol) -->
    <?php if ($message): ?>
        <div class="alert alert-<?= $messageType === 'success' ? 'success' : 'danger' ?>">
            <?= htmlspecialchars($message) ?>
        </div>
    <?php endif; ?>

    <div class="row">

        <!-- ============================================================= -->
        <!-- KARTA: Import CSV súborov [BOD 2] -->
        <!-- ============================================================= -->
        <div class="col-md-7 mb-4">
            <div class="card">
                <div class="card-header bg-dark text-white">
                    <h5 class="mb-0">Nahrať CSV súbory</h5>
                </div>
                <div class="card-body">
                    <p class="text-muted">
                        Nahrajte 2 CSV súbory exportované z Excelu.
                        Najprv sa spracujú olympijské hry,
                        potom športovci s medailami.
                        Prázdne riadky na konci súboru sa automaticky preskočia.
                    </p>

                    <!-- enctype="multipart/form-data" je povinný pre upload súborov -->
                    <form method="POST" enctype="multipart/form-data" id="importForm">
                        <div class="mb-3">
                            <label for="csv_ohh" class="form-label fw-bold">
                                CSV súbor s olympijskými hrami:
                            </label>
                            <input type="file" name="csv_ohh" id="csv_ohh" accept=".csv"
                                   class="form-control">
                            <div class="form-text">
                                Obsahuje typ, rok, mesto, krajinu a kód krajiny olympijských hier.
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="csv_athletes" class="form-label fw-bold">
                                CSV súbor so športovcami:
                            </label>
                            <input type="file" name="csv_athletes" id="csv_athletes" accept=".csv"
                                   class="form-control">
                            <div class="form-text">
                                Obsahuje meno, disciplínu, umiestnenie a údaje o športovcoch.
                            </div>
                        </div>

                        <button type="submit" class="btn btn-dark w-100">
                            Importovať dáta
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- ============================================================= -->
        <!-- KARTA: Vymazanie dát (s potvrdením bez alert/confirm) [BOD 2] -->
        <!-- ============================================================= -->
        <div class="col-md-5 mb-4">
            <div class="card">
                <div class="card-header bg-dark text-white">
                    <h5 class="mb-0">Vymazanie dát</h5>
                </div>
                <div class="card-body">
                    <p class="text-muted">
                        Vymaže všetky záznamy olympionikov z databázy.
                        Štruktúra tabuliek zostane zachovaná — nasledujúci import bude fungovať normálne.
                    </p>

                    <!-- Formulár odošle POST na clear_data.php -->
                    <form method="POST" action="<?= APP_BASE ?>private/clear_data.php" id="clearForm">
                        <button type="submit" class="btn btn-outline-danger w-100">
                            Vymazať všetky dáta
                        </button>
                    </form>

                    <!-- ================================================= -->
                    <!-- Vlastný confirm dialog (NAMIESTO alert/confirm) -->
                    <!-- BOD zadania: „neboli použité modálne okná alert,  -->
                    <!-- confirm, prompt" → riešime cez DOM manipuláciu    -->
                    <!-- ================================================= -->
                    <div id="clearConfirm" class="mt-2" style="display:none;">
                        <div class="alert alert-warning mb-2 py-2">
                            Naozaj chcete vymazať všetky dáta?
                        </div>
                        <div class="d-flex gap-2">
                            <button class="btn btn-danger flex-fill" id="clearYes">Áno, vymazať</button>
                            <button class="btn btn-secondary flex-fill" id="clearNo">Zrušiť</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    </div>
</div>

<!-- ====================================================================== -->
<!-- JavaScript: Vlastný confirm pre vymazanie dát (bez alert/confirm) -->
<!-- ====================================================================== -->
<script>
/**
 * KONCEPT — addEventListener:
 *   Moderný spôsob registrácie event handlerov v JS.
 *   element.addEventListener('event', callback) — callback sa zavolá pri udalosti.
 *
 * KONCEPT — e.preventDefault():
 *   Zabráni predvolenému správaniu (tu: odoslaniu formulára).
 *   Namiesto toho zobrazíme vlastný potvrdovací dialog.
 *
 * KONCEPT — IIFE (Immediately Invoked Function Expression):
 *   (function() { ... })(); — spustí sa okamžite, vytvára lokálny scope.
 *   Premenné 'form', 'confirm' atď. neznečisťia globálny namespace.
 */
(function() {
    // Nájdeme DOM elementy podľa ID
    var form    = document.getElementById('clearForm');     // Formulár na clear
    var confirm = document.getElementById('clearConfirm');  // Dialog s potvrdením
    var btnYes  = document.getElementById('clearYes');      // Tlačidlo "Áno"
    var btnNo   = document.getElementById('clearNo');       // Tlačidlo "Zrušiť"

    // Zachytíme submit formulára
    form.addEventListener('submit', function(e) {
        e.preventDefault(); // Zastavíme odoslanie — najprv chceme potvrdenie
        form.querySelector('button[type="submit"]').style.display = 'none'; // Skryjeme pôvodné tlačidlo
        confirm.style.display = 'block'; // Zobrazíme potvrdovací dialog
    });

    // Kliknutie na "Áno, vymazať" → odošleme formulár
    btnYes.addEventListener('click', function() {
        form.submit(); // Teraz naozaj odošleme POST na clear_data.php
    });

    // Kliknutie na "Zrušiť" → skryjeme dialog, obnovíme tlačidlo
    btnNo.addEventListener('click', function() {
        confirm.style.display = 'none';                              // Skryjeme dialog
        form.querySelector('button[type="submit"]').style.display = ''; // Obnovíme tlačidlo
    });
})();
</script>

<!-- Frontend validácia pre import formulár [BOD 5] -->
<script src="<?= APP_BASE ?>assets/validation.js"></script>
<!-- Cookie consent banner [BOD 10] -->
<?php require_once __DIR__ . '/../_cookie_consent.php'; ?>
</body>
</html>
