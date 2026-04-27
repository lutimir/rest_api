<?php
/**
 * ==========================================================================
 * api/athletes.php — Server-side endpoint pre DataTables (JSON API)
 * ==========================================================================
 *
 * ÚČEL:
 *   Tento súbor je BACKEND API ENDPOINT — prijíma HTTP GET požiadavky
 *   z DataTables pluginu a vracia výsledky vo formáte JSON.
 *   Stránkovanie (pagination) a zoradenie (sorting) prebieha priamo
 *   v SQL dotaze na serveri (LIMIT/OFFSET + ORDER BY).
 *
 * ZODPOVEDÁ ZA BODY:
 *   (3) — Stránkovanie a zoradenie tabuľky (backend riešenie = BONUS)
 *   (4) — Filtrovanie podľa roku a kategórie
 *
 * KONCEPT — REST API / ENDPOINT:
 *   Endpoint je URL adresa, na ktorú klient (prehliadač) posiela požiadavky.
 *   Tento endpoint prijíma GET parametre a vracia JSON — to je základ
 *   REST API architektúry. V ďalšom zadaní rozšírime na plnohodnotné REST API.
 *
 *   Príklad požiadavky od DataTables:
 *   GET /api/athletes.php?draw=1&start=0&length=20&order[0][column]=0&order[0][dir]=asc
 *
 * KONCEPT — JSON (JavaScript Object Notation):
 *   Štandardný formát na výmenu dát medzi serverom a klientom.
 *   json_encode() konvertuje PHP pole na JSON reťazec.
 *   Premenná 'draw' je bezpečnostný token od DataTables — musíme ho vrátiť naspäť.
 *
 * KONCEPT — Server-side processing:
 *   Pri serverovom stránkovaní sa z DB načítajú LEN záznamy pre aktuálnu stránku
 *   (napr. 20 riadkov), namiesto načítania VŠETKÝCH záznamov. Toto je oveľa
 *   výkonnejšie pre veľké datasety (tisíce olympionikov).
 *
 * KONCEPT — HTTP header Content-Type:
 *   header('Content-Type: application/json') hovorí prehliadaču, že odpoveď
 *   je vo formáte JSON, nie HTML. Bez tohto by prehliadač mohol interpretovať
 *   odpoveď nesprávne.
 */

// Načítame konfiguráciu (DB pripojenie, session)
require_once __DIR__ . '/../config.php';

// Nastavíme HTTP hlavičku — odpoveď bude JSON s UTF-8 kódovaním
// [KONCEPT — HTTP Headers: server informuje klienta o type obsahu]
header('Content-Type: application/json; charset=utf-8');

// Pripojíme sa k databáze cez PDO (viď config.php pre detaily)
$conn = connectDatabase($hostname, $database, $username, $password);

// Ak pripojenie zlyhalo, vrátime JSON chybovú správu a skončíme
if (!$conn) {
    echo json_encode(['error' => 'DB connection failed']);
    exit; // Ukončíme skript — nič ďalšie sa nevykoná
}

// ==========================================================================
// 1. PARSOVANIE DATATABLES PARAMETROV (z GET požiadavky)
// ==========================================================================

// 'draw' — číslo požiadavky od DataTables (anti-cache + bezpečnosť)
// Klientovi ho musíme vrátiť naspäť v JSON odpovedi
$draw   = isset($_GET['draw'])   ? (int)$_GET['draw']   : 1;

// 'start' — OFFSET (od ktorého záznamu začať, 0-based index)
// Napr. start=20 → preskočíme prvých 20 záznamov → zobrazíme 2. stránku
$start  = isset($_GET['start'])  ? (int)$_GET['start']  : 0;

// 'length' — LIMIT (koľko záznamov na jednu stránku)
// Napr. length=20 → zobrazíme max 20 riadkov
// length=-1 → zobraziť všetky (žiadny LIMIT)
$length = isset($_GET['length']) ? (int)$_GET['length']  : 20;

