<?php
/**
 * ==========================================================================
 * detail.php — Detailná stránka olympionika [BOD 4]
 * ==========================================================================
 *
 * ÚČEL:
 *   Zobrazuje kompletné informácie o jednom atlétovi — osobné údaje
 *   (narodenie, úmrtie) a všetky jeho olympijské výsledky.
 *   Prístupné cez kliknutie na priezvisko v hlavnej tabuľke.
 *
 * ZODPOVEDÁ ZA BODY:
 *   (4) — „Kliknutím na meno olympionika sa zobrazí podstránka
 *          s detailnými informáciami o ňom"
 *   (1) — Zobrazenie dát zo 4 prepojených tabuliek (athletes, countries,
 *          olympic_games, disciplines, medal_types, athlete_medals) cez SQL JOINy
 *
 * KONCEPT — GET parameter ?id=:
 *   URL: /detail.php?id=42 → $_GET['id'] = '42'
 *   Používame tento parameter na identifikáciu atléta v databáze.
 *   is_numeric() overuje, že ide o číslo (bezpečnosť).
 *
 * KONCEPT — LEFT JOIN vs JOIN:
 *   JOIN (INNER JOIN) — vráti len riadky kde existuje zhoda v oboch tabuľkách
 *   LEFT JOIN — vráti VŠETKY riadky z ľavej tabuľky, aj keď nie je zhoda
 *   Tu používame LEFT JOIN pre krajiny, lebo atlét nemusí mať zadanú
 *   krajinu narodenia alebo úmrtia (null FK).
 */

// Načítame konfiguráciu a pripojíme sa k DB
require_once __DIR__ . '/config.php';
$conn = connectDatabase($hostname, $database, $username, $password);

// ==========================================================================
// VALIDÁCIA GET PARAMETRA [bezpečnosť]
// ==========================================================================
// Overíme, že parameter 'id' existuje a je číslo
// Bez tohto overenia by útočník mohol poslať nečíselný ID (SQL injection riziko)
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    // Nevalidný vstup → presmerujeme na hlavnú stránku
    header('Location: ' . APP_BASE . 'index.php');
    exit;
}

// Pretypujeme na int — extra bezpečnosť (odstráni desatinné čísla, znaky)
$athleteId = (int)$_GET['id'];

// ==========================================================================
// SQL DOTAZ 1: Základné údaje o atlétovi [BOD 1, 4]
// ==========================================================================
// Prepared statement s parametrom :id (ochrana pred SQL Injection)

