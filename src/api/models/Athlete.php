<?php
/**
 * ==========================================================================
 * api/models/Athlete.php — Model pre prácu s olympionikmi v DB  **[2.1]**
 * ==========================================================================
 *
 * ČO JE MODEL?
 *   Model je "databázová vrstva" aplikácie. Controller nepozná SQL —
 *   len zavolá $model->getFiltered(['year' => 2024]) a dostane výsledky.
 *   Všetky SQL dotazy sú zapuzdrené tu.
 *
 *   Príklad toku:
 *   1. Klient: GET /api/athletes?year=2024
 *   2. Controller: $this->model->getFiltered(['year' => 2024])
 *   3. Model: SELECT ... FROM athletes ... WHERE og.year = 2024
 *   4. Model → Controller → Response::json() → klient dostane JSON
 *
 * PREČO PREPARED STATEMENTS?
 *   Všetky SQL dotazy používajú parametre (:name)
 *   namiesto priameho vkladania hodnôt do SQL.
 *   Toto chráni pred SQL Injection — útočník nemôže vložiť škodlivý
 *   SQL kód cez vstupné polia (napr. ' OR 1=1 --).
 *
 * ČO JE get-or-create PATTERN?
 *   Metódy ako getOrCreateCountryId('Slovensko') najprv skúsia nájsť
 *   krajinu v DB. Ak neexistuje, vytvoria ju. Toto zabezpečuje,
 *   že sa neduplikujú záznamy a API funguje aj s novými údajmi.
 *
 * ÚČEL:
 *   Zapuzdruje všetky databázové operácie nad olympionikmi.
 *   Controller volá metódy tohto modelu — oddelenie logiky od DB.
 *
 * ZODPOVEDÁ ZA BODY:
 *   (1) — CRUD operácie: pridávanie, čítanie, úprava, mazanie olympionikov
 *   (1) — Filtrovanie podľa typu OH, roku, umiestnenia a športu
 *
 * KONCEPT — Repository / Model Pattern:
 *   Trieda poskytuje metódy pre CRUD (Create, Read, Update, Delete)
 *   nad databázou. Controller nepozná SQL — len volá metódy modelu.
 *   Výhody: znovupoužiteľnosť, testovateľnosť, oddelenie zodpovedností.
 *
 * KONCEPT — PDO Prepared Statements:
 *   Všetky SQL dotazy používajú parametre (:name) namiesto priameho
 *   vkladania hodnôt. PDO automaticky escapuje parametre → ochrana
 *   pred SQL Injection útokom.
 */
class Athlete {

    /** @var PDO $pdo — aktívne PDO pripojenie k databáze */
    private PDO $pdo;

    /**
     * @param PDO $pdo — PDO pripojenie z connectDatabase()
     */
    public function __construct(PDO $pdo) {
        $this->pdo = $pdo;
    }

