<?php
/**
 * ==========================================================================
 * login.php — Prihlasovacia stránka [BOD 5, 6]
 * ==========================================================================
 *
 * ÚČEL:
 *   Formulár na prihlásenie lokálnym účtom (email + heslo) alebo
 *   cez Google OAuth2 tlačidlo. Po úspešnom prihlásení lokálnym účtom
 *   sa presmeruje na 2FA (setup alebo verify).
 *
 * ZODPOVEDÁ ZA BODY:
 *   (5) — „Prihlásenie lokálne vytvorené konto + prihlásenie cez Google"
 *   (6) — Session management pre prihlásenie
 *   (9) — Presmerovanie na 2FA po verifikácii hesla
 *
 * KONCEPT — POST request:
 *   Formulár používa method="POST" — údaje sa posielajú v tele HTTP
 *   požiadavky (nie v URL). POST je bezpečnejší pre citlivé dáta
 *   (heslá) — nezobrazia sa v URL ani v browser histórií.
 *
 * KONCEPT — password_verify():
 *   PHP funkcia na overenie hesla proti bcrypt hashu.
 *   Nikdy neporovnávame heslá priamo — vždy cez hash!
 *   password_verify('heslo123', '$2y$10$...hash...') → true/false
 *
 * KONCEPT — OAuth2 Authorization Code Flow:
 *   1. Používateľ klikne na "Prihlásiť sa cez Google"
 *   2. Presmeruje sa na Google login stránku (URL vygenerovaná tu)
 *   3. Po prihlásení Google presmeruje späť na oauth_callback.php
 *   4. Server vymení kód za access token a získa údaje používateľa
 */

// Načítame konfiguráciu (session, DB, TOTP, OAuth konštanty)
require_once __DIR__ . '/config.php';

// ==========================================================================
// GUARD: Presmerovanie už prihláseného používateľa
// ==========================================================================
// Ak má používateľ aktívnu session (user_id), nemá tu čo hľadať
if (isset($_SESSION['user_id'])) {
    header('Location: ' . APP_BASE . 'private/import.php'); // Presmerujeme na import stránku
    exit;                                     // Ukončíme skript
}

// Premenná pre chybovú správu (zobrazí sa v HTML)
$error = '';

// ==========================================================================
// SPRACOVANIE POST POŽIADAVKY (odoslanie formulára) [BOD 5]
// ==========================================================================
// $_SERVER['REQUEST_METHOD'] — HTTP metóda aktuálnej požiadavky ('GET' alebo 'POST')
// Pri prvom načítaní stránky je to 'GET', pri odoslaní formulára 'POST'

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Načítame údaje z formulára — trim() odstráni whitespace z okrajov
    // ?? '' — null coalescing: ak kľúč neexistuje v $_POST, použije prázdny string
    $inputEmail    = trim($_POST['email'] ?? '');
    $inputPassword = trim($_POST['password'] ?? '');

    // Backend validácia — overíme že oba polia sú vyplnené
    if (empty($inputEmail) || empty($inputPassword)) {
        $error = 'Vyplňte email aj heslo.';
    } else {

        // Pripojíme sa k databáze
        $conn = connectDatabase($hostname, $database, $username, $password);

        // Prepared statement — hľadáme používateľa podľa emailu
        // :email je named parameter (ochrana pred SQL Injection)
        $stmt = $conn->prepare("SELECT id, first_name, last_name, email, password_hash, totp_secret FROM users WHERE email = :email LIMIT 1");
        $stmt->execute([':email' => $inputEmail]);
        $user = $stmt->fetch(); // Vráti pole alebo false ak neexistuje

        // password_verify() — bezpečné porovnanie hesla s bcrypt hashom
        // Vracia true ak sa heslo zhoduje s hashom v DB
        if ($user && password_verify($inputPassword, $user['password_hash'])) {

            // Heslo je správne → skontrolujeme 2FA [BOD 9]
            if (empty($user['totp_secret'])) {
                // Používateľ ešte NEMÁ nastavený 2FA → presmerujeme na setup
                // Uložíme ID do dočasnej session premennej (ešte nie je plne prihlásený!)
                $_SESSION['pending_2fa_setup_id'] = $user['id'];
                header('Location: ' . APP_BASE . '2fa_setup.php');
            } else {
                // Používateľ MÁ 2FA → presmerujeme na overenie kódu
                $_SESSION['pending_2fa_user_id'] = $user['id'];
                header('Location: ' . APP_BASE . '2fa_verify.php');
            }
            exit; // Po header(Location) vždy exit!

        } else {
            // Chybný email alebo heslo — zámerne nejasná správa (bezpečnosť)
            // Nehovoríme "email neexistuje" vs "zlé heslo" → ochrana proti enumeration
            $error = 'Nesprávny email alebo heslo.';
        }
    }
}

// ==========================================================================
// GOOGLE OAUTH2 URL GENEROVANIE [BOD 5]
// ==========================================================================
/**
 * KONCEPT — CSRF ochrana (state parameter):
 *   bin2hex(random_bytes(16)) generuje 32-znakový náhodný hex reťazec.
 *   Uložíme ho do session a pošleme Google-u. Keď Google presmeruje späť,
 *   overíme že state je rovnaký → zaisťuje, že request prišiel od nás.
 */
$oauthState = bin2hex(random_bytes(16));      // Náhodný CSRF token
$_SESSION['oauth_state'] = $oauthState;       // Uložíme do session

