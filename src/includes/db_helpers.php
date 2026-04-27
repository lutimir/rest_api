<?php
/**
 * ==========================================================================
 * includes/db_helpers.php — Pomocné funkcie pre prácu s databázou
 * ==========================================================================
 *
 * ÚČEL:
 *   Obsahuje funkcie na vytváranie/vyhľadávanie záznamov v databáze
 *   pri importe CSV súboru. Extrahované z import.php pre lepšiu
 *   prehľadnosť a znovupoužiteľnosť (napr. pre budúce REST API).
 *
 * ZODPOVEDÁ ZA BODY:
 *   (1) — Práca s tabuľkami countries, olympic_games, athletes,
 *          disciplines, medal_types, athlete_medals
 *   (2) — Dynamické naplnenie databázy na strane servera
 *
 * KONCEPT — PDO (PHP Data Objects):
 *   PDO je PHP rozhranie na prístup k databáze. Na rozdiel od starších
 *   mysql_* funkcií podporuje prepared statements (chráni pred SQL injection),
 *   viaceré databázové systémy a objektový prístup.
 *
 *   $pdo->prepare("SELECT ... WHERE id = :id")  — pripraví SQL dotaz
 *   $stmt->execute([':id' => 5])                 — vykoná s parametrami
 *   $stmt->fetch()                               — vráti jeden riadok
 *   $stmt->fetchAll()                            — vráti všetky riadky
 *   $stmt->fetchColumn()                         — vráti jednu hodnotu
 *   $pdo->lastInsertId()                         — vráti ID posledného INSERT
 *
 * KONCEPT — Prepared Statements:
 *   Parametre ako :name sa nahradia bezpečne cez execute().
 *   Toto zabraňuje SQL INJECTION útoku, kde by útočník mohol
 *   vložiť do vstupu škodlivý SQL kód. PDO automaticky escapuje hodnoty.
 */

/**
 * Vyhľadá krajinu podľa názvu, alebo vytvorí novú.
 *
 * Používa návrhový vzor "get or create" — najprv SELECT,
 * ak neexistuje, potom INSERT.
 *
 * @param  PDO    $pdo   — pripojenie k databáze (PDO objekt)
 * @param  string $name  — názov krajiny (napr. "Slovensko")
 * @param  string|null $code — kód krajiny (napr. "SVK")
 * @return int|null       — ID krajiny z tabuľky countries, alebo null ak prázdny
 */
function getOrCreateCountry(PDO $pdo, string $name, ?string $code = null): ?int {
    $name = trim($name);
    if (empty($name)) return null;

    // Prepared statement — hľadáme krajinu podľa presného názvu
    $stmt = $pdo->prepare("SELECT id FROM countries WHERE name = :name LIMIT 1");
    $stmt->execute([':name' => $name]);
    $id = $stmt->fetchColumn();

    // Ak krajina existuje a máme nový kód, aktualizujeme ho
    if ($id) {
        if (!empty($code)) {
            $stmt = $pdo->prepare("UPDATE countries SET code = :code WHERE id = :id AND code IS NULL");
            $stmt->execute([':code' => trim($code), ':id' => $id]);
        }
        return (int)$id;
    }

    // Krajina neexistuje — vytvoríme nový záznam
    $code = !empty($code) ? trim($code) : null;
    $stmt = $pdo->prepare("INSERT INTO countries (name, code) VALUES (:name, :code)");
    $stmt->execute([':name' => $name, ':code' => $code]);
    return (int)$pdo->lastInsertId();
}

/**
 * Vyhľadá olympijské hry podľa roku a typu, alebo vytvorí nové.
 *
 * @param  PDO    $pdo       — PDO pripojenie
 * @param  string $year      — rok olympiády (napr. "2024")
 * @param  string $type      — typ: "LOH" alebo "ZOH"
 * @param  string $city      — hostiteľské mesto
 * @param  int    $countryId — ID krajiny z tabuľky countries (cudzí kľúč)
 * @return int                — ID olympijských hier z tabuľky olympic_games
 */