// 'search[value]' — text z vyhľadávacieho poľa DataTables
// DataTables posiela hľadaný text v nested parametri search[value]
$search = isset($_GET['search']['value']) ? trim($_GET['search']['value']) : '';

// ==========================================================================
// 2. PARSOVANIE VLASTNÝCH FILTROV (z index.php selectov)
// ==========================================================================
// Tieto filtre pridávame my v DataTables ajax.data funkcii (viď index.php)

// filterYear — rok olympiády (napr. 2024), alebo null ak "Všetky roky"
$filterYear = isset($_GET['filterYear']) && $_GET['filterYear'] !== ''
    ? (int)$_GET['filterYear']
    : null; // null = žiadny filter na rok

// filterDiscipline — kategória/disciplína, alebo null ak "Všetky kategórie"
$filterDiscipline = isset($_GET['filterDiscipline']) && $_GET['filterDiscipline'] !== ''
    ? trim($_GET['filterDiscipline'])
    : null; // null = žiadny filter na disciplínu

// ==========================================================================
// 3. DYNAMICKÉ MAPOVANIE STĹPCOV
// ==========================================================================
// Keď je aktívny filter, príslušný stĺpec sa skryje v HTML tabuľke.
// Preto sa indexy stĺpcov posúvajú — musíme ich správne namapovať na SQL.
// Toto je kľúčové pre správne fungovanie ORDER BY na backende!

$showYear       = !$filterYear;       // Stĺpec Rok je viditeľný len ak nie je filter na rok
$showDiscipline = !$filterDiscipline; // Stĺpec Kategória len ak nie je filter na disciplínu

$ci = 0;          // Počítadlo indexov stĺpcov (0-based)
$colMap = [];     // Mapa: index stĺpca → SQL výraz pre ORDER BY

$colMap[$ci++] = 'a.last_name';         // Index 0: Priezvisko (vždy viditeľné)
$colMap[$ci++] = 'a.first_name';        // Index 1: Meno (vždy viditeľné)
if ($showYear) {
    $colMap[$ci++] = 'og.year';          // Index 2/3: Rok (len ak nie je filter)
}
$colMap[$ci++] = 'og.type';             // Typ olympiády (LOH/ZOH)
$colMap[$ci++] = 'c.name';              // Krajina narodenia
if ($showDiscipline) {
    $colMap[$ci++] = 'd.name';           // Kategória (len ak nie je filter)
}
$colMap[$ci++] = 'mt.placing';           // Umiestnenie

// ==========================================================================
// 4. STAVANIE SQL WHERE KLAUZULY
// ==========================================================================
// Základná WHERE podmienka je "1=1" (vždy pravda) — uľahčuje pridávanie ďalších
// podmienok pomocou AND bez špeciálnej logiky pre prvú podmienku

$where  = " WHERE 1=1";   // Základná podmienka (vždy true)
$params = [];              // Pole parametrov pre prepared statement

// Filter na rok — pridáme podmienku do WHERE
if ($filterYear) {
    $where .= " AND og.year = :year";  // SQL podmienka
    $params[':year'] = $filterYear;     // Bezpečný parameter (PDO ho escapuje)
}

// Filter na disciplínu — pridáme podmienku do WHERE
if ($filterDiscipline) {
    $where .= " AND d.name = :discipline";
    $params[':discipline'] = $filterDiscipline;
}

// Fulltextové hľadanie (z DataTables search boxu) — hľadáme v 3 stĺpcoch
// [KONCEPT — LIKE '%text%': SQL hľadanie podreťazca — % je wildcard]
if ($search !== '') {
    $where .= " AND (a.last_name LIKE :search OR a.first_name LIKE :search2 OR d.name LIKE :search3)";
    $params[':search']  = '%' . $search . '%';  // Priezvisko obsahuje text
    $params[':search2'] = '%' . $search . '%';  // Meno obsahuje text
    $params[':search3'] = '%' . $search . '%';  // Disciplína obsahuje text
}

