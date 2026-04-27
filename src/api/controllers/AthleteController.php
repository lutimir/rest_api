<?php
/**
 * ==========================================================================
 * api/controllers/AthleteController.php — REST ovládač olympionikov  **[2.1]**
 * ==========================================================================
 *
 * ČO JE CONTROLLER?
 *   Controller je "mozog" API. Keď router zistí, že URL sedí na nejakú route,
 *   zavolá príslušnú metódu controlleru. Controller:
 *   1. Skontroluje, či je používateľ prihlásený (JWT)
 *   2. Prečíta dáta z požiadavky (telo JSON, URL parametre)
 *   3. Zavolá model (databázovú vrstvu) na vykonanie operácie
 *   4. Vráti odpoveď cez Response::json()
 *
 *   Príklad: DELETE /api/athletes/42
 *   → Router zavolá AthleteController::delete(42)
 *   → Controller overí JWT token
 *   → Zavolá $model->delete(42) (vymaže z DB)
 *   → Vráti {"message": "Olympionik vymazaný"}
 *
 * PREČO ODDELENÝ CONTROLLER OD MODELU?
 *   Controller sa stará o HTTP (vstupy, výstupy, status kódy).
 *   Model sa stará o databázu (SQL dotazy).
 *   Toto oddelenie (MVC pattern) robí kód prehľadnejší a testovateľnejší.
 *
 * ÚČEL:
 *   Implementuje logiku všetkých REST API endpointov pre olympionikov.
 *   Každá verejná metóda zodpovedá jednému endpointu.
 *
 * ZODPOVEDÁ ZA BODY:
 *   (1) — REST API metódy: GET (zoznam, detail), POST (pridanie, bulk),
 *          PUT (úprava), DELETE (vymazanie)
 *   (3) — Správne HTTP kódy: 200, 201, 400, 404, 409, 500
 *   (8) BONUS — JWT autentifikácia (requireAuth na mutačných endpointoch)
 *
 * KONCEPT — REST (Representational State Transfer):
 *   GET    /athletes       → zoznam (index)
 *   GET    /athletes/{id}  → detail (show)
 *   POST   /athletes       → vytvorenie (create)
 *   POST   /athletes/bulk  → hromadné vytvorenie (createBulk)
 *   PUT    /athletes/{id}  → úprava (update)
 *   DELETE /athletes/{id}  → vymazanie (delete)
 *
 * KONCEPT — php://input:
 *   Špeciálny PHP stream, ktorý obsahuje surové telo HTTP požiadavky.
 *   Pri POST/PUT s JSON dátami musíme čítať telo cez file_get_contents('php://input')
 *   a potom dekódovať cez json_decode().
 *   $_POST funguje LEN pre application/x-www-form-urlencoded a multipart/form-data.
 *
 * KONCEPT — HTTP Status Kódy (používané v tomto controlleri):
 *   200 OK          — úspešné čítanie alebo aktualizácia
 *   201 Created     — úspešné vytvorenie nového záznamu
 *   400 Bad Request — chybný vstup od klienta (chýba pole, zlý formát)
 *   401 Unauthorized — chýba alebo neplatný JWT token
 *   404 Not Found   — záznam s daným ID neexistuje
 *   409 Conflict    — záznam už existuje (duplicita)
 *   500 Internal    — neočakávaná chyba na serveri
 */

// Načítame potrebné závislosti
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../models/Athlete.php';
require_once __DIR__ . '/../Response.php';
require_once __DIR__ . '/../JWTHelper.php';

class AthleteController {

    /** @var Athlete $model — inštancia modelu pre DB operácie */
    private Athlete $model;

    /**
     * Konštruktor — vytvorí DB pripojenie a inicializuje model.
     *
     * KONCEPT — global:
     *   Sprístupníme premenné definované v config.php ($hostname atď.).
     *   V OOP by sme radšej použili Dependency Injection, ale pre
     *   jednoduchosť používame global (ako v zadaní).
     */
    public function __construct() {
        global $hostname, $database, $username, $password;
        $pdo = connectDatabase($hostname, $database, $username, $password);
        if (!$pdo) {
            Response::json(['error' => 'Database connection failed'], 500);
        }
        $this->model = new Athlete($pdo);
    }

