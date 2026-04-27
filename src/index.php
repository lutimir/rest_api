<?php
/**
 * ==========================================================================
 * index.php — Hlavná stránka: Zoznam slovenských olympionikov [BOD 3, 4]
 * ==========================================================================
 *
 * ÚČEL:
 *   Verejná stránka (nie je potrebné prihlásenie) so zoznamom olympionikov.
 *   Obsahuje DataTables tabuľku s backend stránkovaním (serverSide),
 *   filtrovanie podľa roku a kategórie, a 3-stavové zoradenie.
 *
 * ZODPOVEDÁ ZA BODY:
 *   (3) — Stránkovanie a zoradenie tabuľky (serverSide = BONUS backend)
 *         3-stavové triedenie (vzostupne → zostupne → pôvodné)
 *   (4) — Filtrovanie pomocou <select> (rok, kategória)
 *         Kliknutie na priezvisko → presmerovanie na detail
 *
 * KONCEPT — GET request:
 *   Filtre sa posielajú ako URL parametre (?year=2024&discipline=...).
 *   GET metóda je vhodná na čítanie dát (nie na zmenu stavu servera).
 *   Výhoda: URL obsahuje parametre → dá sa zdieľať/zálohovať.
 *
 * KONCEPT — DataTables serverSide:
 *   Tabuľka posiela AJAX požiadavky na /api/athletes.php namiesto
 *   načítania všetkých dát naraz. Server vráti len záznamy pre
 *   aktuálnu stránku (LIMIT/OFFSET v SQL).
 */

// Načítame konfiguráciu (DB, session, konštanty)
require_once __DIR__ . '/config.php';

// Pripojíme sa k databáze
$conn = connectDatabase($hostname, $database, $username, $password);

// ==========================================================================
// NAČÍTANIE DÁT PRE FILTRE [BOD 4]
// ==========================================================================
// DISTINCT — vráti len unikátne hodnoty (bez duplikátov)
// Tieto dáta naplnia <select> dropdown elementy v HTML

// Všetky unikátne roky OH zoradené zostupne (najnovšie prvé)
$years = $conn->query("SELECT DISTINCT year FROM olympic_games ORDER BY year DESC")->fetchAll();

// Všetky unikátne disciplíny zoradené abecedne
$disciplines = $conn->query("SELECT DISTINCT name AS discipline FROM disciplines ORDER BY name ASC")->fetchAll();

// ==========================================================================
// PARSOVANIE FILTROV Z URL (GET parametre) [BOD 4]
// ==========================================================================
// $_GET je superglobálne pole obsahujúce URL parametre
// Napr. URL: /index.php?year=2024 → $_GET['year'] = '2024'

// Filter na rok — null ak nie je zvolený (= zobraz všetky)
$filterYear       = isset($_GET['year']) && $_GET['year'] !== '' ? (int)$_GET['year'] : null;
// Filter na disciplínu — null ak nie je zvolená
$filterDiscipline = isset($_GET['discipline']) && $_GET['discipline'] !== '' ? trim($_GET['discipline']) : null;

// ==========================================================================
// DYNAMICKÉ INDEXY STĹPCOV PRE DATATABLES [BOD 3]
// ==========================================================================
// Keď je aktívny filter, príslušný stĺpec sa SKRYJE z tabuľky.
// Preto sa indexy stĺpcov posúvajú. Musíme ich dynamicky vypočítať
// aby JavaScript správne komunikoval s backendom (správny ORDER BY stĺpec).

$ci = 0;                                                    // Counter indexu (0-based)
$colPriezvisko  = $ci++;                                    // Index 0: Priezvisko — vždy viditeľné
$colMeno        = $ci++;                                    // Index 1: Meno — vždy viditeľné
$colRok         = $filterYear       ? null : $ci++;         // Rok: skrytý ak filtrujeme rok → null
$colTyp         = $ci++;                                    // Typ OH (L/W)
$colKrajina     = $ci++;                                    // Krajina narodenia
$colKategoria   = $filterDiscipline ? null : $ci++;         // Kategória: skrytá ak filtrujeme disciplínu
$colUmiestnenie = $ci++;                                    // Umiestnenie (1. miesto, 2. miesto...)

// Nastavíme premennú pre navbar — zvýrazní odkaz "Zoznam olympionikov"
$activePage = 'index';
// Nastavíme titulok stránky pre includes/head.php
$pageTitle = 'Slovenskí olympionici';
?>

