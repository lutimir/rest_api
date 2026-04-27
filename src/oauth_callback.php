<?php
/**
 * ==========================================================================
 * oauth_callback.php — Google OAuth2 callback (spätné volanie) [BOD 5, 6, 9]
 * ==========================================================================
 *
 * ÚČEL:
 *   Táto stránka je „redirect_uri" — adresa kam Google pošle používateľa
 *   PO tom, čo sa prihlási do svojho Google účtu a súhlasí s prístupom.
 *
 * ZODPOVEDÁ ZA BODY:
 *   (5) — Prihlásenie cez Google (OAuth2)
 *   (6) — Nastavenie session po úspešnom prihlásení
 *   (7) — Záznam do login_history s method='google'
 *   (9) — Google OAuth2 tok (alternatíva k lokálnemu 2FA)
 *
 * KONCEPT — OAuth2 Authorization Code Flow:
 *   1. login.php → presmeruje na Google (s client_id, redirect_uri, scope, state)
 *   2. Používateľ sa prihlási na Google a súhlasí
 *   3. Google presmeruje späť SEM s ?code=XXX&state=YYY
 *   4. TU vymeníme 'code' za 'access_token' (POST na Google API)
 *   5. S access_tokenom získame údaje o používateľovi (GET na Google API)
 *   6. Nájdeme/vytvoríme používateľa v našej DB → prihlásime
 *
 * KONCEPT — CSRF state parameter:
 *   Pred presmerovaním na Google sme vygenerovali náhodný 'state' reťazec
 *   a uložili do $_SESSION['oauth_state']. Google ho vráti nezmenený v URL.
 *   Porovnaním overíme, že callback naozaj prišiel v odpovedi na NÁŠ request,
 *   nie od útočníka (ochrana proti Cross-Site Request Forgery).
 */

// Načítame konfiguráciu (DB, session, Google OAuth konštanty)
require_once __DIR__ . '/config.php';

// ==========================================================================
// GUARD: Ak je používateľ UŽ prihlásený, presmerujeme na import
// ==========================================================================
if (isset($_SESSION['user_id'])) {
    header('Location: ' . APP_BASE . 'private/import.php'); // HTTP 302 redirect
    exit; // Ukončíme skript — žiadny ďalší kód sa nevykoná
}

// Premenná pre chybovú správu — ak sa niečo pokazí, zobrazíme ju
$error = '';

// ==========================================================================
// KROK 1: Overenie CSRF state parametra [BOD 9]
// ==========================================================================
// Google vracia 'state' parameter v URL query stringu (?state=XXX)
$returnedState  = $_GET['state'] ?? '';   // State z URL (od Google)
$expectedState  = $_SESSION['oauth_state'] ?? ''; // State z našej session
unset($_SESSION['oauth_state']); // Jednorazové použitie — po kontrole zmažeme

// Porovnanie: musí sa presne zhodovať
if (empty($returnedState) || $returnedState !== $expectedState) {
    $error = 'Neplatný alebo expirovaný OAuth stav. Skúste sa prihlásiť znova.';
}

// ==========================================================================
// KROK 2: Kontrola či Google nevrátil chybu
// ==========================================================================
// Google môže vrátiť ?error=access_denied ak používateľ odmietne prístup
if (empty($error) && isset($_GET['error'])) {
    $oauthErr = htmlspecialchars($_GET['error']); // Escapujeme pre bezpečný výpis
    $error = "Google vrátil chybu: {$oauthErr}";
}

// ==========================================================================
// KROK 3: Získanie authorization code z URL
// ==========================================================================
// Google vracia ?code=XXX — toto je jednorazový kód na výmenu za access token
$code = $_GET['code'] ?? '';
if (empty($error) && empty($code)) {
    $error = 'Chýba autorizačný kód od Google.';
}

// ==========================================================================
// POMOCNÁ FUNKCIA: HTTP POST request (pre výmenu code → token) [BOD 9]
// ==========================================================================
/**
 * Odošle HTTP POST request na zadanú URL s dátami.
 *
 * KONCEPT — HTTP POST:
 *   POST request posiela dáta v tele (body) požiadavku, nie v URL.
 *   Používa sa na "vytvorenie" alebo "akciu" — tu posielame code na Google
 *   a dostaneme späť access_token.
 *
 * KONCEPT — cURL vs file_get_contents:
 *   cURL je PHP rozšírenie pre HTTP requesty (pokročilejšie, rýchlejšie).
 *   file_get_contents() je jednoduchšia alternatíva s stream_context.
 *   Podporujeme obe pre kompatibilitu.
 *
 * @param  string $url  Cieľová URL (napr. Google token endpoint)
 * @param  array  $data Asociatívne pole dát na odoslanie
 * @return array|null   Dekódovaná JSON odpoveď alebo null
 */
