<?php
/**
 * ==========================================================================
 * register.php — Registrácia nového používateľa [BOD 5]
 * ==========================================================================
 *
 * ÚČEL:
 *   Formulár na vytvorenie nového lokálneho účtu. Po úspešnej registrácii
 *   sa používateľ presmeruje na nastavenie 2FA (2fa_setup.php).
 *
 * ZODPOVEDÁ ZA BODY:
 *   (5) — „Registráciu si urobíte len lokálnu (meno, priezvisko, email, heslo)"
 *   (5) — „Heslá budú hashované"
 *   (5) — „Validácia vstupov" (backend + frontend cez validation.js)
 *   (9) — Presmerovanie na 2FA setup po registrácii
 *
 * KONCEPT — password_hash():
 *   PHP funkcia na bezpečné hashovanie hesla. Používame PASSWORD_BCRYPT
 *   (algoritmus bcrypt) — jednosmerný hash, nemožno získať pôvodné heslo.
 *   Automaticky pridáva náhodný "salt" (soľ) pre ochranu proti rainbow tables.
 *
 * KONCEPT — Backend vs Frontend validácia:
 *   FRONTEND (validation.js): Okamžitá spätná väzba pre používateľa v prehliadači.
 *   BACKEND (tento súbor): Finálna kontrola na serveri — NIKDY sa nespoliehame
 *   len na frontend, lebo klient môže obísť JavaScript.
 *   Obe validácie sú potrebné — frontend pre UX, backend pre bezpečnosť.
 */

// Načítame konfiguráciu
require_once __DIR__ . '/config.php';

// Guard — ak je používateľ už prihlásený, presmerujeme ho preč
if (isset($_SESSION['user_id'])) {
    header('Location: ' . APP_BASE . 'private/import.php');
    exit;
}

$error   = ''; // Chybová správa (zobrazí sa v HTML)
$success = ''; // Úspešná správa (momentálne nevyužitá — redirect po registrácii)

// ==========================================================================
// GOOGLE OAUTH2 URL GENEROVANIE (rovnako ako v login.php) [BOD 5]
// ==========================================================================
// Umožníme prihlásenie cez Google aj zo stránky registrácie
$oauthState = bin2hex(random_bytes(16));      // Náhodný CSRF token
$_SESSION['oauth_state'] = $oauthState;       // Uložíme do session

$googleAuthUrl = 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
    'client_id'     => GOOGLE_CLIENT_ID,
    'redirect_uri'  => GOOGLE_REDIRECT_URI,
    'response_type' => 'code',
    'scope'         => 'openid email profile',
    'state'         => $oauthState,
    'access_type'   => 'online',
    'prompt'        => 'select_account',
]);