<!DOCTYPE html>
<html lang="sk">
<head>
    <!-- Spoločná <head> sekcia (meta tagy, Bootstrap, fonty, CSS) [BOD 10] -->
    <?php require_once __DIR__ . '/includes/head.php'; ?>

    <!-- DataTables CSS — Bootstrap 5 integrácia pre štýlovanie tabuľky [BOD 3] -->
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
</head>
<body>

<!-- Navigačná lišta — spoločná pre všetky stránky [BOD 4, 6] -->
<?php require_once __DIR__ . '/includes/navbar.php'; ?>

<div class="container mt-4">

    <!-- Hlavný nadpis stránky -->
    <h1 class="mb-4">Slovenskí olympionici</h1>

    <!-- ================================================================ -->
    <!-- FILTROVACÍ FORMULÁR [BOD 4] -->
    <!-- ================================================================ -->
    <!--
        KONCEPT — method="GET":
        Formulár posiela dáta ako URL parametre (viditeľné v adresnom riadku).
        GET je vhodný na filtrovanie — nemodifikuje dáta na serveri.

        KONCEPT — onchange="this.form.submit()":
        JavaScript event handler — pri zmene hodnoty select-u sa formulár
        automaticky odošle. 'this' = aktuálny <select> element,
        'this.form' = rodičovský <form>.
    -->
    <form method="GET" action="<?= APP_BASE ?>index.php" class="row g-3 mb-4">

        <!-- Filter podľa roku OH -->
        <div class="col-md-3">
            <label for="year" class="form-label">Filtrovať podľa roku:</label>
            <!-- <select> generovaný PHP s dynamickými <option> z DB -->
            <select name="year" id="year" class="form-select" onchange="this.form.submit()">
                <option value="">-- Všetky roky --</option>
                <?php foreach ($years as $y): ?>
                    <!-- 'selected' atribút = predvolený výber ak sa zhoduje s filtrom -->
                    <option value="<?= $y['year'] ?>"
                        <?= $filterYear == $y['year'] ? 'selected' : '' ?>>
                        <?= $y['year'] ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <!-- Filter podľa kategórie/disciplíny -->
        <div class="col-md-5">
            <label for="discipline" class="form-label">Filtrovať podľa kategórie:</label>
            <select name="discipline" id="discipline" class="form-select" onchange="this.form.submit()">
                <option value="">-- Všetky kategórie --</option>
                <?php foreach ($disciplines as $d): ?>
                    <!-- htmlspecialchars() — ochrana pred XSS aj v option value aj texte -->
                    <option value="<?= htmlspecialchars($d['discipline']) ?>"
                        <?= $filterDiscipline === $d['discipline'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($d['discipline']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <!-- Tlačidlo na zrušenie všetkých filtrov (odkaz na čistú URL bez parametrov) -->
        <div class="col-md-2 d-flex align-items-end">
            <a href="<?= APP_BASE ?>index.php" class="btn btn-secondary w-100">Zrušiť filtre</a>
        </div>

    </form>

    <!-- ================================================================ -->
    <!-- TABUĽKA OLYMPIONIKOV [BOD 3] -->
    <!-- ================================================================ -->
    <!--
        KONCEPT — table-responsive:
        Bootstrap trieda — na malom displeji pridá horizontálny scroll.

        id="olympicsTable" — identifikátor pre JavaScript (DataTables inicializácia).
        <tbody> je prázdny — dáta naplní DataTables cez AJAX z /api/athletes.php.
    -->
    <div class="table-responsive">
        <table id="olympicsTable" class="table table-striped table-hover">
            <thead class="table-dark">
                <tr>
                    <th>Priezvisko</th>
                    <th>Meno</th>

                    <!-- Stĺpec Rok sa zobrazí LEN ak nie je aktívny filter na rok -->
                    <?php if (!$filterYear): ?>
                        <th>Rok</th>
                    <?php endif; ?>

                    <th>Typ</th>
                    <th>Krajina</th>

                    <!-- Stĺpec Kategória sa zobrazí LEN ak nie je aktívny filter -->
                    <?php if (!$filterDiscipline): ?>
                        <th>Kategória</th>
                    <?php endif; ?>

                    <th>Umiestnenie</th>
                </tr>
            </thead>
            <tbody>
                <!-- Prázdne — DataTables naplní cez AJAX (serverSide) -->
            </tbody>
        </table>
    </div>

</div>

<!-- ================================================================ -->
<!-- JAVASCRIPT KNIŽNICE -->
<!-- ================================================================ -->
<!-- jQuery — závislosť DataTables, DOM manipulácia, AJAX -->
<script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
<!-- DataTables core — plugin pre interaktívne tabuľky [BOD 3] -->
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<!-- DataTables Bootstrap 5 integrácia — Bootstrap štýly pre DataTables -->
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>

<script>
/**
 * ==========================================================================
 * CLIENT-SIDE JAVASCRIPT — DataTables inicializácia a 3-stavové triedenie
 * ==========================================================================
 *
 * KONCEPT — $(document).ready():
 *   jQuery funkcia — kód sa vykoná až keď je celý HTML DOM načítaný.
 *   Bez tohto by JavaScript mohol hľadať elementy, ktoré ešte neexistujú.
 *
 * KONCEPT — DataTables serverSide:
 *   Pri každej akcii (stránkovanie, zoradenie, hľadanie) DataTables pošle
 *   AJAX GET request na server s parametrami (draw, start, length, order...)
 *   a server vráti JSON s dátami len pre aktuálnu stránku.
 *
 * KONCEPT — 3-stavové triedenie (BOD 3):
 *   Kliknutie na hlavičku stĺpca cykluje medzi 3 stavmi:
 *   1. Vzostupne (ASC) ↑
 *   2. Zostupne (DESC) ↓
 *   3. Pôvodné zoradenie (default = rok DESC, priezvisko ASC)
 *
 *   DataTables nemá natívnu podporu pre 3. stav (návrat na pôvodné),
 *   preto sme zakázali orderable na všetkých stĺpcoch a implementovali
 *   vlastný click handler, ktorý manuálne volá table.order().draw().
 */
$(document).ready(function() {

    // ---------- Predvolené zoradenie ----------
    // PHP vloží správne indexy stĺpcov podľa aktívnych filtrov
    <?php if ($colRok !== null): ?>
    // Ak je stĺpec Rok viditeľný → predvolene zoradiť podľa roku zostupne
    var defaultOrder = [[<?= $colRok ?>, 'desc']];
    <?php else: ?>
    // Ak je stĺpec Rok skrytý (filter aktívny) → zoradiť podľa priezviska
    var defaultOrder = [[<?= $colPriezvisko ?>, 'asc']];
    <?php endif; ?>

    // ---------- Sekvencie triedenia pre klikateľné stĺpce ----------
    // Každý stĺpec má svoju sekvenciu stavov pri klikání
    var sequences = {};
    <?php if ($colRok !== null): ?>
    // Rok: asc → desc → original (pôvodné)
    sequences[<?= $colRok ?>] = ['asc', 'desc', 'original'];
    <?php endif; ?>
    // Priezvisko: asc → desc → original
    sequences[<?= $colPriezvisko ?>] = ['asc', 'desc', 'original'];
    <?php if ($colKategoria !== null): ?>
    // Kategória: asc → desc → original
    sequences[<?= $colKategoria ?>] = ['asc', 'desc', 'original'];
    <?php endif; ?>

    // ---------- Zakázanie natívneho DataTables triedenia ----------
    // Vlastné triedenie implementujeme manuálnym click handlerom nižšie
    var colDefs = [
        { targets: '_all', orderable: false }  // Žiadny stĺpec nie je klikateľný cez DT
    ];

    // ==========================================================================
    // INICIALIZÁCIA DATATABLES SO SERVER-SIDE PROCESSING [BOD 3 — BONUS]
    // ==========================================================================
    /**
     * ==========================================================================
     * INICIALIZÁCIA DATATABLES SO SERVER-SIDE PROCESSING [BOD 3 — BONUS]
     * ==========================================================================
     * **[2.2]** — DataTables teraz používa REST API endpoint /api/athletes/datatable
     * namiesto priameho prístupu na api/athletes.php.
     * Tým sa plní bod zadania: "Overte, že aj výpis údajov do tabuľky funguje
     * cez webovú službu."
     */
    var table = $('#olympicsTable').DataTable({
        serverSide: true,       // Zapnúť server-side processing (BONUS backend stránkovanie)
        processing: true,       // Zobraziť "Spracovávam..." pri načítavaní
        ajax: {
            // **[2.2]** — URL smeruje na REST API endpoint cez Front Controller
            url: '<?= APP_BASE ?>api/athletes/datatable',
            type: 'GET',                // HTTP metóda — GET je pre čítanie dát
            data: function(d) {
                // Pridáme vlastné filtre k DataTables parametrom
                d.filterYear       = '<?= $filterYear ?? '' ?>';
                d.filterDiscipline = '<?= addslashes($filterDiscipline ?? '') ?>';
            }
        },
        language: {
            // Slovenská lokalizácia DataTables (externý JSON súbor)
            url: '//cdn.datatables.net/plug-ins/1.13.6/i18n/sk.json'
        },
        pageLength: 20,              // Predvolený počet riadkov na stránku
        lengthMenu: [[10, 20, 50, -1], [10, 20, 50, 'Všetky']], // [hodnoty, labely] — -1 = všetky záznamy
        order: defaultOrder,         // Predvolené zoradenie (rok desc alebo priezvisko asc)
        columnDefs: colDefs          // Zakázanie klikateľného triedenia na všetkých stĺpcoch
    });

    // ==========================================================================
    // MANUÁLNE 3-STAVOVÉ TRIEDENIE [BOD 3]
    // ==========================================================================

    // clickState — sleduje aktuálny stav (index v sequences poli) pre každý stĺpec
    var clickState = {};

    /**
     * updateSortIcons() — aktualizuje vizuálne šípky v hlavičke tabuľky
     * DataTables pridáva CSS triedy sorting_asc / sorting_desc pre šípky
     * Keďže sme zakázali orderable, musíme šípky nastaviť manuálne
     *
     * @param {number} colIdx — index stĺpca
     * @param {string} dir — smer triedenia ('asc', 'desc', alebo iný)
     */
    function updateSortIcons(colIdx, dir) {
        // Najprv odstránime všetky triediace triedy zo všetkých hlavičiek
        $('#olympicsTable thead th').each(function() {
            $(this).removeClass('sorting_asc sorting_desc sorting');
        });
        // Pridáme správnu triedu na aktívny stĺpec
        var th = $(table.column(colIdx).header());
        if (dir === 'asc') {
            th.addClass('sorting_asc');       // Šípka hore ↑
        } else if (dir === 'desc') {
            th.addClass('sorting_desc');      // Šípka dole ↓
        }
        // Ak dir === 'original' → žiadna šípka (pôvodné zoradenie)
    }

    // Označíme klikateľné stĺpce kurzorom "pointer" a pridáme triedu 'sorting'
    Object.keys(sequences).forEach(function(k) {
        var th = $(table.column(parseInt(k)).header());
        th.css('cursor', 'pointer').addClass('sorting'); // Vizuálny indikátor klikateľnosti
    });

    // Nastavíme šípku na predvolene zoradený stĺpec (aby bola viditeľná od začiatku)
    updateSortIcons(defaultOrder[0][0], defaultOrder[0][1]);

    // ---------- Click handler na hlavičky stĺpcov ----------
    /**
     * KONCEPT — Event Delegation:
     *   Namiesto priameho click handlera na <th> používame delegáciu na <thead>.
     *   Výhoda: funguje aj keď sa DOM prekreslí (DataTables môže pretvoriť hlavičky).
     */
    $('#olympicsTable thead').on('click', 'th', function() {
        // Zistíme index kliknutého stĺpca
        var colIdx = table.column(this).index();

        // Ak stĺpec nie je v sequences → nie je klikateľný → ignorujeme
        if (!sequences[colIdx]) return;

        // Resetujeme stav ostatných stĺpcov na 0 (začiatok sekvencie)
        Object.keys(clickState).forEach(function(k) {
            if (parseInt(k) !== colIdx) clickState[k] = 0;
        });

        // Posunieme stav aktuálneho stĺpca na ďalší v sekvencii
        // Modulo 3 (%) zabezpečí cyklovanie: 0 → 1 → 2 → 0 → 1 → 2...
        clickState[colIdx] = ((clickState[colIdx] || 0) + 1) % 3;
        var state = clickState[colIdx];             // Aktuálny stav (0, 1, alebo 2)
        var dir = sequences[colIdx][state];         // Smer z sekvencie ('asc', 'desc', 'original')

        if (dir === 'original') {
            // 3. stav — obnovíme pôvodné zoradenie (z SQL: rok desc, priezvisko asc)
            table.order(defaultOrder).draw();       // draw() → pošle AJAX request na server
            updateSortIcons(defaultOrder[0][0], defaultOrder[0][1]); // Šípka na default stĺpci
        } else {
            // 1. alebo 2. stav — zoradíme podľa kliknutého stĺpca
            table.order([[colIdx, dir]]).draw();     // Pošle order[0][column]=colIdx&order[0][dir]=dir
            updateSortIcons(colIdx, dir);            // Aktualizujeme vizuálne šípky
        }
    });
});
</script>

<!-- Cookie consent banner [BOD 10 — GDPR] -->
<?php require_once __DIR__ . '/_cookie_consent.php'; ?>
</body>
</html>
