<?php
/**
 * ==========================================================================
 * private/manage.php — CRUD správa olympionikov cez REST API  **[2.5]**
 * ==========================================================================
 *
 * ÚČEL TOHTO SÚBORU:
 *   Toto je privátna stránka, do ktorej sa dostane LEN prihlásený používateľ.
 *   Slúži na kompletné spravovanie olympionikov v databáze:
 *
 *   1. PRIDANIE nového olympionika + jeho prvej medaily (jeden formulár)
 *   2. ÚPRAVA osobných údajov existujúceho olympionika (meno, dátum, krajina...)
 *   3. PRIDANIE ďalšej medaily k existujúcemu olympionikovi
 *   4. ÚPRAVA existujúcej medaily (rok, disciplína, umiestnenie...)
 *   5. VYMAZANIE jednej medaily (atlét ostane v DB)
 *   6. VYMAZANIE celého olympionika (zmažú sa aj všetky jeho medaily — CASCADE)
 *   7. HROMADNÝ IMPORT z JSON — vložíš JSON pole a naraz sa pridá viacero ľudí
 *
 * AKO TO FUNGUJE (ARCHITEKTÚRA):
 *   Táto stránka je "SPA-like" (Single Page Application). To znamená, že keď
 *   klikneš na tlačidlo alebo odošleš formulár, stránka sa NERELOADUJE.
 *   Namiesto toho JavaScript zachytí akciu, pošle HTTP požiadavku na REST API
 *   (fetch → /api/athletes/...) a výsledok zobrazí cez Toast notifikáciu.
 *
 *   Postupnosť:
 *   [Používateľ klikne] → [JS zachytí event] → [fetch() na API endpoint]
 *   → [API spracuje v PHP] → [JSON odpoveď] → [JS zobrazí toast + obnoví zoznam]
 *
 * JWT AUTENTIFIKÁCIA (BONUS bod 8):
 *   Všetky API požiadavky, ktoré MENIA dáta (POST, PUT, DELETE), vyžadujú
 *   JWT token v hlavičke "Authorization: Bearer <token>".
 *   Token sa získa automaticky cez endpoint /auth/session-token — keďže
 *   používateľ je už prihlásený (má PHP session), endpoint vydá JWT
 *   bez toho, aby musel znova zadávať heslo.
 *
 * ZODPOVEDÁ ZA BODY ZADANIA:
 *   (1) — pridávanie, bulk import, filtrovanie cez API
 *   (5) — CRUD formuláre s predvyplnenými hodnotami
 *   (6) — frontend validácia (required polia, is-invalid CSS triedy)
 *   (7) — toast notifikácie namiesto alert/confirm
 *   (8) — JWT autentifikácia pre API požiadavky (BONUS)
 */

// --------------------------------------------------------------------------
// PHP ČASŤ — načítanie konfigurácie a overenie prihlásenia
// --------------------------------------------------------------------------

// config.php — obsahuje connectDatabase(), konštanty, session_start()
require_once __DIR__ . '/../config.php';

// auth_check.php — ak nie je $_SESSION['user_id'], presmeruje na login.php
// Toto zabezpečuje, že neprihlásený človek sa nedostane na túto stránku
require_once __DIR__ . '/../includes/auth_check.php';

// Pripojenie k databáze (pre prípad, keby sme to tu potrebovali)
$conn = connectDatabase($hostname, $database, $username, $password);

// Premenné pre navigáciu (navbar.php ich používa na zvýraznenie aktívnej položky)
$activePage = 'manage';
$pageTitle  = 'Správa olympionikov';

// Email prihláseného používateľa — použije sa v JS pre JWT fallback prihlásenie
// (keby session-token nefungoval, JS sa opýta na heslo a pošle email+heslo)
$userEmail = $_SESSION['user_email'] ?? '';
?>
<!DOCTYPE html>
<html lang="sk">
<head>
    <!-- head.php obsahuje <meta>, Bootstrap CSS, fonty, favicon -->
    <?php require_once __DIR__ . '/../includes/head.php'; ?>
</head>
<body>

<!-- navbar.php — horná navigácia (logo, odkazy, prihlásenie/odhlásenie) -->
<?php require_once __DIR__ . '/../includes/navbar.php'; ?>

<!-- ================================================================ -->
<!-- TOAST KONTAJNER  **[2.7]**                                       -->
<!-- ================================================================ -->
<!--
    ČO JE TOAST?
    Toast je malé oznámenie (notifikácia), ktoré sa zobrazí v rohu obrazovky
    na pár sekúnd a potom samo zmizne. Používame ho namiesto alert(),
    pretože zadanie vyžaduje "vhodný typ upozornenia (ideálne formou toastu)".

    AKO FUNGUJE:
    1. V HTML máme prázdny toast element (skrytý)
    2. Keď JS funkcia showToast() dostane správu, naplní text a farbu
    3. Bootstrap JS API (.show()) ho zobrazí s animáciou
    4. Po 4 sekundách (delay: 4000) automaticky zmizne

    BOOTSTRAP TRIEDY:
    - toast-container     — kontajner na pozicovanie toastu
    - position-fixed      — pripnutý k viewportu (nescrolluje sa s obsahom)
    - top-0 end-0         — pravý horný roh
    - z-index: 1080       — nad všetkým ostatným (modály majú 1050)
    - text-bg-success     — zelené pozadie (úspech)
    - text-bg-danger      — červené pozadie (chyba)
-->
<div class="toast-container position-fixed top-0 end-0 p-3" style="z-index:1080;">
    <div id="apiToast" class="toast align-items-center border-0" role="alert" aria-live="assertive">
        <div class="d-flex">
            <!-- toastBody — sem JS vloží text správy -->
            <div class="toast-body" id="toastBody"></div>
            <!-- Tlačidlo X na manuálne zatvorenie -->
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
        </div>
    </div>
</div>

<!-- ================================================================ -->
<!-- POTVRDZOVACIE MODÁLNE OKNO (namiesto natívneho confirm())        -->
<!-- ================================================================ -->
<!--
    PREČO MODÁLNE OKNO A NIE confirm()?
    Natívny confirm() zobrazí škaredý systémový dialóg, ktorý nemôžeme
    štýlovať. Bootstrap Modal vyzerá krajšie a je konzistentný s dizajnom.

    AKO FUNGUJE:
    1. Keď chce používateľ niečo vymazať, JS nastaví text a callback
    2. Zobrazí modal cez bootstrap.Modal.show()
    3. Keď klikne "Potvrdiť", zavolá sa uložený callback (vymazanie)
    4. Keď klikne "Zrušiť" alebo X, nič sa nestane

    data-bs-dismiss="modal" — Bootstrap automaticky zatvorí modal
-->
<div class="modal fade" id="confirmModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title">Potvrdenie</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <!-- confirmModalBody — sem JS vloží otázku (napr. "Naozaj vymazať?") -->
            <div class="modal-body" id="confirmModalBody"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Zrušiť</button>
                <!-- confirmModalOk — kliknutie zavolá uložený callback -->
                <button type="button" class="btn btn-danger" id="confirmModalOk">Potvrdiť</button>
            </div>
        </div>
    </div>
</div>