// ==========================================================================
// SPRACOVANIE POST POŽIADAVKY [BOD 5]
// ==========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Načítame a vyčistíme vstupy z formulára
    $firstName      = trim($_POST['first_name'] ?? '');   // Krstné meno
    $lastName       = trim($_POST['last_name'] ?? '');    // Priezvisko
    $inputEmail     = trim($_POST['email'] ?? '');        // Email (= login)
    $inputPassword  = trim($_POST['password'] ?? '');     // Heslo
    $inputPassword2 = trim($_POST['password2'] ?? '');    // Potvrdenie hesla

    // ---------- BACKEND VALIDÁCIA ----------

    // 1. Kontrola prázdnych polí
    if (empty($firstName) || empty($lastName) || empty($inputEmail) || empty($inputPassword)) {
        $error = 'Vyplňte všetky polia.';

    // 2. Validácia emailu — FILTER_VALIDATE_EMAIL je PHP regulárny výraz pre email
    } elseif (!filter_var($inputEmail, FILTER_VALIDATE_EMAIL)) {
        $error = 'Zadajte platný email.';

    // 3. Minimálna dĺžka hesla — strlen() vracia počet znakov
    } elseif (strlen($inputPassword) < 8) {
        $error = 'Heslo musí mať aspoň 8 znakov.';

    // 4. Zhoda hesiel — porovnanie dvoch stringov
    } elseif ($inputPassword !== $inputPassword2) {
        $error = 'Heslá sa nezhodujú.';

    } else {
        // Validácia prešla → môžeme pracovať s databázou
        $conn = connectDatabase($hostname, $database, $username, $password);

        // Overíme unikátnosť emailu — hľadáme existujúci účet
        $stmt = $conn->prepare("SELECT id FROM users WHERE email = :email LIMIT 1");
        $stmt->execute([':email' => $inputEmail]);

        // fetchColumn() vráti ID ak účet existuje, alebo false
        if ($stmt->fetchColumn()) {
            $error = 'Účet s týmto emailom už existuje.';
        } else {
            // ---------- HASHOVANIE HESLA [BOD 5] ----------
            // PASSWORD_BCRYPT — bcrypt algoritmus (cost factor 10 default)
            // NIKDY neukladáme plain-text heslo do databázy!
            $hashedPassword = password_hash($inputPassword, PASSWORD_BCRYPT);

            // INSERT nového používateľa do tabuľky users
            $stmt = $conn->prepare("
                INSERT INTO users (first_name, last_name, email, password_hash)
                VALUES (:fn, :ln, :email, :hash)
            ");
            $stmt->execute([
                ':fn'    => $firstName,       // Krstné meno
                ':ln'    => $lastName,        // Priezvisko
                ':email' => $inputEmail,      // Email (unikátny login)
                ':hash'  => $hashedPassword,  // Bcrypt hash hesla
            ]);

            // lastInsertId() — vráti auto-increment ID práve vloženého záznamu
            $newUserId = (int)$conn->lastInsertId();

            // Uložíme ID do session pre 2FA setup a presmerujeme [BOD 9]
            $_SESSION['pending_2fa_setup_id'] = $newUserId;
            header('Location: ' . APP_BASE . '2fa_setup.php');
            exit;
        }
    }
}

// Nastavenia pre layout
$activePage = 'register';
$pageTitle = 'Registrácia | Olympionici SR';
?>

<!DOCTYPE html>
<html lang="sk">
<head>
    <!-- Spoločná <head> sekcia [BOD 10] -->
    <?php require_once __DIR__ . '/includes/head.php'; ?>
</head>
<body>

<!-- Navbar — variant pre neprihlásených -->
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
    <div class="container">
        <a class="navbar-brand" href="<?= APP_BASE ?>index.php"> Olympionici SR</a>
        <div class="navbar-nav ms-auto">
            <a class="nav-link text-white" href="<?= APP_BASE ?>index.php">Zoznam olympionikov</a>
            <a class="nav-link text-white" href="<?= APP_BASE ?>login.php">Prihlásiť sa</a>
        </div>
    </div>
</nav>