    /**
     * Získa zoznam olympionikov s voliteľným filtrovaním  **[2.1]**
     *
     * KONCEPT — Dynamické WHERE podmienky:
     *   Začíname s "WHERE 1=1" (vždy pravda) a pridávame podmienky
     *   len ak je filter zadaný. Toto zjednodušuje skladanie SQL.
     *
     * @param array $filters — asociatívne pole filtrov:
     *   'type'       => 'LOH' alebo 'ZOH' (typ olympiády)
     *   'year'       => rok olympiády (napr. 2024)
     *   'placing'    => umiestnenie (1, 2, 3...)
     *   'discipline' => názov disciplíny (alebo jeho časť)
     * @return array — pole záznamov o olympionikoch
     */
    public function getFiltered(array $filters = []): array {
        $where = " WHERE 1=1";
        $params = [];

        // Filter podľa typu olympiády (LOH / ZOH)
        if (!empty($filters['type'])) {
            $where .= " AND og.type = :type";
            $params[':type'] = $filters['type'];
        }

        // Filter podľa roku olympiády
        if (!empty($filters['year'])) {
            $where .= " AND og.year = :year";
            $params[':year'] = $filters['year'];
        }

        // Filter podľa umiestnenia (1 = zlato, 2 = striebro, ...)
        if (!empty($filters['placing'])) {
            $where .= " AND mt.placing = :placing";
            $params[':placing'] = (int)$filters['placing'];
        }

        // Filter podľa disciplíny (LIKE pre čiastočnú zhodu)
        if (!empty($filters['discipline'])) {
            $where .= " AND d.name LIKE :discipline";
            $params[':discipline'] = '%' . $filters['discipline'] . '%';
        }

        $sql = "
            SELECT
                a.id            AS athlete_id,
                a.first_name,
                a.last_name,
                a.birth_date,
                a.birth_place,
                cb.name         AS birth_country,
                a.death_date,
                a.death_place,
                cd.name         AS death_country,
                og.year         AS oh_year,
                og.type         AS oh_type,
                og.city         AS oh_city,
                oc.name         AS oh_country,
                d.name          AS discipline,
                mt.placing,
                mt.name         AS medal_name,
                am.id           AS medal_record_id
            FROM athlete_medals am
            JOIN athletes a         ON am.athlete_id = a.id
            JOIN olympic_games og   ON am.olympic_games_id = og.id
            JOIN disciplines d      ON am.discipline_id = d.id
            JOIN medal_types mt     ON am.medal_type_id = mt.id
            JOIN countries oc       ON og.country_id = oc.id
            LEFT JOIN countries cb  ON a.birth_country_id = cb.id
            LEFT JOIN countries cd  ON a.death_country_id = cd.id
            $where
            ORDER BY og.year DESC, a.last_name ASC
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Získa zoznam unikátnych olympionikov s ich medailami (zoskupené)  **[2.5]**
     *
     * @return array — pole atlétov, každý s poľom 'medals'
     */
    public function getGrouped(): array {
        // Najprv získame všetkých atlétov, ktorí majú aspoň jednu medailu
        $stmt = $this->pdo->query("
            SELECT DISTINCT a.id, a.first_name, a.last_name, a.birth_date,
                   a.birth_place, cb.name AS birth_country,
                   a.death_date, a.death_place, cd.name AS death_country
            FROM athletes a
            JOIN athlete_medals am ON am.athlete_id = a.id
            LEFT JOIN countries cb ON a.birth_country_id = cb.id
            LEFT JOIN countries cd ON a.death_country_id = cd.id
            ORDER BY a.last_name ASC, a.first_name ASC
        ");
        $athletes = $stmt->fetchAll();

        // Pre každého atléta načítame jeho medaily
        $medalStmt = $this->pdo->prepare("
            SELECT am.id AS medal_record_id, d.name AS discipline, mt.placing,
                   mt.name AS medal_name, og.year AS oh_year, og.type AS oh_type,
                   og.city AS oh_city, oc.name AS oh_country
            FROM athlete_medals am
            JOIN olympic_games og ON am.olympic_games_id = og.id
            JOIN countries oc     ON og.country_id = oc.id
            JOIN disciplines d   ON am.discipline_id = d.id
            JOIN medal_types mt  ON am.medal_type_id = mt.id
            WHERE am.athlete_id = :aid
            ORDER BY og.year DESC
        ");

        foreach ($athletes as &$athlete) {
            $medalStmt->execute([':aid' => $athlete['id']]);
            $athlete['medals'] = $medalStmt->fetchAll();
        }

        return $athletes;
    }

    /**
     * Vymaže jeden medailový záznam  **[2.5]**
     *
     * @param int $medalRecordId — ID z athlete_medals
     * @return bool
     */
    public function deleteMedalRecord(int $medalRecordId): bool {
        $stmt = $this->pdo->prepare("DELETE FROM athlete_medals WHERE id = :id");
        $stmt->execute([':id' => $medalRecordId]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Pridá medailu existujúcemu atlétovi (verejná verzia)  **[2.5]**
     *
     * @param int   $athleteId — ID atléta
     * @param array $medal     — údaje o medaile
     * @return bool
     */
    public function addMedalPublic(int $athleteId, array $medal): bool {
        // Overíme existenciu atléta
        $stmt = $this->pdo->prepare("SELECT id FROM athletes WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $athleteId]);
        if (!$stmt->fetchColumn()) return false;

        return $this->addMedal($athleteId, $medal);
    }

    /**
     * DataTables server-side processing endpoint  **[2.2]**
     *
     * Vracia dáta vo formáte pre DataTables: draw, recordsTotal, recordsFiltered, data.
     * Podporuje stránkovanie (LIMIT/OFFSET), fulltextové hľadanie a zoradenie.
     *
     * KONCEPT — Server-side processing:
     *   DataTables pošle parametre aktuálnej stránky (start, length, order, search).
     *   Server vráti len príslušné záznamy + celkový počet pre pagination.
     *
     * @param array $params — GET parametre z DataTables
     * @return array — DataTables JSON štruktúra
     */
    public function getDatatable(array $params): array {
        // DataTables parametre
        $draw   = isset($params['draw'])   ? (int)$params['draw']   : 1;
        $start  = isset($params['start'])  ? (int)$params['start']  : 0;
        $length = isset($params['length']) ? (int)$params['length'] : 20;
        $search = isset($params['search']['value']) ? trim($params['search']['value']) : '';

        // Vlastné filtre z index.php
        $filterYear       = isset($params['filterYear']) && $params['filterYear'] !== '' ? (int)$params['filterYear'] : null;
        $filterDiscipline = isset($params['filterDiscipline']) && $params['filterDiscipline'] !== '' ? trim($params['filterDiscipline']) : null;

        // Dynamické stĺpcové indexy (závisia od viditeľnosti stĺpcov)
        $showYear       = !$filterYear;
        $showDiscipline = !$filterDiscipline;

        $ci = 0;
        $colMap = [];
        $colMap[$ci++] = 'a.last_name';
        $colMap[$ci++] = 'a.first_name';
        if ($showYear) $colMap[$ci++] = 'og.year';
        $colMap[$ci++] = 'og.type';
        $colMap[$ci++] = 'c.name';
        if ($showDiscipline) $colMap[$ci++] = 'd.name';
        $colMap[$ci++] = 'mt.placing';

        // WHERE podmienky
        $where = " WHERE 1=1";
        $bindParams = [];

        if ($filterYear) {
            $where .= " AND og.year = :year";
            $bindParams[':year'] = $filterYear;
        }
        if ($filterDiscipline) {
            $where .= " AND d.name = :discipline";
            $bindParams[':discipline'] = $filterDiscipline;
        }
        if ($search !== '') {
            $where .= " AND (a.last_name LIKE :s1 OR a.first_name LIKE :s2 OR d.name LIKE :s3)";
            $bindParams[':s1'] = '%' . $search . '%';
            $bindParams[':s2'] = '%' . $search . '%';
            $bindParams[':s3'] = '%' . $search . '%';
        }

        // Základný FROM + JOIN
        $baseSql = "
            FROM athlete_medals am
            JOIN athletes a        ON am.athlete_id = a.id
            JOIN olympic_games og  ON am.olympic_games_id = og.id
            JOIN disciplines d     ON am.discipline_id = d.id
            JOIN medal_types mt    ON am.medal_type_id = mt.id
            JOIN countries c       ON a.birth_country_id = c.id
        ";

        // Celkový počet (bez filtrov)
        $totalStmt = $this->pdo->query("SELECT COUNT(*) " . $baseSql);
        $recordsTotal = (int)$totalStmt->fetchColumn();

        // Počet po filtrovaní
        $filteredStmt = $this->pdo->prepare("SELECT COUNT(*) " . $baseSql . $where);
        $filteredStmt->execute($bindParams);
        $recordsFiltered = (int)$filteredStmt->fetchColumn();

        // ORDER BY
        $orderSql = '';
        if (isset($params['order']) && is_array($params['order'])) {
            $orderParts = [];
            foreach ($params['order'] as $o) {
                $colIdx = (int)$o['column'];
                $dir = strtolower($o['dir']) === 'desc' ? 'DESC' : 'ASC';
                if (isset($colMap[$colIdx])) {
                    $orderParts[] = $colMap[$colIdx] . ' ' . $dir;
                }
            }
            if (!empty($orderParts)) {
                $orderSql = ' ORDER BY ' . implode(', ', $orderParts);
            }
        }
        if (empty($orderSql)) {
            $orderSql = ' ORDER BY og.year DESC, a.last_name ASC';
        }

        // LIMIT / OFFSET
        $limitSql = '';
        if ($length > 0) {
            $limitSql = " LIMIT {$length} OFFSET {$start}";
        }

        // Hlavný SELECT
        $dataSql = "
            SELECT a.id AS athlete_id, a.first_name, a.last_name,
                   og.year AS oh_year, og.type AS oh_type, c.name AS birth_country,
                   d.name AS discipline, mt.placing, mt.name AS medal_name, am.id AS medal_record_id
            " . $baseSql . $where . $orderSql . $limitSql;

        $dataStmt = $this->pdo->prepare($dataSql);
        $dataStmt->execute($bindParams);
        $rows = $dataStmt->fetchAll();

        // Formátovanie pre DataTables (pole polí)
        $data = [];
        foreach ($rows as $row) {
            $record = [];
            $record[] = '<a href="' . (defined('APP_BASE') ? APP_BASE : '/') . 'detail.php?id=' . (int)$row['athlete_id'] . '">'
                      . htmlspecialchars($row['last_name']) . '</a>';
            $record[] = htmlspecialchars($row['first_name']);
            if ($showYear) $record[] = (int)$row['oh_year'];
            $record[] = htmlspecialchars($row['oh_type']);
            $record[] = htmlspecialchars($row['birth_country']);
            if ($showDiscipline) $record[] = htmlspecialchars($row['discipline']);
            $record[] = htmlspecialchars($row['medal_name']);
            $data[] = $record;
        }

        return [
            'draw'            => $draw,
            'recordsTotal'    => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data'            => $data,
        ];
    }

    /**
     * Získa detail jedného olympionika podľa ID  **[2.1]**
     *
     * @param int $id — ID atléta z tabuľky athletes
     * @return array|null — údaje atléta + jeho medaily, alebo null
     */
    public function getById(int $id): ?array {
        // Základné údaje atléta
        $stmt = $this->pdo->prepare("
            SELECT a.id, a.first_name, a.last_name, a.birth_date, a.birth_place,
                   cb.name AS birth_country, a.death_date, a.death_place,
                   cd.name AS death_country
            FROM athletes a
            LEFT JOIN countries cb ON a.birth_country_id = cb.id
            LEFT JOIN countries cd ON a.death_country_id = cd.id
            WHERE a.id = :id LIMIT 1
        ");
        $stmt->execute([':id' => $id]);
        $athlete = $stmt->fetch();

        if (!$athlete) return null;

        // Medaily atléta
        $stmt = $this->pdo->prepare("
            SELECT am.id AS medal_record_id, d.name AS discipline, mt.placing,
                   mt.name AS medal_name, og.year AS oh_year, og.type AS oh_type,
                   og.city AS oh_city, oc.name AS oh_country
            FROM athlete_medals am
            JOIN olympic_games og ON am.olympic_games_id = og.id
            JOIN countries oc     ON og.country_id = oc.id
            JOIN disciplines d   ON am.discipline_id = d.id
            JOIN medal_types mt  ON am.medal_type_id = mt.id
            WHERE am.athlete_id = :id
            ORDER BY og.year ASC
        ");
        $stmt->execute([':id' => $id]);
        $athlete['medals'] = $stmt->fetchAll();

        return $athlete;
    }

    /**
     * Pridá nového olympionika aj s medailovými záznamami  **[2.1]**
     *
     * Ošetrené: Ak atlét s rovnakým menom a dátumom narodenia existuje,
     * pridajú sa iba nové medailové záznamy (osoba sa neduplikuje).
     *
     * KONCEPT — Transakcia (Database Transaction):
     *   beginTransaction() → commit() alebo rollBack()
     *   Zabezpečuje, že buď sa vykonajú VŠETKY operácie, alebo ŽIADNA.
     *   Ak niečo zlyhá uprostred, rollBack() vráti DB do pôvodného stavu.
     *
     * @param array $data — údaje o atlétovi a jeho medailách
     * @return array — ['athlete_id' => int, 'medals_added' => int]
     * @throws \Exception — ak chýbajú povinné polia
     */
    public function create(array $data): array {
        // Validácia povinných polí
        $required = ['first_name', 'last_name'];
        foreach ($required as $field) {
            if (empty($data[$field])) {
                throw new \InvalidArgumentException("Chýba povinné pole: $field");
            }
        }

        $this->pdo->beginTransaction();

        try {
            // Uložíme/nájdeme krajinu narodenia
            $birthCountryId = null;
            if (!empty($data['birth_country'])) {
                $birthCountryId = $this->getOrCreateCountryId($data['birth_country']);
            }

            // Uložíme/nájdeme krajinu úmrtia
            $deathCountryId = null;
            if (!empty($data['death_country'])) {
                $deathCountryId = $this->getOrCreateCountryId($data['death_country']);
            }

            // Hľadáme existujúceho atléta (meno + priezvisko + dátum narodenia)
            $birthDate = !empty($data['birth_date']) ? $data['birth_date'] : null;
            $stmt = $this->pdo->prepare("
                SELECT id FROM athletes
                WHERE first_name = :fn AND last_name = :ln
                  AND (birth_date = :bd OR (birth_date IS NULL AND :bd2 IS NULL))
                LIMIT 1
            ");
            $stmt->execute([
                ':fn'  => trim($data['first_name']),
                ':ln'  => trim($data['last_name']),
                ':bd'  => $birthDate,
                ':bd2' => $birthDate,
            ]);
            $athleteId = $stmt->fetchColumn();

            if (!$athleteId) {
                // INSERT nového atléta
                $stmt = $this->pdo->prepare("
                    INSERT INTO athletes (first_name, last_name, birth_date, birth_place,
                                          birth_country_id, death_date, death_place, death_country_id)
                    VALUES (:fn, :ln, :bd, :bp, :bc, :dd, :dp, :dc)
                ");
                $stmt->execute([
                    ':fn' => trim($data['first_name']),
                    ':ln' => trim($data['last_name']),
                    ':bd' => $birthDate,
                    ':bp' => $data['birth_place'] ?? null,
                    ':bc' => $birthCountryId,
                    ':dd' => $data['death_date'] ?? null,
                    ':dp' => $data['death_place'] ?? null,
                    ':dc' => $deathCountryId,
                ]);
                $athleteId = (int)$this->pdo->lastInsertId();
            } else {
                $athleteId = (int)$athleteId;
            }

            // Spracovanie medailí
            $medalsAdded = 0;
            if (!empty($data['medals']) && is_array($data['medals'])) {
                foreach ($data['medals'] as $medal) {
                    $added = $this->addMedal($athleteId, $medal);
                    if ($added) $medalsAdded++;
                }
            }

            $this->pdo->commit();
            return ['athlete_id' => $athleteId, 'medals_added' => $medalsAdded];

        } catch (\Exception $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Pridá viacerých olympionikov naraz z JSON poľa  **[2.1]**
     *
     * @param array $athletes — pole objektov s údajmi o atlétoch
     * @return array — výsledky pre každého atléta
     */
    public function createBulk(array $athletes): array {
        $results = [];
        foreach ($athletes as $i => $data) {
            try {
                $result = $this->create($data);
                $results[] = [
                    'index'      => $i,
                    'status'     => 'ok',
                    'athlete_id' => $result['athlete_id'],
                    'medals_added' => $result['medals_added'],
                ];
            } catch (\Exception $e) {
                $results[] = [
                    'index'  => $i,
                    'status' => 'error',
                    'error'  => $e->getMessage(),
                ];
            }
        }
        return $results;
    }

    /**
     * Upraví údaje existujúceho atléta  **[2.1]**
     *
     * Aktualizuje len polia, ktoré sú v $data (čiastočný update).
     *
     * @param int   $id   — ID atléta
     * @param array $data — údaje na aktualizáciu
     * @return bool — true ak sa záznam aktualizoval
     */
    public function update(int $id, array $data): bool {
        // Overíme existenciu atléta
        $stmt = $this->pdo->prepare("SELECT id FROM athletes WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        if (!$stmt->fetchColumn()) return false;

        // Zostavíme SET klauzulu dynamicky podľa dodaných polí
        $sets = [];
        $params = [':id' => $id];

        $fieldMap = [
            'first_name'  => 'first_name',
            'last_name'   => 'last_name',
            'birth_date'  => 'birth_date',
            'birth_place' => 'birth_place',
            'death_date'  => 'death_date',
            'death_place' => 'death_place',
        ];

        foreach ($fieldMap as $jsonKey => $dbCol) {
            if (array_key_exists($jsonKey, $data)) {
                $sets[] = "$dbCol = :$jsonKey";
                $params[":$jsonKey"] = $data[$jsonKey] !== '' ? $data[$jsonKey] : null;
            }
        }

        // Krajina narodenia
        if (array_key_exists('birth_country', $data)) {
            $bcId = !empty($data['birth_country'])
                ? $this->getOrCreateCountryId($data['birth_country'])
                : null;
            $sets[] = "birth_country_id = :bc";
            $params[':bc'] = $bcId;
        }

        // Krajina úmrtia
        if (array_key_exists('death_country', $data)) {
            $dcId = !empty($data['death_country'])
                ? $this->getOrCreateCountryId($data['death_country'])
                : null;
            $sets[] = "death_country_id = :dc";
            $params[':dc'] = $dcId;
        }

        if (empty($sets)) return true; // Nič na aktualizáciu

        $sql = "UPDATE athletes SET " . implode(', ', $sets) . " WHERE id = :id";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return true;
    }

    /**
     * Vymaže atléta a všetky jeho medailové záznamy (CASCADE)  **[2.1]**
     *
     * KONCEPT — ON DELETE CASCADE:
     *   Tabuľka athlete_medals má FK s ON DELETE CASCADE.
     *   Vymazanie atléta automaticky vymaže aj jeho medaily.
     *
     * @param int $id — ID atléta
     * @return bool — true ak sa záznam vymazal
     */
    public function delete(int $id): bool {
        $stmt = $this->pdo->prepare("DELETE FROM athletes WHERE id = :id");
        $stmt->execute([':id' => $id]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Pridá medailový záznam pre atléta  **[2.1]**
     *
     * @param int   $athleteId — ID atléta
     * @param array $medal     — údaje o medaile
     * @return bool — true ak bola medaila pridaná (false ak duplicitná)
     */
    private function addMedal(int $athleteId, array $medal): bool {
        // Povinné: rok, typ OH, disciplína, umiestnenie
        if (empty($medal['oh_year']) || empty($medal['oh_type']) ||
            empty($medal['discipline']) || !isset($medal['placing'])) {
            return false;
        }

        // Krajina konania OH
        $gameCountryId = $this->getOrCreateCountryId($medal['oh_country'] ?? 'Neznáma');

        // Olympijské hry
        $gameId = $this->getOrCreateGamesId(
            $medal['oh_year'], $medal['oh_type'],
            $medal['oh_city'] ?? '', $gameCountryId
        );

        // Disciplína
        $disciplineId = $this->getOrCreateDisciplineId($medal['discipline']);

        // Typ medaily
        $medalTypeId = $this->getOrCreateMedalTypeId((int)$medal['placing']);

        // Kontrola duplicity
        $stmt = $this->pdo->prepare("
            SELECT id FROM athlete_medals
            WHERE athlete_id = :aid AND olympic_games_id = :gid
              AND discipline_id = :did AND medal_type_id = :mid
            LIMIT 1
        ");
        $stmt->execute([
            ':aid' => $athleteId, ':gid' => $gameId,
            ':did' => $disciplineId, ':mid' => $medalTypeId,
        ]);

        if ($stmt->fetchColumn()) return false; // Duplicitný záznam

        $stmt = $this->pdo->prepare("
            INSERT INTO athlete_medals (athlete_id, olympic_games_id, discipline_id, medal_type_id)
            VALUES (:aid, :gid, :did, :mid)
        ");
        $stmt->execute([
            ':aid' => $athleteId, ':gid' => $gameId,
            ':did' => $disciplineId, ':mid' => $medalTypeId,
        ]);
        return true;
    }

    // ================================================================
    // Pomocné metódy pre get-or-create entity
    // ================================================================

    private function getOrCreateCountryId(string $name): int {
        $name = trim($name);
        $stmt = $this->pdo->prepare("SELECT id FROM countries WHERE name = :n LIMIT 1");
        $stmt->execute([':n' => $name]);
        $id = $stmt->fetchColumn();
        if ($id) return (int)$id;

        $stmt = $this->pdo->prepare("INSERT INTO countries (name) VALUES (:n)");
        $stmt->execute([':n' => $name]);
        return (int)$this->pdo->lastInsertId();
    }

    private function getOrCreateGamesId(string $year, string $type, string $city, int $countryId): int {
        $stmt = $this->pdo->prepare("SELECT id FROM olympic_games WHERE year = :y AND type = :t LIMIT 1");
        $stmt->execute([':y' => $year, ':t' => $type]);
        $id = $stmt->fetchColumn();
        if ($id) return (int)$id;

        $stmt = $this->pdo->prepare("INSERT INTO olympic_games (year, type, city, country_id) VALUES (:y,:t,:c,:ci)");
        $stmt->execute([':y' => $year, ':t' => $type, ':c' => $city, ':ci' => $countryId]);
        return (int)$this->pdo->lastInsertId();
    }

    private function getOrCreateDisciplineId(string $name): int {
        $name = trim($name);
        $stmt = $this->pdo->prepare("SELECT id FROM disciplines WHERE name = :n LIMIT 1");
        $stmt->execute([':n' => $name]);
        $id = $stmt->fetchColumn();
        if ($id) return (int)$id;

        $category = null;
        $parts = explode(' - ', $name, 2);
        if (count($parts) === 2) $category = trim($parts[0]);

        $stmt = $this->pdo->prepare("INSERT INTO disciplines (name, category) VALUES (:n,:c)");
        $stmt->execute([':n' => $name, ':c' => $category]);
        return (int)$this->pdo->lastInsertId();
    }

    private function getOrCreateMedalTypeId(int $placing): int {
        $stmt = $this->pdo->prepare("SELECT id FROM medal_types WHERE placing = :p LIMIT 1");
        $stmt->execute([':p' => $placing]);
        $id = $stmt->fetchColumn();
        if ($id) return (int)$id;

        switch ($placing) {
            case 1:  $name = 'Zlatá medaila';     $desc = '1. miesto'; break;
            case 2:  $name = 'Strieborná medaila'; $desc = '2. miesto'; break;
            case 3:  $name = 'Bronzová medaila';   $desc = '3. miesto'; break;
            default: $name = $placing . '. miesto'; $desc = 'Umiestnenie'; break;
        }

        $stmt = $this->pdo->prepare("INSERT INTO medal_types (placing, name, description) VALUES (:p,:n,:d)");
        $stmt->execute([':p' => $placing, ':n' => $name, ':d' => $desc]);
        return (int)$this->pdo->lastInsertId();
    }

    /**
     * Získa jeden záznam z athlete_medals podľa ID  **[2.5]**
     * Používané pri predvyplnení editačného formulára.
     *
     * @param int $medalRecordId — ID z tabuľky athlete_medals
     * @return array|null
     */
    public function getMedalRecord(int $medalRecordId): ?array {
        $stmt = $this->pdo->prepare("
            SELECT am.id, a.id AS athlete_id, a.first_name, a.last_name,
                   a.birth_date, a.birth_place, cb.name AS birth_country,
                   a.death_date, a.death_place, cd.name AS death_country,
                   og.year AS oh_year, og.type AS oh_type, og.city AS oh_city,
                   oc.name AS oh_country, d.name AS discipline,
                   mt.placing, mt.name AS medal_name
            FROM athlete_medals am
            JOIN athletes a ON am.athlete_id = a.id
            JOIN olympic_games og ON am.olympic_games_id = og.id
            JOIN countries oc ON og.country_id = oc.id
            JOIN disciplines d ON am.discipline_id = d.id
            JOIN medal_types mt ON am.medal_type_id = mt.id
            LEFT JOIN countries cb ON a.birth_country_id = cb.id
            LEFT JOIN countries cd ON a.death_country_id = cd.id
            WHERE am.id = :id LIMIT 1
        ");
        $stmt->execute([':id' => $medalRecordId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Aktualizuje medailový záznam (athlete_medals)  **[2.5]**
     *
     * @param int   $medalRecordId — ID z athlete_medals
     * @param array $data          — nové údaje
     * @return bool
     */
    public function updateMedalRecord(int $medalRecordId, array $data): bool {
        // Overíme existenciu
        $stmt = $this->pdo->prepare("SELECT athlete_id FROM athlete_medals WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $medalRecordId]);
        $athleteId = $stmt->fetchColumn();
        if (!$athleteId) return false;

        $this->pdo->beginTransaction();
        try {
            // Ak sú údaje o atlétovi, aktualizujeme
            if (!empty($data['first_name']) || !empty($data['last_name'])) {
                $this->update((int)$athleteId, $data);
            }

            // Aktualizácia medailového záznamu (OH, disciplína, umiestnenie)
            $params = [':id' => $medalRecordId];
            $sets = [];

            if (!empty($data['oh_year']) && !empty($data['oh_type'])) {
                $gameCountryId = $this->getOrCreateCountryId($data['oh_country'] ?? 'Neznáma');
                $gameId = $this->getOrCreateGamesId(
                    $data['oh_year'], $data['oh_type'],
                    $data['oh_city'] ?? '', $gameCountryId
                );
                $sets[] = "olympic_games_id = :gid";
                $params[':gid'] = $gameId;
            }

            if (!empty($data['discipline'])) {
                $disciplineId = $this->getOrCreateDisciplineId($data['discipline']);
                $sets[] = "discipline_id = :did";
                $params[':did'] = $disciplineId;
            }

            if (isset($data['placing'])) {
                $medalTypeId = $this->getOrCreateMedalTypeId((int)$data['placing']);
                $sets[] = "medal_type_id = :mid";
                $params[':mid'] = $medalTypeId;
            }

            if (!empty($sets)) {
                $sql = "UPDATE athlete_medals SET " . implode(', ', $sets) . " WHERE id = :id";
                $stmt = $this->pdo->prepare($sql);
                $stmt->execute($params);
            }

            $this->pdo->commit();
            return true;
        } catch (\Exception $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }
}