<div class="container mt-4 mb-5">

    <h1 class="mb-4">Správa olympionikov</h1>

    <!-- ================================================================ -->
    <!-- FORMULÁR — PRIDANIE / ÚPRAVA OLYMPIONIKA  **[2.5, 2.6]**        -->
    <!-- ================================================================ -->
    <!--
        JEDEN FORMULÁR PRE VŠETKO:
        Tento formulár slúži na 4 rôzne operácie. O tom, čo sa stane
        pri odoslaní, rozhoduje hodnota skrytého poľa "editMode":

        editMode = ''         → NOVÝ olympionik + medaila (POST /athletes)
        editMode = 'athlete'  → ÚPRAVA osobných údajov (PUT /athletes/{id})
        editMode = 'addMedal' → PRIDANIE medaily existujúcemu (POST /athletes/{id}/medals)
        editMode = 'medal'    → ÚPRAVA existujúcej medaily (PUT /athletes/medal/{id})

        Podľa režimu sa niektoré polia skryjú alebo uzamknú.
    -->
    <div class="card mb-4">
        <div class="card-header bg-dark text-white">
            <!-- formTitle — JS mení nadpis podľa aktuálneho režimu -->
            <h5 class="mb-0" id="formTitle">Pridať nového olympionika</h5>
        </div>
        <div class="card-body">
            <!--
                novalidate — vypína natívnu HTML5 validáciu prehliadača,
                pretože používame vlastnú JS validáciu s Bootstrap triedami
                (is-invalid, is-valid) pre krajší vizuálny efekt
            -->
            <form id="athleteForm" novalidate>
                <!--
                    SKRYTÉ POLIA (hidden inputs):
                    Tieto polia nie sú viditeľné, ale JS ich používa na
                    uloženie stavu — v akom režime formulár práve je.
                -->
                <!-- editMode: '', 'athlete', 'addMedal', 'medal' -->
                <input type="hidden" id="editMode" value="">
                <!-- ID atléta (pre PUT /athletes/{id} alebo POST /athletes/{id}/medals) -->
                <input type="hidden" id="editAthleteId" value="">
                <!-- ID medaily (pre PUT /athletes/medal/{id}) -->
                <input type="hidden" id="editMedalRecordId" value="">

                <!-- ======== OSOBNÉ ÚDAJE SEKCIA ======== -->
                <!--
                    id="personalFieldsSection" — celú sekciu vieme skryť
                    keď pridávame medailu (osobné údaje sa nemenia)
                -->
                <div id="personalFieldsSection">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label for="af_first_name" class="form-label">Meno *</label>
                            <!--
                                required — HTML5 atribút, ktorý JS kontroluje
                                Ak je prázdne, pridá sa trieda is-invalid → červený rámik
                            -->
                            <input type="text" class="form-control" id="af_first_name" required>
                            <!-- invalid-feedback — Bootstrap zobrazí tento text pod poľom ak je is-invalid -->
                            <div class="invalid-feedback">Meno je povinné.</div>
                        </div>
                        <div class="col-md-4">
                            <label for="af_last_name" class="form-label">Priezvisko *</label>
                            <input type="text" class="form-control" id="af_last_name" required>
                            <div class="invalid-feedback">Priezvisko je povinné.</div>
                        </div>
                        <div class="col-md-4">
                            <label for="af_birth_date" class="form-label">Dátum narodenia</label>
                            <input type="date" class="form-control" id="af_birth_date">
                        </div>
                        <div class="col-md-4">
                            <label for="af_birth_place" class="form-label">Miesto narodenia</label>
                            <input type="text" class="form-control" id="af_birth_place">
                        </div>
                        <div class="col-md-4">
                            <label for="af_birth_country" class="form-label">Krajina narodenia</label>
                            <input type="text" class="form-control" id="af_birth_country">
                        </div>
                    </div>
                </div>

                <!-- ======== MEDAILOVÁ SEKCIA ======== -->
                <!--
                    medalFieldsSection — nadpis "Medailový záznam" + čiara
                    medalFields — samotné polia (rok, typ, disciplína...)
                    Tieto sekcie sa SKRYJÚ keď editujeme len osobné údaje
                -->
                <div id="medalFieldsSection"><hr><h6>Medailový záznam</h6></div>
                <div id="medalFields">
                    <div class="row g-3">
                        <div class="col-md-2">
                            <label for="af_oh_year" class="form-label">Rok OH *</label>
                            <input type="number" class="form-control" id="af_oh_year" min="1896" max="2100" required>
                            <div class="invalid-feedback">Zadajte rok OH.</div>
                        </div>
                        <div class="col-md-2">
                            <label for="af_oh_type" class="form-label">Typ OH *</label>
                            <select class="form-select" id="af_oh_type" required>
                                <option value="">-- Vyberte --</option>
                                <option value="LOH">LOH (letné)</option>
                                <option value="ZOH">ZOH (zimné)</option>
                            </select>
                            <div class="invalid-feedback">Vyberte typ OH.</div>
                        </div>
                        <div class="col-md-4">
                            <label for="af_oh_city" class="form-label">Mesto OH</label>
                            <input type="text" class="form-control" id="af_oh_city">
                        </div>
                        <div class="col-md-4">
                            <label for="af_oh_country" class="form-label">Krajina OH</label>
                            <input type="text" class="form-control" id="af_oh_country">
                        </div>
                        <div class="col-md-6">
                            <label for="af_discipline" class="form-label">Disciplína *</label>
                            <input type="text" class="form-control" id="af_discipline" required>
                            <div class="invalid-feedback">Disciplína je povinná.</div>
                        </div>
                        <div class="col-md-3">
                            <label for="af_placing" class="form-label">Umiestnenie *</label>
                            <select class="form-select" id="af_placing" required>
                                <option value="">-- Vyberte --</option>
                                <option value="1">1. miesto (zlato)</option>
                                <option value="2">2. miesto (striebro)</option>
                                <option value="3">3. miesto (bronz)</option>
                            </select>
                            <div class="invalid-feedback">Vyberte umiestnenie.</div>
                        </div>
                    </div>
                </div>

                <!-- TLAČIDLÁ -->
                <div class="mt-4 d-flex gap-2">
                    <!-- submitBtn — text sa mení podľa režimu ("Pridať" / "Uložiť zmeny") -->
                    <button type="submit" class="btn btn-dark" id="submitBtn">
                        Pridať olympionika
                    </button>
                    <!-- cancelEditBtn — viditeľné len v edit režime, resetuje formulár -->
                    <button type="button" class="btn btn-secondary d-none" id="cancelEditBtn">
                        Zrušiť úpravu
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- ================================================================ -->
    <!-- HROMADNÉ PRIDANIE Z JSON  **[2.1, 2.5]**                        -->
    <!-- ================================================================ -->
    <!--
        ČAKÁ SA JSON POLE V TOMTO FORMÁTE:
        [
          {
            "first_name": "Meno",      ← povinné
            "last_name": "Priezvisko", ← povinné
            "birth_date": "1990-01-26",
            "birth_country": "Slovensko",
            "medals": [                ← pole medailí
              {
                "oh_year": "2016",     ← povinné
                "oh_type": "LOH",      ← povinné
                "oh_city": "Rio",
                "oh_country": "Brazília",
                "discipline": "cyklistika", ← povinné
                "placing": 1           ← povinné (1=zlato, 2=striebro, 3=bronz)
              }
            ]
          }
        ]

        Backend (POST /athletes/bulk) iteruje cez pole a pre každý objekt
        volá create() — tá kontroluje duplicity (meno+priezvisko+dátum narodenia).
        Ak atlét existuje, pridajú sa len nové medaily.
    -->
    <div class="card mb-4">
        <div class="card-header bg-dark text-white">
            <h5 class="mb-0">Hromadné pridanie z JSON</h5>
        </div>
        <div class="card-body">
            <p class="text-muted">Vložte JSON pole olympionikov. Každý objekt musí obsahovať minimálne
               <code>first_name</code>, <code>last_name</code> a pole <code>medals</code>.</p>
            <textarea id="bulkJson" class="form-control mb-3" rows="8" placeholder='[
  {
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
        "discipline": "Cyklistika - Cestné preteky",
        "placing": 1
      }
    ]
  },
  {
    "first_name": "Anastasiya",
    "last_name": "Kuzminová",
    "birth_date": "1984-08-28",
    "birth_country": "Slovensko",
    "medals": [
      {
        "oh_year": "2010",
        "oh_type": "ZOH",
        "oh_city": "Vancouver",
        "oh_country": "Kanada",
        "discipline": "Biatlon - Šprint 7,5 km",
        "placing": 1
      },
      {
        "oh_year": "2014",
        "oh_type": "ZOH",
        "oh_city": "Soči",
        "oh_country": "Rusko",
        "discipline": "Biatlon - Šprint 7,5 km",
        "placing": 1
      }
    ]
  }
]'></textarea>
            <button class="btn btn-dark" id="bulkImportBtn">Importovať JSON</button>
        </div>
    </div>

    <!-- ================================================================ -->
    <!-- ZOZNAM EXISTUJÚCICH OLYMPIONIKOV (BEZ DUPLICÍT)  **[2.5]**       -->
    <!-- ================================================================ -->
    <!--
        PREČO ACCORDION A NIE TABUĽKA?
        Predtým bola tabuľka s jedným riadkom na medailu → ak mal niekto
        3 medaily, bol v tabuľke 3x (duplicity). Teraz je to accordion:
        - Každý olympionik sa zobrazí IBA RAZ
        - Kliknutím na meno sa ROZBALÍ karta s detailmi a tabuľkou medailí
        - Bootstrap Accordion automaticky zabalí ostatných

        athleteSearch — textové pole na filtrovanie podľa mena
        athleteList   — sem JS vygeneruje celý accordion HTML
    -->
    <div class="card">
        <div class="card-header bg-dark text-white">
            <h5 class="mb-0">Existujúce záznamy</h5>
        </div>
        <div class="card-body">
            <div class="mb-3">
                <input type="text" id="athleteSearch" class="form-control" placeholder="Hľadať podľa mena alebo priezviska...">
            </div>
            <div id="athleteList">
                <!-- SEM JS VYGENERUJE ACCORDION -->
            </div>
        </div>
    </div>