<div class="container mt-5">
    <div class="row justify-content-center">
        <!-- col-md-5 — mierne širší stĺpec pre registračný formulár -->
        <div class="col-md-5">

            <div class="card shadow">
                <div class="card-header bg-dark text-white">
                    <h4 class="mb-0">Registrácia</h4>
                </div>
                <div class="card-body">

                    <!-- Chybová správa z backend validácie -->
                    <?php if ($error): ?>
                        <div class="alert alert-danger">
                            <?= htmlspecialchars($error) ?>
                        </div>
                    <?php endif; ?>

                    <!-- =========================================================== -->
                    <!-- REGISTRAČNÝ FORMULÁR [BOD 5] -->
                    <!-- =========================================================== -->
                    <!--
                        id="registerForm" — identifikátor pre validation.js
                        novalidate — vypneme natívnu HTML5 validáciu, používame vlastnú
                    -->
                    <form method="POST" action="<?= APP_BASE ?>register.php" id="registerForm" novalidate>

                        <!-- Meno -->
                        <div class="mb-3">
                            <label for="reg_first_name" class="form-label">Meno</label>
                            <input
                                type="text"
                                name="first_name"
                                id="reg_first_name"
                                class="form-control"
                                required
                                value="<?= htmlspecialchars($_POST['first_name'] ?? '') ?>"
                            >
                            <!-- value="..." — zachová zadanú hodnotu po neúspešnom pokuse -->
                        </div>

                        <!-- Priezvisko -->
                        <div class="mb-3">
                            <label for="reg_last_name" class="form-label">Priezvisko</label>
                            <input
                                type="text"
                                name="last_name"
                                id="reg_last_name"
                                class="form-control"
                                required
                                value="<?= htmlspecialchars($_POST['last_name'] ?? '') ?>"
                            >
                        </div>

                        <!-- Email -->
                        <div class="mb-3">
                            <label for="reg_email" class="form-label">Email</label>
                            <input
                                type="email"
                                name="email"
                                id="reg_email"
                                class="form-control"
                                required
                                value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                            >
                        </div>

                        <!-- Heslo (min. 8 znakov) -->
                        <div class="mb-3">
                            <label for="reg_password" class="form-label">Heslo (min. 8 znakov)</label>
                            <input
                                type="password"
                                name="password"
                                id="reg_password"
                                class="form-control"
                                required
                            >
                            <!-- Heslo sa NIKDY nepredvypĺňa po neúspešnom pokuse (bezpečnosť) -->
                        </div>

                        <!-- Potvrdenie hesla -->
                        <div class="mb-3">
                            <label for="reg_password2" class="form-label">Zopakuj heslo</label>
                            <input
                                type="password"
                                name="password2"
                                id="reg_password2"
                                class="form-control"
                                required
                            >
                        </div>

                        <button type="submit" class="btn btn-dark w-100">
                            Zaregistrovať sa
                        </button>

                    </form>

                    <!-- Oddeľovač -->
                    <hr>

                    <!-- =========================================================== -->
                    <!-- TLAČIDLO: Google OAuth2 prihlásenie/registrácia [BOD 5] -->
                    <!-- =========================================================== -->
                    <!-- Google automaticky vytvorí účet ak neexistuje (oauth_callback.php) -->
                    <a href="<?= htmlspecialchars($googleAuthUrl) ?>" class="btn btn-outline-danger w-100 mb-3">
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 48 48" class="me-2" style="vertical-align:middle">
                            <path fill="#EA4335" d="M24 9.5c3.5 0 6.6 1.2 9.1 3.2l6.7-6.7C36.1 2.5 30.4 0 24 0 14.7 0 6.8 5.4 3 13.3l7.8 6.1C12.7 13.2 17.9 9.5 24 9.5z"/>
                            <path fill="#4285F4" d="M46.5 24.5c0-1.6-.1-3.1-.4-4.5H24v8.5h12.7c-.6 3-2.3 5.5-4.9 7.2l7.6 5.9c4.4-4.1 7.1-10.1 7.1-17.1z"/>
                            <path fill="#FBBC05" d="M10.8 28.6A14.5 14.5 0 0 1 9.5 24c0-1.6.3-3.1.8-4.6L2.5 13.3A24 24 0 0 0 0 24c0 3.9.9 7.5 2.5 10.7l8.3-6.1z"/>
                            <path fill="#34A853" d="M24 48c6.5 0 11.9-2.1 15.9-5.8l-7.6-5.9c-2.2 1.5-5 2.3-8.3 2.3-6.1 0-11.3-3.7-13.2-9l-7.8 6.1C6.8 42.6 14.7 48 24 48z"/>
                        </svg>
                        Registrácia / Prihlásenie cez Google
                    </a>

                    <!-- Odkaz na prihlásenie pre existujúcich používateľov -->
                    <p class="text-center mb-0">
                        Už máš účet? <a href="<?= APP_BASE ?>login.php">Prihlásiť sa</a>
                    </p>

                </div>
            </div>

        </div>
    </div>
</div>

<!-- Frontend validácia [BOD 5] -->
<script src="<?= APP_BASE ?>assets/validation.js"></script>
<!-- Cookie consent [BOD 10] -->
<?php require_once __DIR__ . '/_cookie_consent.php'; ?>
</body>
</html>
