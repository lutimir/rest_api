<?php
/**
 * ==========================================================================
 * 2fa_verify.php — Overenie TOTP kódu pri opakovanom prihlásení [BOD 9]
 * ==========================================================================
 *
 * ÚČEL:
 *   Druhý krok prihlásenia pre lokálne kontá. Používateľ už zadal správne
 *   heslo (v login.php) a teraz musí zadať 6-ciferný kód z autentifikačnej
 *   aplikácie (Google Authenticator, Authy...).
 *
 * ZODPOVEDÁ ZA BODY:
 *   (9) — „Dvojfaktorové overenie (kód z autentifikátora)"
 *   (6) — Nastavenie session po úspešnom 2FA overení
 *   (7) — Záznam do history prihlásení (login_history)
 *
 * ROZDIEL OD 2fa_setup.php:
 *   2fa_setup.php — PRVÝ krát: generuje secret + QR kód + ukladá do DB
 *   2fa_verify.php — OPAKOVANÉ prihlásenie: secret už je v DB, len overuje kód
 *
 * TOK (Flow):
 *   login.php → heslo OK & totp_secret EXISTS → pending_2fa_user_id → tu
 *   → kód OK → plne prihlásený → import.php
 */

// Načítame konfiguráciu (TOTP trieda, DB, session)
require_once __DIR__ . '/config.php';

// ==========================================================================
// GUARD: Prístup len po úspešnom zadaní hesla [BOD 9]
// ==========================================================================
// 'pending_2fa_user_id' nastaví login.php keď heslo je správne
// ale 2FA ešte nebolo overené
if (empty($_SESSION['pending_2fa_user_id'])) {
    header('Location: ' . APP_BASE . 'login.php'); // Bez hesla → redirect na login
    exit;
}

// ID čakajúceho používateľa
$pendingUserId = (int)$_SESSION['pending_2fa_user_id'];

// Pripojíme sa k DB a načítame používateľa vrátane totp_secret
$conn = connectDatabase($hostname, $database, $username, $password);
$stmt = $conn->prepare("SELECT id, first_name, last_name, totp_secret FROM users WHERE id = :id LIMIT 1");
$stmt->execute([':id' => $pendingUserId]);
$user = $stmt->fetch();

// Bezpečnostná kontrola — ak používateľ alebo secret neexistuje
if (!$user || empty($user['totp_secret'])) {
    unset($_SESSION['pending_2fa_user_id']); // Vyčistíme neplatnú session
    header('Location: ' . APP_BASE . 'login.php');
    exit;
}

// Premenná pre chybovú správu
$error = '';

// ==========================================================================
// SPRACOVANIE POST — Overenie TOTP kódu [BOD 9]
// ==========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Načítame 6-ciferný kód z formulára
    $code = trim($_POST['totp_code'] ?? '');

    // Validácia formátu — presne 6 číslic
    if (empty($code) || !preg_match('/^\d{6}$/', $code)) {
        $error = 'Zadajte platný 6-ciferný kód.';

    // Overenie kódu proti secretu z DB
    // TOTP::verify() — kontroluje aktuálny ±1 30-sekundový interval
    } elseif (!TOTP::verify($user['totp_secret'], $code)) {
        $error = 'Nesprávny kód. Skúste znova alebo počkajte na nový kód.';

    } else {
        // ===== ÚSPEŠNÉ OVERENIE → plné prihlásenie =====

        // Zaznamenáme prihlásenie do login_history [BOD 7]
        $stmt = $conn->prepare("INSERT INTO login_history (user_id, method) VALUES (:uid, 'local')");
        $stmt->execute([':uid' => $pendingUserId]);

        // Vyčistíme dočasnú session premennú
        unset($_SESSION['pending_2fa_user_id']);

        // Nastavíme hlavné session premenné — teraz JE plne prihlásený [BOD 6]
        $_SESSION['user_id']     = $pendingUserId;                                    // DB ID
        $_SESSION['user_name']   = $user['first_name'] . ' ' . $user['last_name'];   // Zobrazované meno
        $_SESSION['user_email']  = $user['email'];                                    // **[2.8]** Email pre JWT
        $_SESSION['auth_method'] = 'local';                                           // Typ pre badge

        // Presmerujeme na import (privátna zóna)
        header('Location: ' . APP_BASE . 'private/import.php');
        exit;
    }
}

// Nastavenia pre layout
$pageTitle = 'Dvojfaktorové overenie | Olympionici SR';
?>
<!DOCTYPE html>
<html lang="sk">
<head>
    <!-- Spoločná <head> sekcia [BOD 10] -->
    <?php require_once __DIR__ . '/includes/head.php'; ?>
</head>
<body>

<!-- Minimálny navbar (ešte nie je plne prihlásený) -->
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
        <div class="col-md-4">
            <div class="card shadow">
                <div class="card-header bg-dark text-white">
                    <h4 class="mb-0"> Dvojfaktorové overenie</h4>
                </div>
                <div class="card-body">

                    <!-- Chybová správa z backend validácie -->
                    <?php if ($error): ?>
                        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
                    <?php endif; ?>

                    <!-- Inštrukcia pre používateľa -->
                    <p class="text-muted mb-3">
                        Zadajte 6-ciferný kód z vašej autentifikačnej aplikácie
                        (Google Authenticator, Authy, …).
                    </p>

                    <!-- =========================================================== -->
                    <!-- FORMULÁR: Overenie TOTP kódu [BOD 9] -->
                    <!-- =========================================================== -->
                    <form method="POST" action="<?= APP_BASE ?>2fa_verify.php" id="totpForm" novalidate>
                        <div class="mb-3">
                            <label for="totp_code" class="form-label fw-bold">Overovací kód:</label>
                            <input
                                type="text"
                                name="totp_code"
                                id="totp_code"
                                class="form-control form-control-lg text-center"
                                inputmode="numeric"
                                autocomplete="one-time-code"
                                maxlength="6"
                                placeholder="000000"
                                autofocus
                                required
                            >
                        </div>
                        <button type="submit" class="btn btn-dark w-100">
                            Overiť
                        </button>
                    </form>

                    <hr>
                    <!-- Odkaz späť na prihlásenie (ak chce začať odznova) -->
                    <p class="text-center mb-0 small text-muted">
                        <a href="<?= APP_BASE ?>login.php">← Späť na prihlásenie</a>
                    </p>

                </div>
            </div>
        </div>
    </div>
</div>

<!-- Frontend validácia (6-ciferný kód) [BOD 5] -->
<script src="<?= APP_BASE ?>assets/validation.js"></script>
<!-- Cookie consent [BOD 10] -->
<?php require_once __DIR__ . '/_cookie_consent.php'; ?>
</body>
</html>