</div>

<!-- ================================================================ -->
<!-- JAVASCRIPT — celá logika stránky  **[2.5, 2.6, 2.7, 2.8]**      -->
<!-- ================================================================ -->

<!-- jQuery — potrebný pre niektoré Bootstrap funkcie -->
<script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
<!-- Bootstrap JS — modály, toasty, accordion, collapse -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<script>
'use strict';
// 'use strict' — zapne prísny mód JavaScriptu, ktorý zachytí bežné chyby
// (napr. použitie nedeklarovanej premennej)

// ==========================================================================
// GLOBÁLNE PREMENNÉ
// ==========================================================================

/**
 * API_BASE — základ URL pre volanie REST API endpointov.
 * PHP <?= APP_BASE ?> vloží správny prefix:
 *   - Docker lokálne:  '/'     → '/api'
 *   - VPS produkcia:   '/zadanie2/' → '/zadanie2/api'
 * Príklad použitia: fetch(API_BASE + '/athletes/grouped')
 */
const API_BASE = '<?= APP_BASE ?>api';

/**
 * jwtToken — JWT token uložený v sessionStorage prehliadača.
 *
 * ČO JE sessionStorage?
 *   Webové úložisko, ktoré prežije navigáciu medzi stránkami,
 *   ale zmizne po zatvorení záložky/okna prehliadača.
 *   Na rozdiel od localStorage, ktorý prežije aj reštart prehliadača.
 *
 * PREČO TU TOKEN UKLADÁME?
 *   Aby sme ho nemuseli získavať znova pri každej operácii.
 *   Token platí 1 hodinu (nastavené v JWTHelper.php).
 */
let jwtToken = sessionStorage.getItem('jwt_token') || '';

/**
 * allAthletes — pole VŠETKÝCH olympionikov z API (s medailami).
 * Slúži na filtrovanie v reálnom čase (vyhľadávanie).
 * Štruktúra: [ { id, first_name, last_name, birth_date, medals: [...] }, ... ]
 */
let allAthletes = [];

/**
 * pendingConfirmCallback — uložený callback pre potvrdzovacie modálne okno.
 * Keď používateľ klikne "Potvrdiť" v modáli, zavolá sa táto funkcia.
 */
let pendingConfirmCallback = null;


// ==========================================================================
// TOAST NOTIFIKÁCIE  **[2.7]**
// ==========================================================================

/**
 * showToast() — zobrazí Bootstrap Toast s danou správou a farbou.
 *
 * AKO FUNGUJE:
 * 1. Nájde HTML element toastu (#apiToast)
 * 2. Nastaví mu CSS triedu podľa typu (success=zelená, danger=červená)
 * 3. Vloží text správy
 * 4. Bootstrap JS API (.show()) ho animovane zobrazí
 * 5. Po 4 sekundách (delay: 4000) automaticky zmizne
 *
 * @param {string} message — text, ktorý sa zobrazí (napr. "Olympionik pridaný")
 * @param {string} type    — 'success' (zelená) alebo 'danger' (červená)
 */
function showToast(message, type) {
    var toastEl = document.getElementById('apiToast');
    var body    = document.getElementById('toastBody');
    // Nastavíme farbu — text-bg-success / text-bg-danger sú Bootstrap utility triedy
    toastEl.className = 'toast align-items-center border-0 text-bg-' + type;
    body.textContent = message;
    // new bootstrap.Toast() vytvorí inštanciu, .show() ju zobrazí
    var toast = new bootstrap.Toast(toastEl, { delay: 4000 });
    toast.show();
}


// ==========================================================================
// POTVRDZOVACIE MODÁLNE OKNO (náhrada za confirm())  **[2.7]**
// ==========================================================================

/**
 * showConfirm() — zobrazí Bootstrap modálne okno s otázkou a dvoma tlačidlami.
 *
 * PREČO NIE confirm()?
 *   Natívny confirm() je škaredý systémový dialóg (ako si videl na screenshote).
 *   Bootstrap modal vyzerá krajšie a je konzistentný s dizajnom stránky.
 *
 * AKO FUNGUJE:
 * 1. Nastaví text otázky do tela modálu
 * 2. Uloží callback funkciu do pendingConfirmCallback
 * 3. Zobrazí modal cez bootstrap.Modal.show()
 * 4. Keď klikneš "Potvrdiť" → zavolá callback → zatvorí modal
 * 5. Keď klikneš "Zrušiť"   → zatvorí modal, nič sa nestane
 *
 * @param {string}   message  — otázka (napr. "Naozaj vymazať?")
 * @param {Function} callback — funkcia, ktorá sa zavolá po kliknutí "Potvrdiť"
 */
function showConfirm(message, callback) {
    document.getElementById('confirmModalBody').textContent = message;
    pendingConfirmCallback = callback;
    var modal = new bootstrap.Modal(document.getElementById('confirmModal'));
    modal.show();
}

