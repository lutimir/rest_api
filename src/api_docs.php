<?php
/**
 * ==========================================================================
 * api_docs.php — Dokumentácia REST API pre olympionikov  **[2.4]**
 * ==========================================================================
 *
 * ÚČEL:
 *   Verejne prístupná stránka s kompletnou dokumentáciou REST API.
 *   Zobrazuje všetky dostupné endpointy, HTTP metódy, parametre,
 *   príklady požiadaviek a odpovedí vo formáte JSON.
 *
 * ZODPOVEDÁ ZA BODY:
 *   (4) — „Na vhodné miesto umiestnite dokumentáciu webovej služby"
 *   (8) BONUS — Dokumentácia JWT autentifikácie
 *
 * KONCEPT — API Dokumentácia:
 *   Každý REST API by mal mať dokumentáciu, aby vývojári vedeli:
 *   - Aké endpointy sú dostupné
 *   - Aké HTTP metódy používať
 *   - Aké parametre posielať
 *   - Aký formát odpovede očakávať
 *   - Aké chybové kódy môžu nastať
 */

require_once __DIR__ . '/config.php';

$activePage = 'api_docs';
$pageTitle  = 'API Dokumentácia';
?>
<!DOCTYPE html>
<html lang="sk">
<head>
    <?php require_once __DIR__ . '/includes/head.php'; ?>
    <style>
        /* **[2.4]** Štýly pre API dokumentáciu */
        .api-method {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 4px;
            font-weight: 700;
            font-size: .85rem;
            color: #fff;
            min-width: 70px;
            text-align: center;
        }
        .api-method.get    { background: #198754; }
        .api-method.post   { background: #0d6efd; }
        .api-method.put    { background: #ffc107; color: #333; }
        .api-method.delete { background: #dc3545; }
        .api-endpoint {
            font-family: 'Courier New', monospace;
            font-weight: 600;
            font-size: .95rem;
        }
        .api-card { margin-bottom: 16px; }
        .api-card .card-header { cursor: pointer; }
        .api-card .card-header:hover { opacity: .9; }
        pre.json-example {
            background: #1e1e1e;
            color: #d4d4d4;
            padding: 14px;
            border-radius: 6px;
            font-size: .85rem;
            overflow-x: auto;
            margin-bottom: 10px;
        }
        .param-table th { font-size: .85rem; }
        .param-table td { font-size: .85rem; vertical-align: top; }
        .status-code {
            display: inline-block;
            padding: 2px 8px;
            border-radius: 3px;
            font-weight: 600;
            font-size: .8rem;
            margin-right: 4px;
        }
        .status-2xx { background: #d1e7dd; color: #0a3622; }
        .status-4xx { background: #f8d7da; color: #58151c; }
        .status-5xx { background: #fff3cd; color: #664d03; }
    </style>
</head>
<body>

<?php require_once __DIR__ . '/includes/navbar.php'; ?>

<div class="container mt-4 mb-5">

    <h1 class="mb-3">REST API Dokumentácia</h1>
    <p class="text-muted mb-4">
        Kompletná dokumentácia REST API endpointov pre prácu s olympionikmi SR.
        Base URL: <code><?= APP_BASE ?>api/</code>
    </p>

    <!-- ================================================================ -->
    <!-- AUTENTIFIKÁCIA  **[2.4, 2.8]** -->
    <!-- ================================================================ -->
    <div class="card mb-4">
        <div class="card-header bg-dark text-white">
            <h5 class="mb-0">🔐 Autentifikácia (JWT — BONUS)</h5>
        </div>
        <div class="card-body">
            <p>Mutačné endpointy (POST, PUT, DELETE) vyžadujú <strong>JWT token</strong> v hlavičke:</p>
            <pre class="json-example">Authorization: Bearer &lt;váš_jwt_token&gt;</pre>

            <p><strong>Získanie tokenu:</strong></p>
            <pre class="json-example">POST <?= APP_BASE ?>api/auth/login
Content-Type: application/json

{
    "email": "user@example.com",
    "password": "heslo123"
}</pre>

            <p><strong>Odpoveď (200):</strong></p>
            <pre class="json-example">{
    "token": "eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9...",
    "expires_in": 3600,
    "user": {
        "id": 1,
        "first_name": "Ján",
        "last_name": "Novák",
        "email": "user@example.com"
    }
}</pre>
            <p class="text-muted mb-0">Token je platný 1 hodinu. Po expirácii je nutné sa znova prihlásiť.</p>
        </div>
    </div>

    <!-- ================================================================ -->
    <!-- HTTP STAVOVÉ KÓDY  **[2.3, 2.4]** -->
    <!-- ================================================================ -->
    <div class="card mb-4">
        <div class="card-header bg-dark text-white">
            <h5 class="mb-0">📋 HTTP Stavové kódy</h5>
        </div>
        <div class="card-body">
            <table class="table table-sm param-table">
                <thead><tr><th>Kód</th><th>Názov</th><th>Popis</th></tr></thead>
                <tbody>
                    <tr><td><span class="status-code status-2xx">200</span></td><td>OK</td><td>Úspešné čítanie alebo aktualizácia údajov</td></tr>
                    <tr><td><span class="status-code status-2xx">201</span></td><td>Created</td><td>Nový záznam bol úspešne vytvorený</td></tr>
                    <tr><td><span class="status-code status-4xx">400</span></td><td>Bad Request</td><td>Chybný vstup — chýba povinné pole alebo neplatný formát</td></tr>
                    <tr><td><span class="status-code status-4xx">401</span></td><td>Unauthorized</td><td>Chýba alebo neplatný JWT token</td></tr>
                    <tr><td><span class="status-code status-4xx">404</span></td><td>Not Found</td><td>Záznam s daným ID neexistuje</td></tr>
                    <tr><td><span class="status-code status-4xx">409</span></td><td>Conflict</td><td>Duplicitný záznam (UNIQUE constraint)</td></tr>
                    <tr><td><span class="status-code status-5xx">500</span></td><td>Internal Error</td><td>Neočakávaná chyba na serveri</td></tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- ================================================================ -->
    <!-- ENDPOINTY  **[2.4]** -->
    <!-- ================================================================ -->
    <h3 class="mb-3">Endpointy</h3>

    <!-- GET /athletes -->
    <div class="card api-card">
        <div class="card-header bg-light d-flex align-items-center gap-2" data-bs-toggle="collapse" data-bs-target="#ep-list">
            <span class="api-method get">GET</span>
            <span class="api-endpoint">/athletes</span>
            <span class="text-muted ms-2">— Zoznam olympionikov s filtrami</span>
        </div>
        <div id="ep-list" class="collapse show">
            <div class="card-body">
                <p><strong>Query parametre (voliteľné):</strong></p>
                <table class="table table-sm param-table">
                    <thead><tr><th>Parameter</th><th>Typ</th><th>Popis</th></tr></thead>
                    <tbody>
                        <tr><td><code>type</code></td><td>string</td><td>Typ OH: <code>LOH</code> alebo <code>ZOH</code></td></tr>
                        <tr><td><code>year</code></td><td>int</td><td>Rok olympiády (napr. 2024)</td></tr>
                        <tr><td><code>placing</code></td><td>int</td><td>Umiestnenie (1 = zlato, 2 = striebro, 3 = bronz)</td></tr>
                        <tr><td><code>discipline</code></td><td>string</td><td>Názov disciplíny alebo jeho časť (LIKE)</td></tr>
                    </tbody>
                </table>
                <p><strong>Príklad:</strong></p>
                <pre class="json-example">GET <?= APP_BASE ?>api/athletes?type=LOH&year=2024</pre>
                <p><strong>Odpoveď (200):</strong></p>
                <pre class="json-example">[
    {
        "athlete_id": 1,
        "first_name": "Peter",
        "last_name": "Sagan",
        "birth_date": "1990-01-26",
        "birth_country": "Slovensko",
        "oh_year": "2016",
        "oh_type": "LOH",
        "discipline": "cyklistika",
        "placing": 1,
        "medal_name": "Zlatá medaila",
        "medal_record_id": 42
    }
]</pre>
            </div>
        </div>
    </div>

    <!-- GET /athletes/{id} -->
    <div class="card api-card">
        <div class="card-header bg-light d-flex align-items-center gap-2" data-bs-toggle="collapse" data-bs-target="#ep-show">
            <span class="api-method get">GET</span>
            <span class="api-endpoint">/athletes/{id}</span>
            <span class="text-muted ms-2">— Detail olympionika</span>
        </div>
        <div id="ep-show" class="collapse">
            <div class="card-body">
                <p><strong>URL parametre:</strong></p>
                <table class="table table-sm param-table">
                    <thead><tr><th>Parameter</th><th>Typ</th><th>Popis</th></tr></thead>
                    <tbody>
                        <tr><td><code>id</code></td><td>int</td><td>ID atléta z tabuľky athletes</td></tr>
                    </tbody>
                </table>
                <p><strong>Odpoveď (200):</strong></p>
                <pre class="json-example">{
    "id": 1,
    "first_name": "Peter",
    "last_name": "Sagan",
    "birth_date": "1990-01-26",
    "birth_country": "Slovensko",
    "medals": [
        {
            "medal_record_id": 42,
            "discipline": "cyklistika",
            "placing": 1,
            "oh_year": "2016",
            "oh_type": "LOH"
        }
    ]
}</pre>
                <p><strong>Chyba (404):</strong></p>
                <pre class="json-example">{ "error": "Olympionik nenájdený" }</pre>
            </div>
        </div>
    </div>

    <!-- POST /athletes -->
    <div class="card api-card">
        <div class="card-header bg-light d-flex align-items-center gap-2" data-bs-toggle="collapse" data-bs-target="#ep-create">
            <span class="api-method post">POST</span>
            <span class="api-endpoint">/athletes</span>
            <span class="text-muted ms-2">— Pridať olympionika 🔒</span>
        </div>
        <div id="ep-create" class="collapse">
            <div class="card-body">
                <p class="text-danger"><strong>Vyžaduje JWT autentifikáciu</strong></p>
                <p><strong>Telo požiadavky (JSON):</strong></p>
                <pre class="json-example">{
    "first_name": "Peter",
    "last_name": "Sagan",
    "birth_date": "1990-01-26",
    "birth_place": "Žilina",
    "birth_country": "Slovensko",
    "medals": [
        {
            "oh_year": "2016",
            "oh_type": "LOH",
            "oh_city": "Rio de Janeiro",
            "oh_country": "Brazília",
            "discipline": "cyklistika",
            "placing": 1
        }
    ]
}</pre>
                <p><strong>Odpoveď (201):</strong></p>
                <pre class="json-example">{
    "message": "Olympionik pridaný",
    "athlete_id": 1,
    "medals_added": 1
}</pre>
            </div>
        </div>
    </div>

    <!-- POST /athletes/bulk -->
    <div class="card api-card">
        <div class="card-header bg-light d-flex align-items-center gap-2" data-bs-toggle="collapse" data-bs-target="#ep-bulk">
            <span class="api-method post">POST</span>
            <span class="api-endpoint">/athletes/bulk</span>
            <span class="text-muted ms-2">— Hromadné pridanie z JSON 🔒</span>
        </div>
        <div id="ep-bulk" class="collapse">
            <div class="card-body">
                <p class="text-danger"><strong>Vyžaduje JWT autentifikáciu</strong></p>
                <p><strong>Telo požiadavky:</strong> JSON pole objektov (rovnaká štruktúra ako single create).</p>
                <pre class="json-example">[
    { "first_name": "Peter", "last_name": "Sagan", "medals": [...] },
    { "first_name": "Anastasiya", "last_name": "Kuzminová", "medals": [...] }
]</pre>
                <p><strong>Odpoveď (201):</strong></p>
                <pre class="json-example">{
    "message": "Spracovaných: 2, pridaných: 2, chýb: 0",
    "results": [
        { "index": 0, "status": "ok", "athlete_id": 1, "medals_added": 1 },
        { "index": 1, "status": "ok", "athlete_id": 2, "medals_added": 3 }
    ]
}</pre>
            </div>
        </div>
    </div>

    <!-- PUT /athletes/{id} -->
    <div class="card api-card">
        <div class="card-header bg-light d-flex align-items-center gap-2" data-bs-toggle="collapse" data-bs-target="#ep-update">
            <span class="api-method put">PUT</span>
            <span class="api-endpoint">/athletes/{id}</span>
            <span class="text-muted ms-2">— Upraviť údaje olympionika 🔒</span>
        </div>
        <div id="ep-update" class="collapse">
            <div class="card-body">
                <p class="text-danger"><strong>Vyžaduje JWT autentifikáciu</strong></p>
                <p><strong>Telo požiadavky (JSON):</strong> len polia, ktoré chcete zmeniť.</p>
                <pre class="json-example">{
    "first_name": "Nové meno",
    "birth_place": "Bratislava"
}</pre>
                <p><strong>Odpoveď (200):</strong></p>
                <pre class="json-example">{ "message": "Údaje boli aktualizované" }</pre>
            </div>
        </div>
    </div>

    <!-- DELETE /athletes/{id} -->
    <div class="card api-card">
        <div class="card-header bg-light d-flex align-items-center gap-2" data-bs-toggle="collapse" data-bs-target="#ep-delete">
            <span class="api-method delete">DELETE</span>
            <span class="api-endpoint">/athletes/{id}</span>
            <span class="text-muted ms-2">— Vymazať olympionika + medaily 🔒</span>
        </div>
        <div id="ep-delete" class="collapse">
            <div class="card-body">
                <p class="text-danger"><strong>Vyžaduje JWT autentifikáciu</strong></p>
                <p>Vymaže atléta a všetky jeho medailové záznamy (ON DELETE CASCADE).</p>
                <p><strong>Odpoveď (200):</strong></p>
                <pre class="json-example">{ "message": "Olympionik a všetky jeho záznamy boli vymazané" }</pre>
                <p><strong>Chyba (404):</strong></p>
                <pre class="json-example">{ "error": "Olympionik nenájdený" }</pre>
            </div>
        </div>
    </div>

    <!-- GET /athletes/medal/{id} -->
    <div class="card api-card">
        <div class="card-header bg-light d-flex align-items-center gap-2" data-bs-toggle="collapse" data-bs-target="#ep-medal-show">
            <span class="api-method get">GET</span>
            <span class="api-endpoint">/athletes/medal/{id}</span>
            <span class="text-muted ms-2">— Detail medailového záznamu</span>
        </div>
        <div id="ep-medal-show" class="collapse">
            <div class="card-body">
                <p>Vracia údaje jedného záznamu z tabuľky athlete_medals vrátane údajov o atlétovi.</p>
                <p><strong>Odpoveď (200):</strong></p>
                <pre class="json-example">{
    "id": 42,
    "athlete_id": 1,
    "first_name": "Peter",
    "last_name": "Sagan",
    "oh_year": "2016",
    "oh_type": "LOH",
    "discipline": "cyklistika",
    "placing": 1
}</pre>
            </div>
        </div>
    </div>

    <!-- PUT /athletes/medal/{id} -->
    <div class="card api-card">
        <div class="card-header bg-light d-flex align-items-center gap-2" data-bs-toggle="collapse" data-bs-target="#ep-medal-update">
            <span class="api-method put">PUT</span>
            <span class="api-endpoint">/athletes/medal/{id}</span>
            <span class="text-muted ms-2">— Upraviť medailový záznam 🔒</span>
        </div>
        <div id="ep-medal-update" class="collapse">
            <div class="card-body">
                <p class="text-danger"><strong>Vyžaduje JWT autentifikáciu</strong></p>
                <pre class="json-example">{
    "first_name": "Peter",
    "last_name": "Sagan",
    "oh_year": "2020",
    "oh_type": "LOH",
    "oh_city": "Tokio",
    "oh_country": "Japonsko",
    "discipline": "cyklistika",
    "placing": 2
}</pre>
                <p><strong>Odpoveď (200):</strong></p>
                <pre class="json-example">{ "message": "Záznam bol aktualizovaný" }</pre>
            </div>
        </div>
    </div>

    <!-- GET /athletes/datatable -->

    <!-- GET /athletes/grouped -->
    <div class="card api-card">
        <div class="card-header bg-light d-flex align-items-center gap-2" data-bs-toggle="collapse" data-bs-target="#ep-grouped">
            <span class="api-method get">GET</span>
            <span class="api-endpoint">/athletes/grouped</span>
            <span class="text-muted ms-2">— Zoznam olympionikov zoskupených s medailami</span>
        </div>
        <div id="ep-grouped" class="collapse">
            <div class="card-body">
                <p>Vracia zoznam unikátnych olympionikov, každý s vnoreným poľom <code>medals</code>.</p>
                <p><strong>Odpoveď (200):</strong></p>
                <pre class="json-example">[
    {
        "id": 1,
        "first_name": "Peter",
        "last_name": "Sagan",
        "birth_date": "1990-01-26",
        "birth_country": "Slovensko",
        "medals": [
            { "medal_record_id": 42, "discipline": "cyklistika", "placing": 1, "oh_year": "2016", "oh_type": "LOH" }
        ]
    }
]</pre>
            </div>
        </div>
    </div>

    <!-- POST /athletes/{id}/medals -->
    <div class="card api-card">
        <div class="card-header bg-light d-flex align-items-center gap-2" data-bs-toggle="collapse" data-bs-target="#ep-add-medal">
            <span class="api-method post">POST</span>
            <span class="api-endpoint">/athletes/{id}/medals</span>
            <span class="text-muted ms-2">— Pridať medailu existujúcemu olympionikovi 🔒</span>
        </div>
        <div id="ep-add-medal" class="collapse">
            <div class="card-body">
                <p class="text-danger"><strong>Vyžaduje JWT autentifikáciu</strong></p>
                <p><strong>Telo požiadavky:</strong></p>
                <pre class="json-example">{
    "oh_year": "2024",
    "oh_type": "LOH",
    "oh_city": "Paríž",
    "oh_country": "Francúzsko",
    "discipline": "cyklistika",
    "placing": 1
}</pre>
                <p><strong>Odpoveď (201):</strong></p>
                <pre class="json-example">{ "message": "Medaila pridaná" }</pre>
                <p><strong>Chyba (409):</strong></p>
                <pre class="json-example">{ "error": "Atlét nenájdený alebo duplicitná medaila" }</pre>
            </div>
        </div>
    </div>

    <!-- DELETE /athletes/medal/{id} -->
    <div class="card api-card">
        <div class="card-header bg-light d-flex align-items-center gap-2" data-bs-toggle="collapse" data-bs-target="#ep-medal-delete">
            <span class="api-method delete">DELETE</span>
            <span class="api-endpoint">/athletes/medal/{id}</span>
            <span class="text-muted ms-2">— Vymazať jeden medailový záznam 🔒</span>
        </div>
        <div id="ep-medal-delete" class="collapse">
            <div class="card-body">
                <p class="text-danger"><strong>Vyžaduje JWT autentifikáciu</strong></p>
                <p>Vymaže jeden záznam z tabuľky athlete_medals. Atlét zostane v databáze.</p>
                <p><strong>Odpoveď (200):</strong></p>
                <pre class="json-example">{ "message": "Medailový záznam vymazaný" }</pre>
            </div>
        </div>
    </div>

    <!-- GET /athletes/datatable -->
    <div class="card api-card">
        <div class="card-header bg-light d-flex align-items-center gap-2" data-bs-toggle="collapse" data-bs-target="#ep-dt">
            <span class="api-method get">GET</span>
            <span class="api-endpoint">/athletes/datatable</span>
            <span class="text-muted ms-2">— DataTables server-side processing</span>
        </div>
        <div id="ep-dt" class="collapse">
            <div class="card-body">
                <p>Špeciálny endpoint pre DataTables jQuery plugin. Vracia dáta vo formáte
                   <code>{ draw, recordsTotal, recordsFiltered, data }</code>.</p>
                <p><strong>Query parametre:</strong> Štandardné DataTables parametre
                   (<code>draw, start, length, search[value], order[0][column], order[0][dir]</code>)
                   + vlastné filtre (<code>filterYear, filterDiscipline</code>).</p>
            </div>
        </div>
    </div>

    <!-- POST /auth/login -->
    <div class="card api-card">
        <div class="card-header bg-light d-flex align-items-center gap-2" data-bs-toggle="collapse" data-bs-target="#ep-login">
            <span class="api-method post">POST</span>
            <span class="api-endpoint">/auth/login</span>
            <span class="text-muted ms-2">— Prihlásenie (získanie JWT)</span>
        </div>
        <div id="ep-login" class="collapse">
            <div class="card-body">
                <p><strong>Telo požiadavky:</strong></p>
                <pre class="json-example">{
    "email": "user@example.com",
    "password": "heslo123"
}</pre>
                <p><strong>Odpoveď (200):</strong></p>
                <pre class="json-example">{
    "token": "eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9...",
    "expires_in": 3600,
    "user": { "id": 1, "first_name": "Ján", "last_name": "Novák", "email": "user@example.com" }
}</pre>
                <p><strong>Chyba (401):</strong></p>
                <pre class="json-example">{ "error": "Nesprávne prihlasovacie údaje" }</pre>
            </div>
        </div>
    </div>

</div>

<!-- Bootstrap JS pre collapse karty -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<?php require_once __DIR__ . '/_cookie_consent.php'; ?>
</body>
</html>