    /**
     * GET /athletes — Zoznam olympionikov s voliteľným filtrovaním  **[2.1, 2.2]**
     *
     * Query parametre (všetky voliteľné):
     *   ?type=LOH         → filter podľa typu OH
     *   ?year=2024        → filter podľa roku
     *   ?placing=1        → filter podľa umiestnenia
     *   ?discipline=beh   → filter podľa disciplíny (LIKE)
     *
     * Tieto filtre zodpovedajú bodu (1) zadania:
     * "nezadanie niektorého z údajov znamená, že daný filter nebude použitý"
     */
    public function index(): void {
        $filters = [];

        if (!empty($_GET['type'])) {
            $filters['type'] = $_GET['type'];
        }
        if (!empty($_GET['year'])) {
            $filters['year'] = $_GET['year'];
        }
        if (!empty($_GET['placing'])) {
            $filters['placing'] = $_GET['placing'];
        }
        if (!empty($_GET['discipline'])) {
            $filters['discipline'] = $_GET['discipline'];
        }

        $data = $this->model->getFiltered($filters);
        Response::json($data);
    }

    /**
     * GET /athletes/datatable — DataTables server-side processing  **[2.2]**
     *
     * Tento endpoint vracia dáta vo formáte, ktorý DataTables očakáva:
     * { draw, recordsTotal, recordsFiltered, data: [[...], ...] }
     *
     * Prijíma štandardné DataTables parametre:
     *   draw, start, length, search[value], order[0][column], order[0][dir]
     * + vlastné filtre: filterYear, filterDiscipline
     *
     * KONCEPT — Server-side processing (DataTables):
     *   Namiesto načítania VŠETKÝCH záznamov na klienta, DataTables pošle
     *   parametre stránky (start/length) a server vráti len príslušnú stránku.
     */
    public function datatable(): void {
        $data = $this->model->getDatatable($_GET);
        Response::json($data);
    }

    /**
     * GET /athletes/{id} — Detail jedného olympionika  **[2.1]**
     *
     * @param string $id — ID atléta z URL (string, pretypujeme na int)
     */
    public function show(string $id): void {
        $athlete = $this->model->getById((int)$id);

        if (!$athlete) {
            Response::json(['error' => 'Olympionik nenájdený'], 404);
        }

        Response::json($athlete);
    }

    /**
     * POST /athletes — Pridanie nového olympionika  **[2.1, 2.8]**
     *
     * Vyžaduje JWT autentifikáciu (BONUS bod 8).
     * Telo požiadavky (JSON):
     * {
     *   "first_name": "Peter",
     *   "last_name": "Sagan",
     *   "birth_date": "1990-01-26",
     *   "birth_place": "Žilina",
     *   "birth_country": "Slovensko",
     *   "medals": [
     *     {
     *       "oh_year": "2016", "oh_type": "LOH", "oh_city": "Rio",
     *       "oh_country": "Brazília", "discipline": "cyklistika",
     *       "placing": 1
     *     }
     *   ]
     * }
     */
    public function create(): void {
        // JWT autentifikácia — vracia 401 ak token chýba/je neplatný  **[2.8]**
        JWTHelper::requireAuth();

        // Prečítame JSON telo požiadavky
        $data = json_decode(file_get_contents('php://input'), true);

        if (!$data || empty($data['first_name']) || empty($data['last_name'])) {
            Response::json(['error' => 'Povinné polia: first_name, last_name'], 400);
        }

        try {
            $result = $this->model->create($data);
            Response::json([
                'message'      => 'Olympionik pridaný',
                'athlete_id'   => $result['athlete_id'],
                'medals_added' => $result['medals_added'],
            ], 201);
        } catch (\InvalidArgumentException $e) {
            Response::json(['error' => $e->getMessage()], 400);
        } catch (\PDOException $e) {
            // Duplicitný záznam (UNIQUE constraint violation)
            if ($e->getCode() == '23000') {
                Response::json(['error' => 'Duplicitný záznam'], 409);
            }
            Response::json(['error' => 'Chyba databázy'], 500);
        }
    }

    /**
     * POST /athletes/bulk — Hromadné pridanie olympionikov z JSON  **[2.1, 2.8]**
     *
     * Telo požiadavky: pole objektov (rovnakú štruktúru ako single create).
     * [
     *   { "first_name": "Peter", "last_name": "Sagan", "medals": [...] },
     *   { "first_name": "Anastasiya", "last_name": "Kuzminová", "medals": [...] }
     * ]
     */
    public function createBulk(): void {
        JWTHelper::requireAuth();  // **[2.8]**

        $athletes = json_decode(file_get_contents('php://input'), true);

        if (!$athletes || !is_array($athletes)) {
            Response::json(['error' => 'Očakávané je pole olympionikov (JSON array)'], 400);
        }

        $results = $this->model->createBulk($athletes);

        $added  = count(array_filter($results, fn($r) => $r['status'] === 'ok'));
        $errors = count(array_filter($results, fn($r) => $r['status'] === 'error'));

        Response::json([
            'message' => "Spracovaných: " . count($athletes) . ", pridaných: $added, chýb: $errors",
            'results' => $results,
        ], $errors > 0 && $added === 0 ? 400 : 201);
    }