function httpPost(string $url, array $data): ?array {
    // Preferujeme cURL ak je dostupný
    if (function_exists('curl_init')) {
        $ch = curl_init($url);              // Vytvoríme cURL handle pre URL
        curl_setopt_array($ch, [            // Nastavíme parametre naraz
            CURLOPT_RETURNTRANSFER => true,  // Vrátiť odpoveď ako string (nie vypisovať)
            CURLOPT_POST           => true,  // HTTP metóda POST
            CURLOPT_POSTFIELDS     => http_build_query($data), // Zakódujeme dáta (key=val&key=val)
            CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'], // Typ obsahu
            CURLOPT_SSL_VERIFYPEER => true,  // Overovať SSL certifikát (bezpečnosť!)
            CURLOPT_TIMEOUT        => 10,    // Max 10 sekúnd čakania
        ]);
        $response = curl_exec($ch);         // Vykonáme request a dostaneme odpoveď
        curl_close($ch);                    // Uzatvoríme handle (uvoľníme zdroje)
    } else {
        // Fallback: stream_context — štandardná PHP alternatíva
        $context  = stream_context_create(['http' => [
            'method'  => 'POST',                           // HTTP metóda
            'header'  => "Content-Type: application/x-www-form-urlencoded\r\n", // Hlavička
            'content' => http_build_query($data),          // Telo requestu
            'timeout' => 10,                               // Timeout v sekundách
        ]]);
        $response = @file_get_contents($url, false, $context); // @ potlačí warning pri chybe
    }
    // json_decode($response, true) — prevedieme JSON string na PHP asociatívne pole
    return $response ? json_decode($response, true) : null;
}

// ==========================================================================
// POMOCNÁ FUNKCIA: HTTP GET request (pre získanie userinfo) [BOD 9]
// ==========================================================================
/**
 * Odošle HTTP GET request s Bearer token autorizáciou.
 *
 * KONCEPT — Bearer Token:
 *   Access token sa posiela v HTTP hlavičke "Authorization: Bearer <token>".
 *   Google API overí tento token a vráti údaje o používateľovi.
 *   GET request len „číta" dáta — nič nevytvára ani nemení.
 *
 * @param  string $url          API endpoint URL
 * @param  string $bearerToken  Access token pre autorizáciu
 * @return array|null           Dekódované dáta alebo null
 */
function httpGet(string $url, string $bearerToken): ?array {
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,                    // Vrátiť odpoveď ako string
            CURLOPT_HTTPHEADER     => ["Authorization: Bearer {$bearerToken}"], // Token v hlavičke
            CURLOPT_SSL_VERIFYPEER => true,                    // Overovať SSL
            CURLOPT_TIMEOUT        => 10,                      // Max 10 sekúnd
        ]);
        $response = curl_exec($ch);                            // Vykonáme GET request
        curl_close($ch);                                       // Uzatvoríme handle
    } else {
        // Fallback cez stream_context
        $context  = stream_context_create(['http' => [
            'method'  => 'GET',
            'header'  => "Authorization: Bearer {$bearerToken}\r\n",
            'timeout' => 10,
        ]]);
        $response = @file_get_contents($url, false, $context);
    }
    return $response ? json_decode($response, true) : null;
}

// ==========================================================================
// KROK 4: Výmena authorization code za access token [BOD 9]
// ==========================================================================
// KONCEPT — Token Exchange:
//   Authorization code je jednorazový (platí pár minút).
//   POST request na Google token endpoint ho vymení za access_token.
//   Posielame: code, client_id, client_secret, redirect_uri, grant_type.
$accessToken = null;
if (empty($error)) {
    $tokenResponse = httpPost('https://oauth2.googleapis.com/token', [
        'code'          => $code,                // Jednorazový auth code od Google
        'client_id'     => GOOGLE_CLIENT_ID,     // Naša appka (z Google Console)
        'client_secret' => GOOGLE_CLIENT_SECRET, // Tajný kľúč (nikdy na frontend!)
        'redirect_uri'  => GOOGLE_REDIRECT_URI,  // Musí sa zhodovať s tým čo sme poslali
        'grant_type'    => 'authorization_code', // Typ OAuth2 grantu
    ]);

    // Kontrola: dostali sme access_token?
    if (empty($tokenResponse['access_token'])) {
        $error = 'Nepodarilo sa získať access token od Google.';
    } else {
        $accessToken = $tokenResponse['access_token']; // Uložíme token pre ďalší krok
    }
}

// ==========================================================================
// KROK 5: Získanie údajov o používateľovi z Google API [BOD 9]
// ==========================================================================
// KONCEPT — UserInfo endpoint:
//   S access_tokenom zavoláme Google UserInfo API, ktoré vráti:
//   sub (unikátne Google ID), email, given_name, family_name, picture...
$googleUser = null;
if (empty($error)) {
    $googleUser = httpGet('https://www.googleapis.com/oauth2/v3/userinfo', $accessToken);

    // Kontrola: musíme dostať aspoň sub (Google ID) a email
    if (empty($googleUser['sub']) || empty($googleUser['email'])) {
        $error = 'Nepodarilo sa načítať údaje používateľa od Google.';
    }
}