function getOrCreateGames(PDO $pdo, string $year, string $type, string $city, int $countryId): int {
    // Hľadáme existujúce hry podľa roku a typu (kombinácia je unikátna)
    $stmt = $pdo->prepare("SELECT id FROM olympic_games WHERE year = :year AND type = :type LIMIT 1");
    $stmt->execute([':year' => $year, ':type' => $type]);
    $id = $stmt->fetchColumn();

    if ($id) return (int)$id;

    // INSERT nových olympijských hier — country_id je CUDZÍ KĽÚČ
    $stmt = $pdo->prepare("INSERT INTO olympic_games (year, type, city, country_id) VALUES (:year, :type, :city, :country_id)");
    $stmt->execute([':year' => $year, ':type' => $type, ':city' => $city, ':country_id' => $countryId]);
    return (int)$pdo->lastInsertId();
}

/**
 * Vyhľadá atléta podľa mena a dátumu narodenia, alebo vytvorí nového.
 *
 * @param  PDO         $pdo            — PDO pripojenie
 * @param  string      $firstName      — krstné meno
 * @param  string      $lastName       — priezvisko
 * @param  string|null $birthDate      — dátum narodenia (Y-m-d formát alebo null)
 * @param  string|null $birthPlace     — miesto narodenia
 * @param  int|null    $birthCountryId — ID krajiny narodenia (FK → countries)
 * @param  string|null $deathDate      — dátum úmrtia
 * @param  string|null $deathPlace     — miesto úmrtia
 * @param  int|null    $deathCountryId — ID krajiny úmrtia (FK → countries)
 * @return int                          — ID atléta z tabuľky athletes
 */