$stmt = $conn->prepare("
    SELECT
        a.id,                           -- ID atléta
        a.first_name,                   -- Krstné meno
        a.last_name,                    -- Priezvisko
        a.birth_date,                   -- Dátum narodenia (YYYY-MM-DD alebo null)
        a.birth_place,                  -- Miesto narodenia
        cb.name  AS birth_country,      -- Názov krajiny narodenia (cez LEFT JOIN)
        a.death_date,                   -- Dátum úmrtia (null = žije)
        a.death_place,                  -- Miesto úmrtia
        cd.name  AS death_country       -- Názov krajiny úmrtia (cez LEFT JOIN)
    FROM athletes a
    LEFT JOIN countries cb ON a.birth_country_id = cb.id   -- FK → countries (narodenie)
    LEFT JOIN countries cd ON a.death_country_id = cd.id   -- FK → countries (úmrtie)
    WHERE a.id = :id                                        -- Hľadáme presný ID
    LIMIT 1                                                 -- Max 1 výsledok (optimalizácia)
");
$stmt->execute([':id' => $athleteId]);   // Bezpečné dosadenie parametra
$athlete = $stmt->fetch();                // Vráti asociatívne pole alebo false

// Ak olympionik s daným ID neexistuje → presmerujeme na zoznam
if (!$athlete) {
    header('Location: ' . APP_BASE . 'index.php');
    exit;
}

// ==========================================================================
// SQL DOTAZ 2: Olimpijské výsledky atléta [BOD 1, 4]
// ==========================================================================
// JOIN (nie LEFT JOIN) — výsledok MUSÍ mať priradené hry a krajinu

$stmt = $conn->prepare("
    SELECT
        d.name    AS discipline,        -- Názov disciplíny
        mt.placing,                     -- Umiestnenie (1, 2, 3...)
        mt.name   AS medal_name,        -- Názov medaily
        og.year   AS oh_year,           -- Rok olympiády
        og.type   AS oh_type,           -- Typ (LOH = letné, ZOH = zimné)
        og.city   AS oh_city,           -- Hostiteľské mesto
        co.name   AS oh_country,        -- Krajina konania OH
        co.code   AS oh_country_code    -- Kód krajiny konania OH
    FROM athlete_medals am
    JOIN olympic_games og  ON am.olympic_games_id = og.id   -- FK → olympic_games
    JOIN countries co      ON og.country_id = co.id         -- FK → countries
    JOIN disciplines d     ON am.discipline_id = d.id       -- FK → disciplines
    JOIN medal_types mt    ON am.medal_type_id = mt.id      -- FK → medal_types
    WHERE am.athlete_id = :id                                -- Filter na daného atléta
    ORDER BY og.year ASC                                     -- Chronologicky (najstaršie prvé)
");
$stmt->execute([':id' => $athleteId]);
$results = $stmt->fetchAll();   // fetchAll() — všetky výsledky atléta

// Nastavíme premennú pre navbar (zvýraznenie aktívnej stránky)
$activePage = 'detail';
// Dynamický titulok stránky s menom atléta
$pageTitle = $athlete['first_name'] . ' ' . $athlete['last_name'] . ' | Olympionici SR';
?>

<!DOCTYPE html>
<html lang="sk">
<head>
    <!-- Spoločná <head> sekcia [BOD 10] -->
    <?php require_once __DIR__ . '/includes/head.php'; ?>
</head>
<body>

<!-- Navigačná lišta [BOD 4, 6] -->
<?php require_once __DIR__ . '/includes/navbar.php'; ?>

<div class="container mt-4">

    <!-- Tlačidlo späť — odkaz na hlavnú stránku (bez JS, čistý HTML) -->
    <a href="<?= APP_BASE ?>index.php" class="btn btn-secondary mb-4">← Späť na zoznam</a>

    <!-- ================================================================ -->
    <!-- KARTA: Osobné údaje atléta [BOD 4] -->
    <!-- ================================================================ -->
    <div class="card mb-4">
        <div class="card-header bg-dark text-white">
            <h2 class="mb-0">
                <!-- htmlspecialchars() — ochrana pred XSS (escapovanie HTML znakov) -->
                <?= htmlspecialchars($athlete['first_name'] . ' ' . $athlete['last_name']) ?>
            </h2>
        </div>
        <div class="card-body">
            <table class="table table-bordered mb-0">
                <tbody>
                    <tr>
                        <th width="200">Dátum narodenia</th>
                        <td>
                            <?php if ($athlete['birth_date']): ?>
                                <!-- date() formátuje dátum; strtotime() parsuje string na timestamp -->
                                <!-- Prevodíme z MySQL formátu (2000-01-15) na SK formát (15.01.2000) -->
                                <?= date('d.m.Y', strtotime($athlete['birth_date'])) ?>
                            <?php else: ?>
                                <!-- Ak birth_date je null → zobrazíme "neuvedené" šedým textom -->
                                <span class="text-muted">neuvedené</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th>Miesto narodenia</th>
                        <td>
                            <!-- ?? 'neuvedené' — null coalescing: ak hodnota je null, použije sa default -->
                            <?= htmlspecialchars($athlete['birth_place'] ?? 'neuvedené') ?>
                        </td>
                    </tr>
                    <tr>
                        <th>Krajina narodenia</th>
                        <td><?= htmlspecialchars($athlete['birth_country'] ?? 'neuvedené') ?></td>
                    </tr>
                    <tr>
                        <th>Dátum úmrtia</th>
                        <td>
                            <?php if ($athlete['death_date']): ?>
                                <?= date('d.m.Y', strtotime($athlete['death_date'])) ?>
                            <?php else: ?>
                                <!-- Null death_date = atlét ešte žije -->
                                <span class="text-muted">žije</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th>Miesto úmrtia</th>
                        <td>
                            <!-- Ternárny operátor: podmienka ? true : false -->
                            <?= $athlete['death_place']
                                ? htmlspecialchars($athlete['death_place'])
                                : '<span class="text-muted">-</span>' ?>
                        </td>
                    </tr>
                    <tr>
                        <th>Krajina úmrtia</th>
                        <td>
                            <?= $athlete['death_country']
                                ? htmlspecialchars($athlete['death_country'])
                                : '<span class="text-muted">-</span>' ?>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- ================================================================ -->
    <!-- TABUĽKA: Olympijské výsledky [BOD 4] -->
    <!-- ================================================================ -->
    <h3>Olympijské výsledky</h3>
    <div class="table-responsive">
        <table class="table table-striped table-hover table-bordered">
            <thead class="table-dark">
                <tr>
                    <th>Rok</th>
                    <th>Typ</th>
                    <th>Mesto</th>
                    <th>Krajina</th>
                    <th>Kód</th>
                    <th>Disciplína</th>
                    <th>Umiestnenie</th>
                </tr>
            </thead>
            <tbody>
                <!-- PHP cyklus — generujeme riadky tabuľky pre každý výsledok -->
                <?php foreach ($results as $r): ?>
                    <tr>
                        <td><?= $r['oh_year'] ?></td>
                        <td><?= htmlspecialchars($r['oh_type']) ?></td>
                        <td><?= htmlspecialchars($r['oh_city']) ?></td>
                        <td><?= htmlspecialchars($r['oh_country']) ?></td>
                        <td><?= htmlspecialchars($r['oh_country_code'] ?? '') ?></td>
                        <td><?= htmlspecialchars($r['discipline']) ?></td>
                        <!-- Formátovanie: názov medaily alebo číslo + text ". miesto" -->
                        <td><?= htmlspecialchars($r['medal_name']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

</div>

<!-- Cookie consent banner [BOD 10] -->
<?php require_once __DIR__ . '/_cookie_consent.php'; ?>
</body>
</html>