// ==========================================================================
// 5. ZÁKLADNÝ SQL (FROM + JOINy)
// ==========================================================================
// [KONCEPT — JOIN: Spojenie viacerých tabuliek podľa cudzích kľúčov (FK)]
// athlete_medals je "hlavná" tabuľka — z nej idú JOIN na athletes, olympic_games, disciplines, medal_types, countries

$baseSql = "
    FROM athlete_medals am               -- Tabuľka medailí (základ dotazu)
    JOIN athletes a        ON am.athlete_id = a.id              -- Spojenie s atlétmi
    JOIN olympic_games og  ON am.olympic_games_id = og.id       -- Spojenie s hrami
    JOIN disciplines d     ON am.discipline_id = d.id           -- Spojenie s disciplínami
    JOIN medal_types mt    ON am.medal_type_id = mt.id          -- Spojenie s typmi medailí
    JOIN countries c       ON a.birth_country_id = c.id         -- Spojenie s krajinami
";

// ==========================================================================
// 6. POČÍTANIE ZÁZNAMOV (pre DataTables pagination info)
// ==========================================================================

// recordsTotal — celkový počet záznamov BEZ akýchkoľvek filtrov
// Používa sa na zobrazenie "Zobrazené 1-20 z 500 záznamov"
$totalStmt = $conn->query("SELECT COUNT(*) " . $baseSql);
$recordsTotal = (int)$totalStmt->fetchColumn();  // Vráti jedno číslo (count)

// recordsFiltered — počet záznamov PO aplikovaní filtrov
// Ak sú aktívne filtre, toto číslo bude menšie ako recordsTotal
$filteredSql = "SELECT COUNT(*) " . $baseSql . $where;
$filteredStmt = $conn->prepare($filteredSql);   // prepare — lebo máme parametre
$filteredStmt->execute($params);                 // execute s bezpečnými parametrami
$recordsFiltered = (int)$filteredStmt->fetchColumn();

// ==========================================================================
// 7. ORDER BY (zoradenie)
// ==========================================================================
// DataTables posiela informáciu o zoradení v parametroch order[0][column] a order[0][dir]
// Namapujeme index stĺpca na SQL výraz cez $colMap

$orderSql = '';  // Základne žiadne zoradenie
if (isset($_GET['order']) && is_array($_GET['order'])) {
    $orderParts = []; // Pole pre jednotlivé časti ORDER BY (môže byť multi-column sort)
    foreach ($_GET['order'] as $o) {
        $colIdx = (int)$o['column'];    // Index stĺpca (0-based) od DataTables
        // Smer zoradenia — whitelist: povolíme iba 'ASC' alebo 'DESC' (bezpečnosť!)
        $dir    = strtolower($o['dir']) === 'desc' ? 'DESC' : 'ASC';
        // Overíme, že index existuje v našej mape (ochrana pred nevalidným vstupom)
        if (isset($colMap[$colIdx])) {
            $orderParts[] = $colMap[$colIdx] . ' ' . $dir;  // Napr. "a.last_name ASC"
        }
    }
    // Spojíme časti čiarkou → ORDER BY a.last_name ASC, og.year DESC
    if (!empty($orderParts)) {
        $orderSql = ' ORDER BY ' . implode(', ', $orderParts);
    }
}

// Predvolené zoradenie ak DataTables neposlali žiadne
// (rok zostupne, potom priezvisko abecedne)
if (empty($orderSql)) {
    $orderSql = ' ORDER BY og.year DESC, a.last_name ASC';
}

// ==========================================================================
// 8. LIMIT / OFFSET (stránkovanie na backende — BONUS)
// ==========================================================================
// [KONCEPT — LIMIT/OFFSET: SQL klauzuly pre stránkovanie]
// LIMIT 20 → vráti max 20 riadkov
// OFFSET 40 → preskočí prvých 40 riadkov (= stránka 3 pri 20 na stránku)

