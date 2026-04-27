<?php
/**
 * ==========================================================================
 * api/index.php — Hlavný vstupný bod REST API (Front Controller)  **[2.1]**
 * ==========================================================================
 *
 * ČO JE REST API?
 *   REST (Representational State Transfer) je štýl vytvárania webových služieb.
 *   Namiesto toho, aby server generoval HTML stránky, vracia iba surové DÁTA
 *   vo formáte JSON. Klient (prehliadač, mobilná appka, Hoppscotch...) si
 *   tieto dáta spracuje sám.
 *
 *   Príklad: Keď v prehliadači otvoríš https://server.sk/zadanie2/api/athletes,
 *   server nevráti HTML stránku, ale JSON pole: [{"first_name":"Peter",...}]
 *
 *   REST využíva HTTP metódy na rozlíšenie operácií:
 *     GET    = čítaj dáta     (napr. zoznam olympionikov)
 *     POST   = vytvor nový    (napr. pridaj olympionika)
 *     PUT    = uprav existujúci (napr. zmeň meno)
 *     DELETE = vymaž           (napr. vymaž olympionika)
 *
 * ČO ROBÍ TENTO SÚBOR?
 *   Toto je "vstupná brána" celého API. Každá požiadavka na /api/...
 *   príde SEM (vďaka Nginx pravidlu try_files v nginx_server.conf).
 *   Tento súbor:
 *   1. Nastaví HTTP hlavičky (JSON typ, CORS pre cross-domain prístup)
 *   2. Vytvorí Router (objekt, ktorý rozhodne kam požiadavku poslať)
 *   3. Zaregistruje všetky "routes" (mapovanie URL → funkcia)
 *   4. Spustí router — ten nájde správnu route a zavolá controller
 *
 * ÚČEL:
 *   Všetky API požiadavky smerujú na tento súbor (vďaka Nginx rewrite).
 *   Načíta router, zaregistruje routes a spustí spracovanie.
 *
 * ZODPOVEDÁ ZA BODY:
 *   (1) — Definícia REST API endpointov pre olympionikov
 *   (2) — DataTables endpoint pre tabuľku (server-side processing)
 *   (8) BONUS — Login endpoint pre JWT autentifikáciu
 *
 * KONCEPT — Front Controller Pattern:
 *   Jeden vstupný bod pre VŠETKY API požiadavky. Router rozhodne,
 *   ktorý controller a metódu zavolať na základe HTTP metódy a URL.
 *   Rovnaký princíp používajú frameworky (Laravel, Symfony, Express.js).
 *
 * KONCEPT — CORS Headers:
 *   Cross-Origin Resource Sharing — umožňuje prehliadaču posielať
 *   požiadavky na API z inej domény. Bez CORS hlavičiek by prehliadač
 *   zablokoval cross-origin AJAX požiadavky.
 *
 * KONCEPT — OPTIONS (Preflight):
 *   Prehliadač pred POST/PUT/DELETE posiela OPTIONS preflight požiadavku
 *   na overenie, či server akceptuje danú metódu a hlavičky.
 *   Musíme odpovedať 200 OK s CORS hlavičkami.
 *
 * REGISTROVANÉ ROUTES:
 *   POST   /auth/login          → AuthController::login   (získanie JWT)
 *   GET    /athletes            → AthleteController::index (zoznam + filtre)
 *   GET    /athletes/datatable  → AthleteController::datatable (DataTables SSP)
 *   GET    /athletes/{id}       → AthleteController::show  (detail)
 *   POST   /athletes            → AthleteController::create (pridanie)
 *   POST   /athletes/bulk       → AthleteController::createBulk (hromadné pridanie)
 *   PUT    /athletes/{id}       → AthleteController::update (úprava)
 *   DELETE /athletes/{id}       → AthleteController::delete (vymazanie)
 *   GET    /athletes/medal/{id} → AthleteController::showMedal (detail medaily)
 *   PUT    /athletes/medal/{id} → AthleteController::updateMedal (úprava medaily)
 */

// Načítame Router a controllery
require_once __DIR__ . '/Router.php';
require_once __DIR__ . '/Response.php';
require_once __DIR__ . '/controllers/AthleteController.php';
require_once __DIR__ . '/controllers/AuthController.php';

// ==========================================================================
// HTTP HLAVIČKY  **[2.1, 2.3]**
// ==========================================================================

// Odpoveď je vždy JSON s UTF-8 kódovaním
header('Content-Type: application/json; charset=utf-8');

// CORS hlavičky — povolíme prístup z ľubovoľnej domény (pre vývoj)
// V produkcii by sme obmedzili na konkrétnu doménu
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// OPTIONS preflight — odpovieme 200 a skončíme
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// ==========================================================================
// INICIALIZÁCIA ROUTERA  **[2.1]**
// ==========================================================================

$router = new Router();

// Dynamická detekcia base path (Docker: /api, VPS: /zadanie1/api)
$scriptName = $_SERVER['SCRIPT_NAME'] ?? '';
$basePath = str_replace('/index.php', '', $scriptName);
$router->setBasePath($basePath);

// ==========================================================================
// REGISTRÁCIA ROUTES  **[2.1]**
// ==========================================================================

// --- Autentifikácia (JWT)  **[2.8 BONUS]** ---
$router->post('/auth/login',          [AuthController::class, 'login']);
$router->get('/auth/session-token',   [AuthController::class, 'sessionToken']);

// --- Olympionici CRUD  **[2.1]** ---
// DÔLEŽITÉ: Špecifické routes (bulk, medal, datatable) musia byť PRED {id}
// routes, inak by "bulk"/"medal"/"datatable" matchli ako {id}
$router->post('/athletes/bulk',       [AthleteController::class, 'createBulk']);
$router->get('/athletes/datatable',   [AthleteController::class, 'datatable']);
$router->get('/athletes/grouped',     [AthleteController::class, 'grouped']);
$router->get('/athletes/medal/{id}',  [AthleteController::class, 'showMedal']);
$router->put('/athletes/medal/{id}',  [AthleteController::class, 'updateMedal']);
$router->delete('/athletes/medal/{id}', [AthleteController::class, 'deleteMedal']);
$router->post('/athletes/{id}/medals', [AthleteController::class, 'addMedal']);

$router->get('/athletes',             [AthleteController::class, 'index']);
$router->get('/athletes/{id}',        [AthleteController::class, 'show']);
$router->post('/athletes',            [AthleteController::class, 'create']);
$router->put('/athletes/{id}',        [AthleteController::class, 'update']);
$router->delete('/athletes/{id}',     [AthleteController::class, 'delete']);

// ==========================================================================
// SPUSTENIE ROUTERA  **[2.1]**
// ==========================================================================
$router->run();