// http_build_query() — zostaví URL parametre z PHP poľa
// Výsledok: client_id=...&redirect_uri=...&response_type=code&...
$googleAuthUrl = 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
    'client_id'     => GOOGLE_CLIENT_ID,       // ID aplikácie z Google Cloud Console
    'redirect_uri'  => GOOGLE_REDIRECT_URI,    // URL kam Google presmeruje po prihlásení
    'response_type' => 'code',                 // Chceme autorizačný kód (Authorization Code Flow)
    'scope'         => 'openid email profile', // Aké údaje chceme (email, meno, profilový obraz)
    'state'         => $oauthState,            // CSRF token
    'access_type'   => 'online',               // Nepotrebujeme refresh token
    'prompt'        => 'select_account',       // Vždy zobraz výber účtu na Google
]);

// Nastavenia pre navbar a head
$activePage = 'login';
$pageTitle = 'Prihlásenie | Olympionici SR';
?>

<!DOCTYPE html>
<html lang="sk">
<head>
    <!-- Spoločná <head> sekcia [BOD 10] -->
    <?php require_once __DIR__ . '/includes/head.php'; ?>
</head>
<body>

<!-- Navbar — jednoduchý variant (nie prihlásený) -->
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
    <div class="container">
        <a class="navbar-brand" href="<?= APP_BASE ?>index.php"> Olympionici SR</a>
        <div class="navbar-nav ms-auto">
            <a class="nav-link text-white" href="<?= APP_BASE ?>index.php">Zoznam olympionikov</a>
        </div>
    </div>
</nav>

<div class="container mt-5">
    <div class="row justify-content-center">
        <!-- col-md-4 — stredne úzky stĺpec pre login formulár (Bootstrap grid) -->
        <div class="col-md-4">

            <div class="card shadow">
                <div class="card-header bg-dark text-white">
                    <h4 class="mb-0">Prihlásenie</h4>
                </div>
                <div class="card-body">

                    <!-- Zobrazenie chybovej správy (ak existuje) -->
                    <?php if ($error): ?>
                        <div class="alert alert-danger">
                            <!-- htmlspecialchars() — escapovanie HTML → ochrana XSS -->
                            <?= htmlspecialchars($error) ?>
                        </div>
                    <?php endif; ?>

                    <!-- =========================================================== -->
                    <!-- FORMULÁR: Lokálne prihlásenie [BOD 5] -->
                    <!-- =========================================================== -->
                    <!--
                        method="POST" — dáta sa nezobrazia v URL (bezpečné pre heslá)
                        novalidate — vypneme natívnu HTML5 validáciu (používame vlastnú JS)
                        id="loginForm" — identifikátor pre validation.js
                    -->
                    <form method="POST" action="<?= APP_BASE ?>login.php" id="loginForm" novalidate>

                        <div class="mb-3">
                            <label for="login_email" class="form-label">Email</label>
                            <input
                                type="email"
                                name="email"
                                id="login_email"
                                class="form-control"
                                required
                                autofocus
                                value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                            >
                            <!-- value="..." — zachová zadaný email po neúspešnom pokuse -->
                        </div>

                        <div class="mb-3">
                            <label for="login_password" class="form-label">Heslo</label>
                            <input
                                type="password"
                                name="password"
                                id="login_password"
                                class="form-control"
                                required
                            >
                            <!-- type="password" — skryje zadávané znaky (bodky) -->
                        </div>

                        <button type="submit" class="btn btn-dark w-100">
                            Prihlásiť sa
                        </button>

                    </form>

                    <!-- Oddeľovač medzi lokálnym a Google prihlásením -->
                    <hr>

                    <!-- =========================================================== -->
                    <!-- TLAČIDLO: Google OAuth2 prihlásenie [BOD 5] -->
                    <!-- =========================================================== -->
                    <!--
                        Toto nie je formulár — je to obyčajný <a> odkaz na Google OAuth URL.
                        Po kliknutí sa používateľ presmeruje na Google prihlásenie.
                        SVG element je Google logo ikona.
                    -->
                    <a href="<?= htmlspecialchars($googleAuthUrl) ?>" class="btn btn-outline-danger w-100 mb-3">
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 48 48" class="me-2" style="vertical-align:middle">
                            <path fill="#EA4335" d="M24 9.5c3.5 0 6.6 1.2 9.1 3.2l6.7-6.7C36.1 2.5 30.4 0 24 0 14.7 0 6.8 5.4 3 13.3l7.8 6.1C12.7 13.2 17.9 9.5 24 9.5z"/>
                            <path fill="#4285F4" d="M46.5 24.5c0-1.6-.1-3.1-.4-4.5H24v8.5h12.7c-.6 3-2.3 5.5-4.9 7.2l7.6 5.9c4.4-4.1 7.1-10.1 7.1-17.1z"/>
                            <path fill="#FBBC05" d="M10.8 28.6A14.5 14.5 0 0 1 9.5 24c0-1.6.3-3.1.8-4.6L2.5 13.3A24 24 0 0 0 0 24c0 3.9.9 7.5 2.5 10.7l8.3-6.1z"/>
                            <path fill="#34A853" d="M24 48c6.5 0 11.9-2.1 15.9-5.8l-7.6-5.9c-2.2 1.5-5 2.3-8.3 2.3-6.1 0-11.3-3.7-13.2-9l-7.8 6.1C6.8 42.6 14.7 48 24 48z"/>
                        </svg>
                        Prihlásiť sa cez Google
                    </a>

                    <!-- Odkaz na registráciu -->
                    <p class="text-center mb-0">
                        Nemáš účet? <a href="<?= APP_BASE ?>register.php">Zaregistrovať sa</a>
                    </p>

                </div>
            </div>

        </div>
    </div>
</div>

<!-- Frontend validácia formulárov [BOD 5] -->
<script src="<?= APP_BASE ?>assets/validation.js"></script>
<!-- Cookie consent banner [BOD 10] -->
<?php require_once __DIR__ . '/_cookie_consent.php'; ?>
</body>
</html>