    /**
     * PUT /athletes/{id} — Úprava údajov olympionika  **[2.1, 2.8]**
     *
     * Telo požiadavky (JSON) — len polia, ktoré chceme zmeniť:
     * { "first_name": "Nové meno", "birth_place": "Bratislava" }
     *
     * @param string $id — ID atléta
     */
    public function update(string $id): void {
        JWTHelper::requireAuth();  // **[2.8]**

        $data = json_decode(file_get_contents('php://input'), true);

        if (!$data) {
            Response::json(['error' => 'Prázdne alebo neplatné JSON telo'], 400);
        }

        try {
            $updated = $this->model->update((int)$id, $data);

            if (!$updated) {
                Response::json(['error' => 'Olympionik nenájdený'], 404);
            }

            Response::json(['message' => 'Údaje boli aktualizované']);
        } catch (\PDOException $e) {
            Response::json(['error' => 'Chyba databázy'], 500);
        }
    }

    /**
     * DELETE /athletes/{id} — Vymazanie olympionika a všetkých jeho medailí  **[2.1, 2.8]**
     *
     * ON DELETE CASCADE zabezpečí vymazanie súvisiacich záznamov v athlete_medals.
     *
     * @param string $id — ID atléta
     */
    public function delete(string $id): void {
        JWTHelper::requireAuth();  // **[2.8]**

        $deleted = $this->model->delete((int)$id);

        if (!$deleted) {
            Response::json(['error' => 'Olympionik nenájdený'], 404);
        }

        Response::json(['message' => 'Olympionik a všetky jeho záznamy boli vymazané']);
    }

    /**
     * GET /athletes/grouped — Zoznam unikátnych olympionikov s medailami  **[2.5]**
     */
    public function grouped(): void {
        $data = $this->model->getGrouped();
        Response::json($data);
    }

    /**
     * POST /athletes/{id}/medals — Pridanie medaily existujúcemu atlétovi  **[2.5]**
     */
    public function addMedal(string $id): void {
        JWTHelper::requireAuth();

        $data = json_decode(file_get_contents('php://input'), true);
        if (!$data || empty($data['oh_year']) || empty($data['oh_type']) || empty($data['discipline']) || !isset($data['placing'])) {
            Response::json(['error' => 'Povinné polia: oh_year, oh_type, discipline, placing'], 400);
        }

        try {
            $added = $this->model->addMedalPublic((int)$id, $data);
            if (!$added) {
                Response::json(['error' => 'Atlét nenájdený alebo duplicitná medaila'], 409);
            }
            Response::json(['message' => 'Medaila pridaná'], 201);
        } catch (\PDOException $e) {
            Response::json(['error' => 'Chyba databázy'], 500);
        }
    }

    /**
     * DELETE /athletes/medal/{id} — Vymazanie jedného medailového záznamu  **[2.5]**
     */
    public function deleteMedal(string $id): void {
        JWTHelper::requireAuth();

        $deleted = $this->model->deleteMedalRecord((int)$id);
        if (!$deleted) {
            Response::json(['error' => 'Záznam nenájdený'], 404);
        }
        Response::json(['message' => 'Medailový záznam vymazaný']);
    }

    /**
     * GET /athletes/medal/{id} — Detail jedného medailového záznamu  **[2.5]**
     * Používané pre predvyplnenie editačného formulára (private zóna).
     *
     * @param string $id — ID z tabuľky athlete_medals
     */
    public function showMedal(string $id): void {
        $record = $this->model->getMedalRecord((int)$id);
        if (!$record) {
            Response::json(['error' => 'Záznam nenájdený'], 404);
        }
        Response::json($record);
    }

    /**
     * PUT /athletes/medal/{id} — Úprava medailového záznamu  **[2.5, 2.8]**
     *
     * @param string $id — ID z tabuľky athlete_medals
     */
    public function updateMedal(string $id): void {
        JWTHelper::requireAuth();  // **[2.8]**

        $data = json_decode(file_get_contents('php://input'), true);
        if (!$data) {
            Response::json(['error' => 'Prázdne alebo neplatné JSON telo'], 400);
        }

        try {
            $updated = $this->model->updateMedalRecord((int)$id, $data);
            if (!$updated) {
                Response::json(['error' => 'Záznam nenájdený'], 404);
            }
            Response::json(['message' => 'Záznam bol aktualizovaný']);
        } catch (\PDOException $e) {
            Response::json(['error' => 'Chyba databázy'], 500);
        }
    }
}