// Keď klikne "Potvrdiť" v modáli → zavoláme uložený callback
document.getElementById('confirmModalOk').addEventListener('click', function() {
    // Zatvoríme modal
    var modal = bootstrap.Modal.getInstance(document.getElementById('confirmModal'));
    if (modal) modal.hide();
    // Zavoláme uloženú funkciu (napr. vymazanie atléta)
    if (pendingConfirmCallback) {
        pendingConfirmCallback();
        pendingConfirmCallback = null;
    }
});


// ==========================================================================
// JWT AUTENTIFIKÁCIA  **[2.8 BONUS]**
// ==========================================================================

/**
 * ensureJWT() — zabezpečí, že máme platný JWT token.
 *
 * ČO JE JWT?
 *   JSON Web Token — reťazec v tvare "xxxxx.yyyyy.zzzzz", ktorý obsahuje
 *   podpísané informácie o používateľovi (ID, email, expirácia).
 *   Server ho overí bez databázy — len skontroluje podpis.
 *
 * POSTUP ZÍSKANIA TOKENU:
 * 1. Ak už máme token v pamäti (jwtToken) → vrátime ho
 * 2. Skúsime automaticky cez /auth/session-token (používa PHP session)
 *    → ak je používateľ prihlásený, server vydá token BEZ HESLA
 * 3. Ak to zlyhá → fallback: opýtame sa na heslo cez prompt()
 *    a pošleme email+heslo na /auth/login
 *
 * @returns {Promise<string|null>} — JWT token alebo null ak sa nepodarilo
 */
async function ensureJWT() {
    // Ak máme token, hneď ho vrátime (nežiadame nový)
    if (jwtToken) return jwtToken;

    // POKUS 1: Automatické vydanie tokenu cez PHP session
    // Endpoint /auth/session-token skontroluje, či máme platnú PHP session
    // (session cookie sa pošle automaticky vďaka credentials: 'same-origin')
    // a ak áno, vydá JWT token
    try {
        var res = await fetch(API_BASE + '/auth/session-token', {
            method: 'GET',
            credentials: 'same-origin'  // DÔLEŽITÉ: toto pošle session cookie
        });
        if (res.ok) {
            var data = await res.json();
            jwtToken = data.token;
            sessionStorage.setItem('jwt_token', jwtToken);
            return jwtToken;
        }
    } catch (e) {
        // Pokus zlyhal — pokračujeme na fallback
    }

    // POKUS 2: Manuálne prihlásenie cez heslo
    // Toto nastane len ak session-token nefunguje (napr. session expirovala)
    var password = prompt('Pre správu záznamov zadajte vaše heslo (JWT autentifikácia):');
    if (!password) {
        showToast('Autentifikácia zrušená', 'danger');
        return null;
    }

    try {
        var res = await fetch(API_BASE + '/auth/login', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            // addslashes() v PHP escapuje špeciálne znaky v emaili
            body: JSON.stringify({ email: '<?= addslashes($userEmail) ?>', password: password })
        });
        var data = await res.json();
        if (!res.ok) {
            showToast(data.error || 'Prihlásenie zlyhalo', 'danger');
            return null;
        }
        jwtToken = data.token;
        sessionStorage.setItem('jwt_token', jwtToken);
        return jwtToken;
    } catch (err) {
        showToast('Chyba pripojenia: ' + err.message, 'danger');
        return null;
    }
}

/**
 * apiRequest() — univerzálna funkcia na posielanie HTTP požiadaviek na API.
 *
 * ČO ROBÍ:
 * 1. Ak metóda nie je GET (teda mení dáta) → najprv získa JWT token
 * 2. Nastaví HTTP hlavičky (Content-Type: JSON, Authorization: Bearer token)
 * 3. Pošle požiadavku cez fetch()
 * 4. Parsuje JSON odpoveď
 * 5. Ak dostane 401 (Unauthorized) → vyčistí starý token
 *
 * @param {string} url    — kompletné URL (napr. API_BASE + '/athletes/grouped')
 * @param {string} method — HTTP metóda: 'GET', 'POST', 'PUT', 'DELETE'
 * @param {object} body   — dáta na odoslanie (pre POST/PUT), null pre GET/DELETE
 * @returns {Promise<{ok: boolean, data: object}>} — ok=true ak status 2xx
 */
async function apiRequest(url, method, body) {
    method = method || 'GET';

    // Pre mutačné operácie (POST, PUT, DELETE) vyžadujeme JWT
    if (method !== 'GET') {
        var token = await ensureJWT();
        if (!token) return { ok: false, data: { error: 'Neautorizované' } };
    }

    // Hlavičky požiadavky
    var opts = {
        method: method,
        headers: { 'Content-Type': 'application/json' }
    };

    // Ak máme JWT token, pridáme ho do Authorization hlavičky
    // Formát: "Bearer eyJhbGci..." (štandard RFC 6750)
    if (jwtToken) {
        opts.headers['Authorization'] = 'Bearer ' + jwtToken;
    }

    // Pre POST/PUT pridáme JSON telo
    // JSON.stringify() konvertuje JS objekt na JSON reťazec
    if (body && method !== 'GET') {
        opts.body = JSON.stringify(body);
    }

    try {
        // fetch() — moderný spôsob posielania HTTP požiadaviek z prehliadača
        // Vracia Promise → await počká na odpoveď
        var res = await fetch(url, opts);
        var data = await res.json();

        // Ak server vrátil 401 → token je neplatný alebo expirovaný
        // Vyčistíme ho, pri ďalšom pokuse sa získa nový
        if (res.status === 401) {
            jwtToken = '';
            sessionStorage.removeItem('jwt_token');
        }

        // Vrátime objekt s info o úspešnosti a dátami
        return { ok: res.ok, data: data };
    } catch (err) {
        return { ok: false, data: { error: 'Chyba siete: ' + err.message } };
    }
}


// ==========================================================================
// NAČÍTANIE A ZOBRAZENIE OLYMPIONIKOV (BEZ DUPLICÍT)  **[2.5]**
// ==========================================================================

/**
 * loadAthletes() — načíta zoznam olympionikov z API a zobrazí ich.
 *
 * VOLÁ ENDPOINT: GET /athletes/grouped
 * Tento endpoint vracia pole, kde každý olympionik má vnorené pole 'medals'.
 * Takto nemáme duplicity — každý človek sa zobrazí IBA RAZ.
 *
 * Odpoveď vyzerá takto:
 * [
 *   {
 *     "id": 1,
 *     "first_name": "Peter",
 *     "last_name": "Sagan",
 *     "birth_date": "1990-01-26",
 *     "birth_country": "Slovensko",
 *     "medals": [
 *       { "medal_record_id": 42, "discipline": "cyklistika", "placing": 1, ... },
 *       { "medal_record_id": 43, "discipline": "cyklistika", "placing": 2, ... }
 *     ]
 *   },
 *   ...
 * ]
 */
async function loadAthletes() {
    var result = await apiRequest(API_BASE + '/athletes/grouped', 'GET');
    if (!result.ok) {
        showToast('Nepodarilo sa načítať olympionikov', 'danger');
        return;
    }
    // Uložíme do globálnej premennej (pre filtrovanie/vyhľadávanie)
    allAthletes = result.data;
    // Vygenerujeme HTML accordion
    renderAthletes(allAthletes);
}

/**
 * formatDate() — konvertuje dátum z formátu "YYYY-MM-DD" na "DD.MM.YYYY".
 *
 * PREČO?
 *   Databáza ukladá dátumy v ISO formáte (2024-03-20), ale na Slovensku
 *   sa používa formát DD.MM.YYYY (20.03.2024).
 *
 * AKO FUNGUJE:
 *   "1977-03-17" → split('-') → ["1977","03","17"] → otočíme → "17.03.1977"
 *
 * @param {string} dateStr — dátum vo formáte "YYYY-MM-DD"
 * @returns {string} — dátum vo formáte "DD.MM.YYYY" alebo prázdny reťazec
 */