$limitSql = '';  // Základne žiadny limit (všetky záznamy)
if ($length > 0) {
    // $length = počet záznamov na stránku (od DataTables)
    // $start = koľko záznamov preskočiť (od DataTables)
    $limitSql = " LIMIT {$length} OFFSET {$start}";
}
// Ak length = -1 → DataTables požaduje "zobraziť všetky" → žiadny LIMIT

// ==========================================================================
// 9. FINÁLNY SELECT — SPUSTENIE DOTAZU
// ==========================================================================
// Zostavíme kompletný SQL dotaz zo všetkých častí

$dataSql = "
    SELECT
        a.id          AS athlete_id,    -- ID atléta (pre odkaz na detail)
        a.first_name,                   -- Krstné meno
        a.last_name,                    -- Priezvisko
        og.year       AS oh_year,       -- Rok olympiády
        og.type       AS oh_type,       -- Typ (LOH = letné, ZOH = zimné)
        c.name        AS birth_country, -- Názov krajiny narodenia
        d.name        AS discipline,    -- Disciplína/kategória
        mt.placing,                     -- Umiestnenie (1, 2, 3...)
        mt.name       AS medal_name     -- Názov medaily
    " . $baseSql . $where . $orderSql . $limitSql;
    // Výsledný SQL: SELECT ... FROM ... JOIN ... WHERE ... ORDER BY ... LIMIT ... OFFSET ...

// Prepared statement — bezpečné vykonanie s parametrami
$dataStmt = $conn->prepare($dataSql);
$dataStmt->execute($params);
// fetchAll() vráti VŠETKY riadky výsledku ako asociatívne pole
$rows = $dataStmt->fetchAll();

// ==========================================================================
// 10. FORMÁTOVANIE DÁT PRE DATATABLES
// ==========================================================================
// DataTables očakáva pole polí (nie asociatívne pole) v atribúte 'data'
// Každý vnútorný pole predstavuje jeden riadok tabuľky

$data = [];  // Výsledné dáta pre DataTables
foreach ($rows as $row) {
    $record = []; // Jeden riadok tabuľky

    // Priezvisko — zabalíme do HTML odkazu na detail stránku
    // htmlspecialchars() chráni pred XSS (escapuje < > & " znaky)
    $record[] = '<a href="' . APP_BASE . 'detail.php?id=' . (int)$row['athlete_id'] . '">'
              . htmlspecialchars($row['last_name']) . '</a>';

    // Meno — plain text s XSS ochranou
    $record[] = htmlspecialchars($row['first_name']);

    // Rok olympiády — zobrazíme LEN ak stĺpec nie je skrytý (nie je aktívny filter na rok)
    if ($showYear) {
        $record[] = (int)$row['oh_year'];
    }

    // Typ olympiády (L = letné, W = zimné)
    $record[] = htmlspecialchars($row['oh_type']);

    // Krajina narodenia
    $record[] = htmlspecialchars($row['birth_country']);

    // Kategória/disciplína — zobrazíme LEN ak nie je aktívny filter na disciplínu
    if ($showDiscipline) {
        $record[] = htmlspecialchars($row['discipline']);
    }

    // Umiestnenie — formátujeme s názvom medaily
    $record[] = htmlspecialchars($row['medal_name']);

    // Pridáme riadok do výsledného poľa
    $data[] = $record;
}

// ==========================================================================
// 11. JSON ODPOVEĎ
// ==========================================================================
// Vrátime DataTables odpoveď v požadovanom formáte
// [KONCEPT — json_encode(): PHP → JSON konverzia]
// JSON_UNESCAPED_UNICODE zachová slovenské znaky (č, š, ž...) bez escapovania

echo json_encode([
    'draw'            => $draw,              // Číslo požiadavky (DataTables ho vyžaduje)
    'recordsTotal'    => $recordsTotal,      // Celkový počet záznamov (bez filtrov)
    'recordsFiltered' => $recordsFiltered,   // Počet po filtroch (pre pagination info)
    'data'            => $data,              // Samotné riadky tabuľky (pole polí)
], JSON_UNESCAPED_UNICODE);