function getOrCreateAthlete(PDO $pdo, string $firstName, string $lastName, ?string $birthDate, ?string $birthPlace, ?int $birthCountryId, ?string $deathDate, ?string $deathPlace, ?int $deathCountryId): int {
    // Hľadáme atléta podľa mena + dátumu narodenia
    $stmt = $pdo->prepare("SELECT id FROM athletes WHERE first_name = :fn AND last_name = :ln AND (birth_date = :bd OR (birth_date IS NULL AND :bd2 IS NULL)) LIMIT 1");
    $stmt->execute([':fn' => $firstName, ':ln' => $lastName, ':bd' => $birthDate, ':bd2' => $birthDate]);
    $id = $stmt->fetchColumn();

    if ($id) return (int)$id;

    // INSERT nového atléta — birth_country_id a death_country_id sú CUDZIE KĽÚČE
    $stmt = $pdo->prepare("
        INSERT INTO athletes (first_name, last_name, birth_date, birth_place, birth_country_id, death_date, death_place, death_country_id)
        VALUES (:fn, :ln, :bd, :bp, :bc, :dd, :dp, :dc)
    ");
    $stmt->execute([
        ':fn' => $firstName,
        ':ln' => $lastName,
        ':bd' => $birthDate,
        ':bp' => $birthPlace ?: null,
        ':bc' => $birthCountryId,
        ':dd' => $deathDate,
        ':dp' => $deathPlace ?: null,
        ':dc' => $deathCountryId,
    ]);
    return (int)$pdo->lastInsertId();
}

/**
 * Vyhľadá disciplínu podľa názvu, alebo vytvorí novú.
 * Automaticky parsuje kategóriu z formátu "kategória - názov".
 *
 * @param  PDO    $pdo      — PDO pripojenie
 * @param  string $fullName — plný názov disciplíny (napr. "atletika - beh na 100 m")
 * @return int               — ID disciplíny z tabuľky disciplines
 */
function getOrCreateDiscipline(PDO $pdo, string $fullName): int {
    $fullName = trim($fullName);

    // Hľadáme existujúcu disciplínu podľa názvu
    $stmt = $pdo->prepare("SELECT id FROM disciplines WHERE name = :name LIMIT 1");
    $stmt->execute([':name' => $fullName]);
    $id = $stmt->fetchColumn();

    if ($id) return (int)$id;

    // Parsujeme kategóriu z formátu "kategória - detailný názov"
    $category = null;
    $parts = explode(' - ', $fullName, 2);
    if (count($parts) === 2) {
        $category = trim($parts[0]);
    }

    $stmt = $pdo->prepare("INSERT INTO disciplines (name, category) VALUES (:name, :cat)");
    $stmt->execute([':name' => $fullName, ':cat' => $category]);
    return (int)$pdo->lastInsertId();
}

/**
 * Vyhľadá typ medaily/umiestnenia podľa poradia, alebo vytvorí nový.
 *
 * @param  PDO $pdo    — PDO pripojenie
 * @param  int $placing — umiestnenie (1 = zlato, 2 = striebro, 3 = bronz, ...)
 * @return int          — ID typu medaily z tabuľky medal_types
 */
function getOrCreateMedalType(PDO $pdo, int $placing): int {
    // Hľadáme existujúci typ podľa umiestnenia
    $stmt = $pdo->prepare("SELECT id FROM medal_types WHERE placing = :placing LIMIT 1");
    $stmt->execute([':placing' => $placing]);
    $id = $stmt->fetchColumn();

    if ($id) return (int)$id;

    // Vytvoríme názov a popis podľa umiestnenia
    switch ($placing) {
        case 1:  $name = 'Zlatá medaila';     $desc = '1. miesto'; break;
        case 2:  $name = 'Strieborná medaila'; $desc = '2. miesto'; break;
        case 3:  $name = 'Bronzová medaila';   $desc = '3. miesto'; break;
        default: $name = $placing . '. miesto'; $desc = 'Umiestnenie bez medaily'; break;
    }

    $stmt = $pdo->prepare("INSERT INTO medal_types (placing, name, description) VALUES (:placing, :name, :desc)");
    $stmt->execute([':placing' => $placing, ':name' => $name, ':desc' => $desc]);
    return (int)$pdo->lastInsertId();
}

/**
 * Konvertuje dátum z formátu DD/MM/YYYY (xlsx) na YYYY-MM-DD (MySQL).
 *
 * @param  string|null $date — dátum vo formáte "DD/MM/YYYY" alebo prázdny
 * @return string|null        — dátum "YYYY-MM-DD" alebo null ak nie je zadaný
 */
function convertDate(?string $date): ?string {
    if (empty(trim($date ?? ''))) return null;
    // Preskočíme hodnoty obsahujúce len # (Excel chyba formátovania)
    if (preg_match('/^#+$/', trim($date))) return null;
    $d = DateTime::createFromFormat('d/m/Y', trim($date));
    return $d ? $d->format('Y-m-d') : null;
}

/**
 * Spočíta prázdne polia v riadku CSV.
 *
 * @param  array $row — pole hodnôt z jedného riadku CSV
 * @return int         — počet prázdnych polí
 */
function countEmptyFields(array $row): int {
    $count = 0;
    foreach ($row as $value) {
        if ($value === null || trim($value) === '') {
            $count++;
        }
    }
    return $count;
}

/**
 * Automaticky deteguje oddeľovač v CSV súbore (čiarka alebo bodkočiarka).
 *
 * @param  string $filePath — cesta k CSV súboru
 * @return string            — oddeľovač (',' alebo ';')
 */
function detectCsvDelimiter(string $filePath): string {
    $handle = fopen($filePath, 'r');
    $firstLine = fgets($handle);
    fclose($handle);

    $semicolons = substr_count($firstLine, ';');
    $commas = substr_count($firstLine, ',');
    return ($semicolons > $commas) ? ';' : ',';
}