function formatDate(dateStr) {
    if (!dateStr) return '';
    var parts = dateStr.split('-');
    if (parts.length !== 3) return dateStr;
    // parts[0] = rok, parts[1] = mesiac, parts[2] = deň
    return parts[2] + '.' + parts[1] + '.' + parts[0];
}

/**
 * renderAthletes() — vygeneruje HTML accordion zo zoznamu olympionikov.
 *
 * ŠTRUKTÚRA ACCORDION-u:
 *   Každý olympionik = 1 accordion-item:
 *   ┌─ HLAVIČKA: "Priezvisko, Meno | badge s počtom medailí | * DD.MM.YYYY (krajina)"
 *   └─ TELO (po kliknutí sa rozbalí):
 *      ├─ Osobné údaje (miesto, krajina, † dátum úmrtia)
 *      ├─ Tlačidlá: [Upraviť os. údaje] [Pridať medailu] [Vymazať olympionika]
 *      └─ Tabuľka medailí:
 *          Rok | Typ | Mesto | Disciplína | Umiestnenie | [Upraviť] [Vymazať]
 *
 * @param {Array} athletes — pole objektov olympionikov (s medals[])
 */
function renderAthletes(athletes) {
    var container = document.getElementById('athleteList');

    // Ak nie sú žiadni olympionici → zobrazíme informačnú hlášku
    if (!athletes.length) {
        container.innerHTML = '<p class="text-muted">Žiadni olympionici v databáze.</p>';
        return;
    }

    // accordion — Bootstrap komponent, kde sa vždy rozbalí len 1 položka
    // data-bs-parent="#athleteAccordion" zabezpečí, že otvorením jedného sa zabalí predošlý
    var html = '<div class="accordion" id="athleteAccordion">';

    athletes.forEach(function(a) {
        var medalCount = a.medals ? a.medals.length : 0;
        // Unikátne ID pre collapse (Bootstrap potrebuje ID na prepojenie)
        var collapseId = 'collapse_' + a.id;
        var headingId = 'heading_' + a.id;

        // ---- ACCORDION ITEM (jeden olympionik) ----
        html += '<div class="accordion-item" data-athlete-id="' + a.id + '">';

        // ---- HLAVIČKA (vždy viditeľná, kliknutím sa rozbalí telo) ----
        html += '<h2 class="accordion-header" id="' + headingId + '">';
        html += '<button class="accordion-button collapsed" type="button" '
              + 'data-bs-toggle="collapse" data-bs-target="#' + collapseId + '">';
        // Priezvisko, Meno (tučné)
        html += '<strong>' + escHtml(a.last_name) + ', ' + escHtml(a.first_name) + '</strong>';
        // Badge s počtom medailí
        html += '&nbsp;&nbsp;<span class="badge bg-secondary">'
              + medalCount + ' ' + (medalCount === 1 ? 'medaila' : medalCount <= 4 ? 'medaily' : 'medailí')
              + '</span>';
        // Dátum narodenia vo formáte DD.MM.YYYY
        if (a.birth_date) html += '&nbsp;&nbsp;<small class="text-muted">* ' + escHtml(formatDate(a.birth_date)) + '</small>';
        // Krajina v zátvorkách
        if (a.birth_country) html += '&nbsp;&nbsp;<small class="text-muted">(' + escHtml(a.birth_country) + ')</small>';
        html += '</button></h2>';

        // ---- TELO (skryté, zobrazí sa po kliknutí) ----
        html += '<div id="' + collapseId + '" class="accordion-collapse collapse" '
              + 'data-bs-parent="#athleteAccordion">';
        html += '<div class="accordion-body">';

        // -- Osobné údaje --
        html += '<div class="mb-3">';
        html += '<strong>Osobné údaje:</strong><br>';
        if (a.birth_date) html += 'Narodenie: ' + escHtml(formatDate(a.birth_date));
        if (a.birth_place) html += ', ' + escHtml(a.birth_place);
        if (a.birth_country) html += ' (' + escHtml(a.birth_country) + ')';
        // Údaje o úmrtí (†)
        if (a.death_date) {
            html += '<br>Úmrtie: ' + escHtml(formatDate(a.death_date));
            if (a.death_place) html += ', ' + escHtml(a.death_place);
            if (a.death_country) html += ' (' + escHtml(a.death_country) + ')';
        }
        html += '</div>';

        // -- Tlačidlá akcií na úrovni osoby --
        html += '<div class="mb-3">';
        // Upraviť osobné údaje → prepne formulár do režimu 'athlete'
        html += '<button class="btn btn-sm btn-outline-primary btn-edit-athlete" '
              + 'data-id="' + a.id + '">Upraviť osobné údaje</button> ';
        // Pridať medailu → prepne formulár do režimu 'addMedal'
        html += '<button class="btn btn-sm btn-outline-success btn-add-medal" '
              + 'data-id="' + a.id + '" '
              + 'data-name="' + escAttr(a.first_name) + ' ' + escAttr(a.last_name) + '">'
              + 'Pridať medailu</button> ';
        // Vymazať olympionika → zobrazí potvrdzovací modal
        html += '<button class="btn btn-sm btn-outline-danger btn-delete-athlete" '
              + 'data-id="' + a.id + '" '
              + 'data-name="' + escAttr(a.first_name) + ' ' + escAttr(a.last_name) + '">'
              + 'Vymazať olympionika</button>';
        html += '</div>';

        // -- Tabuľka medailí --
        if (medalCount > 0) {
            html += '<table class="table table-sm table-striped">';
            html += '<thead><tr><th>Rok</th><th>Typ</th><th>Mesto</th>'
                  + '<th>Disciplína</th><th>Umiestnenie</th><th>Akcie</th></tr></thead>';
            html += '<tbody>';
            a.medals.forEach(function(m) {
                html += '<tr>';
                html += '<td>' + escHtml(String(m.oh_year)) + '</td>';
                html += '<td>' + escHtml(m.oh_type) + '</td>';
                html += '<td>' + escHtml(m.oh_city || '') + '</td>';
                html += '<td>' + escHtml(m.discipline) + '</td>';
                html += '<td>' + escHtml(m.medal_name || m.placing + '. miesto') + '</td>';
                html += '<td>';
                // Upraviť medailu → prepne formulár do režimu 'medal'
                html += '<button class="btn btn-sm btn-outline-primary btn-edit-medal" '
                      + 'data-medal-id="' + m.medal_record_id + '">Upraviť</button> ';
                // Vymazať medailu → zobrazí potvrdzovací modal
                html += '<button class="btn btn-sm btn-outline-danger btn-delete-medal" '
                      + 'data-medal-id="' + m.medal_record_id + '">Vymazať</button>';
                html += '</td></tr>';
            });
            html += '</tbody></table>';
        } else {
            html += '<p class="text-muted">Žiadne medaily.</p>';
        }

        html += '</div></div></div>'; // accordion-body, collapse, accordion-item
    });

    html += '</div>'; // accordion
    // innerHTML nahradí celý obsah kontajnera novým HTML
    container.innerHTML = html;
}