// ==========================================================================
// KROK 6: Nájdenie alebo vytvorenie používateľa v DB [BOD 5, 6]
// ==========================================================================
if (empty($error)) {
    // Pripojíme sa k databáze
    $conn     = connectDatabase($hostname, $database, $username, $password);
    $googleId = $googleUser['sub'];                                      // Unikátne Google ID
    $email    = $googleUser['email'];                                    // Email z Google
    $firstName = $googleUser['given_name']  ?? $googleUser['name'] ?? 'Google';  // Krstné meno
    $lastName  = $googleUser['family_name'] ?? 'Používateľ';             // Priezvisko (fallback)

    // --- A) Hľadáme podľa google_id (najspoľahlivejšie) ---
    $stmt = $conn->prepare("SELECT id, first_name, last_name FROM users WHERE google_id = :gid LIMIT 1");
    $stmt->execute([':gid' => $googleId]);
    $user = $stmt->fetch(); // Vráti riadok alebo false

    if (!$user) {
        // --- B) Nenašli sme podľa google_id → skúsime email ---
        // (používateľ sa zaregistroval lokálne a teraz sa prvýkrát hlási cez Google)
        $stmt = $conn->prepare("SELECT id, first_name, last_name FROM users WHERE email = :email LIMIT 1");
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch();

        if ($user) {
            // --- B1) Existuje podľa emailu → prepojíme Google ID ---
            // UPDATE — pridáme google_id k existujúcemu účtu
            $stmt = $conn->prepare("UPDATE users SET google_id = :gid WHERE id = :id");
            $stmt->execute([':gid' => $googleId, ':id' => $user['id']]);
        } else {
            // --- C) Úplne nový používateľ → INSERT ---
            // Vytvoríme nový účet len s Google údajmi (bez hesla)
            $stmt = $conn->prepare("
                INSERT INTO users (first_name, last_name, email, google_id, password_hash)
                VALUES (:fn, :ln, :email, :gid, :hash)
            ");
            $stmt->execute([
                ':fn'    => $firstName,   // Meno z Google profilu
                ':ln'    => $lastName,    // Priezvisko z Google profilu
                ':email' => $email,       // Email z Google profilu
                ':gid'   => $googleId,    // Google unique ID
                ':hash'  => '',           // Prázdne heslo — prihlasuje sa len cez Google
            ]);
            // lastInsertId() — vráti ID posledného INSERTnutého riadku
            $newId = (int)$conn->lastInsertId();
            // Vytvoríme rovnaký formát ako fetch() pre ďalšie použitie
            $user  = ['id' => $newId, 'first_name' => $firstName, 'last_name' => $lastName];
        }
    }

    // ==========================================================================
    // KROK 7: Záznam do login_history a nastavenie session [BOD 6, 7]
    // ==========================================================================
    // Zaznamenáme prihlásenie s method='google'
    $stmt = $conn->prepare("INSERT INTO login_history (user_id, method) VALUES (:uid, 'google')");
    $stmt->execute([':uid' => $user['id']]);

    // Nastavíme session — od teraz je používateľ plne prihlásený
    $_SESSION['user_id']     = $user['id'];                                   // DB ID
    $_SESSION['user_name']   = $user['first_name'] . ' ' . $user['last_name']; // Zobrazované meno
    $_SESSION['user_email']  = $user['email'];                                // **[2.8]** Email pre JWT
    $_SESSION['auth_method'] = 'google';                                      // Pre badge v navbare

    // Presmerujeme na import (privátna zóna)
    header('Location: ' . APP_BASE . 'private/import.php');
    exit;
}

// ==========================================================================
// HTML — Chybová stránka (zobrazí sa len ak nastala chyba)
// ==========================================================================
// Nastavenia pre layout
$pageTitle = 'Chyba prihlásenia | Olympionici SR';
?>
<!DOCTYPE html>
<html lang="sk">
<head>
    <!-- Spoločná <head> sekcia [BOD 10] -->
    <?php require_once __DIR__ . '/includes/head.php'; ?>
</head>
<body>

<!-- Minimálny navbar (nie je prihlásený) -->
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
    <div class="container">
        <a class="navbar-brand" href="<?= APP_BASE ?>index.php"> Olympionici SR</a>
    </div>
</nav>

<!-- Chybová správa -->
<div class="container mt-5">
    <div class="row justify-content-center">
        <div class="col-md-6">
            <div class="alert alert-danger">
                <h5>Chyba prihlásenia cez Google</h5>
                <!-- htmlspecialchars() — escapuje < > & " pre bezpečný HTML výpis -->
                <p><?= htmlspecialchars($error) ?></p>
                <a href="<?= APP_BASE ?>login.php" class="btn btn-dark btn-sm mt-2">← Späť na prihlásenie</a>
            </div>
        </div>
    </div>
</div>

<!-- Cookie consent [BOD 10] -->
<?php require_once __DIR__ . '/_cookie_consent.php'; ?>
</body>
</html>