/**
 * escHtml() — escapuje HTML špeciálne znaky (ochrana pred XSS).
 *
 * ČO JE XSS?
 *   Cross-Site Scripting — útok, kde útočník vloží škodlivý kód do stránky.
 *   Ak by sme vložili neescapovaný text do HTML, útočník by mohol vložiť
 *   meno so skriptovým tagom a spustiť kód v prehliadači iného používateľa.
 *
 * AKO TO FUNGUJE:
 *   Vytvoríme DOM textový uzol (createTextNode) a prečítame jeho innerHTML.
 *   Prehliadač automaticky escapuje < > & " na bezpečné HTML entity.
 *
 * @param {string} str — text na escapovanie
 * @returns {string} — escapovaný HTML-safe text
 */
function escHtml(str) {
    var div = document.createElement('div');
    div.appendChild(document.createTextNode(str || ''));
    return div.innerHTML;
}

/**
 * escAttr() — escapuje text pre použitie v HTML atribútoch (data-name="...").
 *
 * @param {string} str — text na escapovanie
 * @returns {string} — escapovaný text bezpečný pre HTML atribúty
 */
function escAttr(str) {
    return (str || '').replace(/&/g, '&amp;').replace(/"/g, '&quot;')
                      .replace(/'/g, '&#39;').replace(/</g, '&lt;');
}


// ==========================================================================
// VYHĽADÁVANIE V REÁLNOM ČASE
// ==========================================================================

/**
 * Keď používateľ píše do "Hľadať podľa mena alebo priezviska...",
 * filtrujem pole allAthletes a prekreslím accordion.
 *
 * indexOf() — vráti -1 ak podreťazec nenájde, inak pozíciu.
 * toLowerCase() — porovnávame bez ohľadu na veľkosť písmen.
 */
document.getElementById('athleteSearch').addEventListener('input', function() {
    var q = this.value.trim().toLowerCase();
    if (!q) {
        // Prázdny vstup → zobraz všetkých
        renderAthletes(allAthletes);
        return;
    }
    // filter() — vráti nové pole len s prvkami, kde callback vrátil true
    var filtered = allAthletes.filter(function(a) {
        return (a.first_name + ' ' + a.last_name).toLowerCase().indexOf(q) !== -1
            || (a.last_name + ' ' + a.first_name).toLowerCase().indexOf(q) !== -1;
    });
    renderAthletes(filtered);
});


// ==========================================================================
// EVENT HANDLERS (delegácia na tlačidlá v accordion-e)  **[2.5]**
// ==========================================================================
/*
    KONCEPT — Event Delegation (delegácia udalostí):
    Namiesto naviazania event handlera na každé jedno tlačidlo (ktoré
    sa dynamicky generujú), naviažeme JEDEN handler na rodičovský element
    (#athleteList). Keď sa klikne na akékoľvek tlačidlo vnútri, event
    "prebublá" (event bubbling) k rodiči a my zistíme, na čo sa kliklo.

    e.target.closest('button') — nájde najbližší <button> element
    btn.classList.contains('btn-edit-athlete') — overí, aká trieda je
*/

document.getElementById('athleteList').addEventListener('click', async function(e) {
    // Nájdi tlačidlo, na ktoré sa kliklo (e.target môže byť child element)
    var btn = e.target.closest('button');
    // Ak sa nekliklo na tlačidlo (napr. na text v accordion-e), ignorujeme
    if (!btn) return;

    // ================================================================
    // UPRAVIŤ OSOBNÉ ÚDAJE — kliknutie na "Upraviť osobné údaje"
    // ================================================================
    if (btn.classList.contains('btn-edit-athlete')) {
        var athleteId = btn.dataset.id;  // data-id atribút z HTML

        // Načítame detail atléta z API (GET /athletes/{id})
        var result = await apiRequest(API_BASE + '/athletes/' + athleteId, 'GET');
        if (!result.ok) { showToast('Nepodarilo sa načítať', 'danger'); return; }
        var a = result.data;

        // Nastavíme edit režim
        document.getElementById('editMode').value = 'athlete';
        document.getElementById('editAthleteId').value = athleteId;
        document.getElementById('editMedalRecordId').value = '';

        // Predvyplníme formulár aktuálnymi hodnotami z DB
        document.getElementById('af_first_name').value = a.first_name || '';
        document.getElementById('af_last_name').value = a.last_name || '';
        document.getElementById('af_birth_date').value = a.birth_date || '';
        document.getElementById('af_birth_place').value = a.birth_place || '';
        document.getElementById('af_birth_country').value = a.birth_country || '';

        // Zobrazíme sekciu osobných údajov (mohla byť skrytá z "Pridať medailu" módu)
        document.getElementById('personalFieldsSection').style.display = '';
        // Osobné polia — editovateľné
        setPersonalFieldsEnabled(true);
        // Skryjeme medailové polia (upravujeme len osobu)
        document.getElementById('medalFieldsSection').style.display = 'none';
        document.getElementById('medalFields').style.display = 'none';
        setMedalFieldsRequired(false);

        // Zmeníme nadpis a tlačidlo
        document.getElementById('formTitle').textContent = 'Upraviť osobné údaje';
        document.getElementById('submitBtn').textContent = 'Uložiť zmeny';
        document.getElementById('cancelEditBtn').classList.remove('d-none');
        // Scrollneme na formulár (hladká animácia)
        document.getElementById('athleteForm').scrollIntoView({ behavior: 'smooth' });
    }

    // ================================================================
    // PRIDAŤ MEDAILU — kliknutie na "Pridať medailu"
    // ================================================================
    if (btn.classList.contains('btn-add-medal')) {
        var athleteId = btn.dataset.id;
        var name = btn.dataset.name;  // data-name="Meno Priezvisko"

        // Nastavíme režim na pridávanie medaily
        document.getElementById('editMode').value = 'addMedal';
        document.getElementById('editAthleteId').value = athleteId;
        document.getElementById('editMedalRecordId').value = '';

        // SKRYJEME osobné údaje — pri pridávaní medaily sa nemenia
        // (to bola tvoja pripomienka — nemáš meniť meno keď pridávaš medailu)
        document.getElementById('personalFieldsSection').style.display = 'none';

        // Zobrazíme medailové polia a vyčistíme ich
        document.getElementById('medalFieldsSection').style.display = '';
        document.getElementById('medalFields').style.display = '';
        setMedalFieldsRequired(true);
        document.getElementById('af_oh_year').value = '';
        document.getElementById('af_oh_type').value = '';
        document.getElementById('af_oh_city').value = '';
        document.getElementById('af_oh_country').value = '';
        document.getElementById('af_discipline').value = '';
        document.getElementById('af_placing').value = '';

        document.getElementById('formTitle').textContent = 'Pridať medailu pre: ' + name;
        document.getElementById('submitBtn').textContent = 'Pridať medailu';
        document.getElementById('cancelEditBtn').classList.remove('d-none');
        document.getElementById('athleteForm').scrollIntoView({ behavior: 'smooth' });
    }

    // ================================================================
    // UPRAVIŤ MEDAILU — kliknutie na "Upraviť" pri medaile
    // ================================================================
    if (btn.classList.contains('btn-edit-medal')) {
        var medalId = btn.dataset.medalId;  // data-medal-id

        // Načítame detail záznamu (GET /athletes/medal/{id})
        // Vráti aj údaje o atlétovi (meno, dátum...) aj o medaile (rok, disciplína...)
        var result = await apiRequest(API_BASE + '/athletes/medal/' + medalId, 'GET');
        if (!result.ok) { showToast('Nepodarilo sa načítať záznam', 'danger'); return; }
        var r = result.data;

        // Medal edit mód — osobné polia + medailové polia, všetko editovateľné
        document.getElementById('editMode').value = 'medal';
        document.getElementById('editAthleteId').value = r.athlete_id || '';
        document.getElementById('editMedalRecordId').value = medalId;

        // Predvyplníme osobné údaje
        document.getElementById('personalFieldsSection').style.display = '';
        setPersonalFieldsEnabled(true);
        document.getElementById('af_first_name').value = r.first_name || '';
        document.getElementById('af_last_name').value = r.last_name || '';
        document.getElementById('af_birth_date').value = r.birth_date || '';
        document.getElementById('af_birth_place').value = r.birth_place || '';
        document.getElementById('af_birth_country').value = r.birth_country || '';

        // Predvyplníme medailové údaje
        document.getElementById('medalFieldsSection').style.display = '';
        document.getElementById('medalFields').style.display = '';
        setMedalFieldsRequired(true);
        document.getElementById('af_oh_year').value = r.oh_year || '';
        document.getElementById('af_oh_type').value = r.oh_type || '';
        document.getElementById('af_oh_city').value = r.oh_city || '';
        document.getElementById('af_oh_country').value = r.oh_country || '';
        document.getElementById('af_discipline').value = r.discipline || '';
        document.getElementById('af_placing').value = r.placing || '';

        document.getElementById('formTitle').textContent = 'Upraviť medailový záznam';
        document.getElementById('submitBtn').textContent = 'Uložiť zmeny';
        document.getElementById('cancelEditBtn').classList.remove('d-none');
        document.getElementById('athleteForm').scrollIntoView({ behavior: 'smooth' });
    }

    // ================================================================
    // VYMAZAŤ MEDAILU — kliknutie na "Vymazať" pri jednej medaile
    // ================================================================
    if (btn.classList.contains('btn-delete-medal')) {
        var medalId = btn.dataset.medalId;
        // Zobrazíme pekný Bootstrap modal namiesto natívneho confirm()
        showConfirm('Naozaj chcete vymazať tento medailový záznam?', async function() {
            var result = await apiRequest(API_BASE + '/athletes/medal/' + medalId, 'DELETE');
            if (result.ok) {
                showToast('Medailový záznam vymazaný', 'success');
                loadAthletes();  // Obnovíme zoznam
            } else {
                showToast(result.data.error || 'Chyba pri mazaní', 'danger');
            }
        });
    }

    // ================================================================
    // VYMAZAŤ OLYMPIONIKA — kliknutie na "Vymazať olympionika"
    // ================================================================
    if (btn.classList.contains('btn-delete-athlete')) {
        var name = btn.dataset.name;
        var athleteId = btn.dataset.id;
        // Bootstrap modal s varovnou správou
        showConfirm(
            'Naozaj chcete vymazať olympionika "' + name + '" a všetky jeho medailové záznamy? Táto akcia je nevratná.',
            async function() {
                // DELETE /athletes/{id} — vymaže atléta, medaily sa zmažú cez CASCADE
                var result = await apiRequest(API_BASE + '/athletes/' + athleteId, 'DELETE');
                if (result.ok) {
                    showToast('Olympionik a všetky jeho záznamy vymazané', 'success');
                    loadAthletes();
                } else {
                    showToast(result.data.error || 'Chyba pri mazaní', 'danger');
                }
            }
        );
    }
});


// ==========================================================================
// FORMULÁR SUBMIT — hlavná logika pridania/úpravy  **[2.5, 2.6]**
// ==========================================================================

/**
 * Zachytíme submit formulára cez addEventListener.
 * e.preventDefault() zastaví štandardné správanie (reload stránky).
 *
 * PODĽA editMode rozhodneme, aký API endpoint zavoláme:
 *   'athlete'  → PUT /athletes/{id}            (úprava osobných údajov)
 *   'addMedal' → POST /athletes/{id}/medals    (pridanie medaily)
 *   'medal'    → PUT /athletes/medal/{id}       (úprava medaily)
 *   ''         → POST /athletes                 (nový olympionik + medaila)
 */
document.getElementById('athleteForm').addEventListener('submit', async function(e) {
    e.preventDefault();  // DÔLEŽITÉ: bez toho by sa stránka reloadla
    var form = this;

    // Prečítame skryté polia — zistíme v akom režime sme
    var editMode = document.getElementById('editMode').value;
    var athleteId = document.getElementById('editAthleteId').value;
    var medalRecordId = document.getElementById('editMedalRecordId').value;

    // ---- VALIDÁCIA (bod 2.6) ----
    // Prejdeme všetky polia s atribútom "required"
    // Ak je pole viditeľné a prázdne → pridáme is-invalid (červený rámik)
    var isValid = true;
    var requiredFields = form.querySelectorAll('[required]');
    requiredFields.forEach(function(field) {
        // offsetParent === null → pole je skryté (display:none)
        // Skryté polia nevalidujeme
        if (field.offsetParent === null) { field.classList.remove('is-invalid'); return; }
        if (!field.value.trim()) {
            field.classList.add('is-invalid');  // Červený rámik
            isValid = false;
        } else {
            field.classList.remove('is-invalid');
            field.classList.add('is-valid');    // Zelený rámik
        }
    });
    if (!isValid) {
        showToast('Vyplňte všetky povinné polia', 'danger');
        return;  // Zastavíme odosielanie
    }

    var result;

    // ================================================================
    if (editMode === 'athlete') {
    // ================================================================
        // ÚPRAVA OSOBNÝCH ÚDAJOV — PUT /athletes/{id}
        var payload = {
            first_name:    document.getElementById('af_first_name').value.trim(),
            last_name:     document.getElementById('af_last_name').value.trim(),
            birth_date:    document.getElementById('af_birth_date').value || null,
            birth_place:   document.getElementById('af_birth_place').value.trim() || null,
            birth_country: document.getElementById('af_birth_country').value.trim() || null
        };
        result = await apiRequest(API_BASE + '/athletes/' + athleteId, 'PUT', payload);
        if (result.ok) {
            showToast('Osobné údaje aktualizované', 'success');
            resetForm();
            loadAthletes();  // Obnovíme zoznam
        } else {
            showToast(result.data.error || 'Chyba pri aktualizácii', 'danger');
        }

    // ================================================================
    } else if (editMode === 'addMedal') {
    // ================================================================
        // PRIDANIE MEDAILY — POST /athletes/{id}/medals
        var medalPayload = {
            oh_year:    document.getElementById('af_oh_year').value,
            oh_type:    document.getElementById('af_oh_type').value,
            oh_city:    document.getElementById('af_oh_city').value.trim(),
            oh_country: document.getElementById('af_oh_country').value.trim(),
            discipline: document.getElementById('af_discipline').value.trim(),
            placing:    parseInt(document.getElementById('af_placing').value)
        };
        result = await apiRequest(API_BASE + '/athletes/' + athleteId + '/medals', 'POST', medalPayload);
        if (result.ok) {
            showToast('Medaila pridaná', 'success');
            resetForm();
            loadAthletes();
        } else {
            showToast(result.data.error || 'Chyba pri pridávaní medaily', 'danger');
        }

    // ================================================================
    } else if (editMode === 'medal') {
    // ================================================================
        // ÚPRAVA MEDAILOVÉHO ZÁZNAMU — PUT /athletes/medal/{id}
        // Posielame osobné údaje AJ medailové (oba sa môžu zmeniť)
        var payload = {
            first_name:    document.getElementById('af_first_name').value.trim(),
            last_name:     document.getElementById('af_last_name').value.trim(),
            birth_date:    document.getElementById('af_birth_date').value,
            birth_place:   document.getElementById('af_birth_place').value.trim(),
            birth_country: document.getElementById('af_birth_country').value.trim(),
            oh_year:       document.getElementById('af_oh_year').value,
            oh_type:       document.getElementById('af_oh_type').value,
            oh_city:       document.getElementById('af_oh_city').value.trim(),
            oh_country:    document.getElementById('af_oh_country').value.trim(),
            discipline:    document.getElementById('af_discipline').value.trim(),
            placing:       parseInt(document.getElementById('af_placing').value)
        };
        result = await apiRequest(API_BASE + '/athletes/medal/' + medalRecordId, 'PUT', payload);
        if (result.ok) {
            showToast('Záznam aktualizovaný', 'success');
            resetForm();
            loadAthletes();
        } else {
            showToast(result.data.error || 'Chyba pri aktualizácii', 'danger');
        }

    // ================================================================
    } else {
    // ================================================================
        // NOVÝ OLYMPIONIK + MEDAILA — POST /athletes
        // Backend skontroluje duplicitu (meno+priezvisko+dátum narodenia).
        // Ak osobu nájde → pridá len medailu. Ak nie → vytvorí novú osobu + medailu.
        var payload = {
            first_name:    document.getElementById('af_first_name').value.trim(),
            last_name:     document.getElementById('af_last_name').value.trim(),
            birth_date:    document.getElementById('af_birth_date').value || null,
            birth_place:   document.getElementById('af_birth_place').value.trim() || null,
            birth_country: document.getElementById('af_birth_country').value.trim() || null,
            medals: [{
                oh_year:    document.getElementById('af_oh_year').value,
                oh_type:    document.getElementById('af_oh_type').value,
                oh_city:    document.getElementById('af_oh_city').value.trim(),
                oh_country: document.getElementById('af_oh_country').value.trim(),
                discipline: document.getElementById('af_discipline').value.trim(),
                placing:    parseInt(document.getElementById('af_placing').value)
            }]
        };
        result = await apiRequest(API_BASE + '/athletes', 'POST', payload);
        if (result.ok) {
            showToast(result.data.message || 'Olympionik pridaný', 'success');
            resetForm();
            loadAthletes();
        } else {
            showToast(result.data.error || 'Chyba pri pridávaní', 'danger');
        }
    }
});


// ==========================================================================
// HROMADNÝ IMPORT Z JSON  **[2.1, 2.5]**
// ==========================================================================

/**
 * Kliknutie na "Importovať JSON" — prečíta text z textarea, parsuje JSON
 * a pošle na POST /athletes/bulk.
 *
 * Backend spracuje pole olympionikov — pre každého volá create(),
 * ktorá automaticky kontroluje duplicity a pridáva len nové záznamy.
 */
document.getElementById('bulkImportBtn').addEventListener('click', async function() {
    var jsonText = document.getElementById('bulkJson').value.trim();
    if (!jsonText) {
        showToast('Vložte JSON dáta', 'danger');
        return;
    }

    // Validácia JSON formátu — JSON.parse() hodí výnimku ak je neplatné
    var athletes;
    try {
        athletes = JSON.parse(jsonText);
    } catch (err) {
        showToast('Neplatný JSON formát: ' + err.message, 'danger');
        return;
    }

    // JSON musí byť POLE (nie objekt)
    if (!Array.isArray(athletes)) {
        showToast('JSON musí byť pole objektov', 'danger');
        return;
    }

    // Pošleme na API
    var result = await apiRequest(API_BASE + '/athletes/bulk', 'POST', athletes);
    if (result.ok) {
        showToast(result.data.message || 'Import dokončený', 'success');
        document.getElementById('bulkJson').value = '';  // Vyčistíme textarea
        loadAthletes();  // Obnovíme zoznam
    } else {
        showToast(result.data.error || 'Chyba pri importe', 'danger');
    }
});


// ==========================================================================
// POMOCNÉ FUNKCIE
// ==========================================================================

/**
 * setMedalFieldsRequired() — nastaví/odoberie required na medailových poliach.
 *
 * PREČO?
 *   Keď editujeme len osobné údaje (editMode='athlete'), medailové polia sú
 *   skryté. Ale ak by mali required=true, validácia by ich označila ako chýbajúce.
 *   Preto pri skrytí nastavíme required=false.
 *
 * @param {boolean} required — true = povinné, false = nepovinné
 */
function setMedalFieldsRequired(required) {
    ['af_oh_year', 'af_oh_type', 'af_discipline', 'af_placing'].forEach(function(id) {
        document.getElementById(id).required = required;
    });
}

/**
 * setPersonalFieldsEnabled() — povolí/zakáže editáciu osobných polí.
 *
 * PREČO?
 *   Keď pridávame medailu existujúcemu atlétovi (addMedal mód),
 *   osobné údaje sa NESMÚ meniť — ide len o novú medailu.
 *
 * @param {boolean} enabled — true = editovateľné, false = zakázané (disabled)
 */
function setPersonalFieldsEnabled(enabled) {
    ['af_first_name', 'af_last_name', 'af_birth_date', 'af_birth_place', 'af_birth_country'].forEach(function(id) {
        var el = document.getElementById(id);
        el.readOnly = !enabled;
        // Vizuálne odlíšenie — šedšie pozadie keď je read-only
        el.style.backgroundColor = enabled ? '' : '#e9ecef';
    });
}

/**
 * resetForm() — vráti formulár do pôvodného stavu (pridávanie nového olympionika).
 *
 * Vyčistí:
 * - Všetky polia (form.reset())
 * - Skryté edit polia (editMode, editAthleteId, editMedalRecordId)
 * - Nadpis a text tlačidla
 * - Viditeľnosť sekcií
 * - readOnly stavy
 * - Validačné triedy (is-valid, is-invalid)
 */
function resetForm() {
    document.getElementById('athleteForm').reset();              // Vyčistí všetky polia
    document.getElementById('editMode').value = '';              // Režim: nový
    document.getElementById('editAthleteId').value = '';
    document.getElementById('editMedalRecordId').value = '';
    document.getElementById('formTitle').textContent = 'Pridať nového olympionika';
    document.getElementById('submitBtn').textContent = 'Pridať olympionika';
    document.getElementById('cancelEditBtn').classList.add('d-none');  // Skryje "Zrušiť"
    // Zobrazíme obe sekcie (osobné aj medailové)
    document.getElementById('personalFieldsSection').style.display = '';
    document.getElementById('medalFieldsSection').style.display = '';
    document.getElementById('medalFields').style.display = '';
    // Povolíme editáciu osobných polí
    setPersonalFieldsEnabled(true);
    // Medailové polia sú povinné (pre nového olympionika)
    setMedalFieldsRequired(true);
    // Odstránime validačné triedy (zelené/červené rámiky)
    document.querySelectorAll('#athleteForm .is-valid, #athleteForm .is-invalid').forEach(function(el) {
        el.classList.remove('is-valid', 'is-invalid');
    });
}

/**
 * Tlačidlo "Zrušiť úpravu" — vráti formulár do defaultného stavu.
 */
document.getElementById('cancelEditBtn').addEventListener('click', resetForm);

/**
 * INICIALIZÁCIA — načítame dáta hneď po načítaní stránky.
 * loadAthletes() zavolá GET /athletes/grouped a vykreslí accordion.
 */
loadAthletes();
</script>

<?php require_once __DIR__ . '/../_cookie_consent.php'; ?>
</body>
</html>
