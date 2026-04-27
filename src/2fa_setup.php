<?php
/**
 * ==========================================================================
 * 2fa_setup.php — Prvé nastavenie 2FA (QR kód + overenie) [BOD 9]
 * ==========================================================================
 *
 * ÚČEL:
 *   Zobrazí QR kód pre Google Authenticator a požiada používateľa
 *   o zadanie 6-ciferného TOTP kódu na overenie. Po úspešnom overení
 *   sa TOTP secret uloží do DB a používateľ je plne prihlásený.
 *
 * ZODPOVEDÁ ZA BODY:
 *   (9) — „Dvojfaktorové overenie — prvotný setup s QR kódom"
 *          Implementácia TOTP (RFC 6238) bez externých PHP knižníc.
 *   (6) — Prihlásenie do session po úspešnom 2FA setup
 *
 * KONCEPT — Prečo vyžadujeme overenie kódu pri setup:
 *   Nestačí len zobraziť QR kód — musíme overiť, že ho používateľ
 *   naozaj naskenoval a jeho aplikácia generuje správne kódy.
 *   Inak by sa mohol zamknúť zo svojho účtu.
 *
 * KONCEPT — Dočasný secret v session:
 *   Kým používateľ nevytvorí overovací kód, secret je uložený len
 *   v $_SESSION['totp_temp_secret']. Do DB sa zapíše až po overení.
 *   Ak zatvorí stránku bez dokončenia → secret sa stratí.
 *
 * TOK (Flow):
 *   register.php / login.php → $_SESSION['pending_2fa_setup_id'] → tu
 *   → overí kód → zapíše secret do DB → plne prihlásený → import.php
 */

// Načítame konfiguráciu (TOTP trieda, DB, session)
require_once __DIR__ . '/config.php';

// ==========================================================================
// GUARD: Prístup len pre pending 2FA setup [BOD 9]
// ==========================================================================
// Kontrolujeme, či existuje session s čakajúcim 2FA setup ID
// Toto ID nastaví register.php alebo login.php
if (empty($_SESSION['pending_2fa_setup_id'])) {
    header('Location: ' . APP_BASE . 'login.php'); // Neautorizovaný prístup → login
    exit;
}

// Načítame ID používateľa čakajúceho na 2FA setup
$pendingUserId = (int)$_SESSION['pending_2fa_setup_id'];

// Pripojíme sa k DB a načítame údaje používateľa
$conn = connectDatabase($hostname, $database, $username, $password);

// Potrebujeme email pre QR kód (zobrazí sa v aplikácii) a meno pre session
$stmt = $conn->prepare("SELECT email, first_name, last_name FROM users WHERE id = :id LIMIT 1");
$stmt->execute([':id' => $pendingUserId]);
$user = $stmt->fetch();

// Ak používateľ neexistuje (napr. bol medzičasom zmazaný)
if (!$user) {
    unset($_SESSION['pending_2fa_setup_id']); // Vyčistíme neplatnú session
    header('Location: ' . APP_BASE . 'login.php');
    exit;
}

// Premenná pre chybovú správu
$error = '';

// ==========================================================================
// GENEROVANIE TOTP SECRET [BOD 9]
// ==========================================================================
// Secret generujeme len raz a uložíme do session
// Ak používateľ obnoví stránku, secret ostáva rovnaký (inak by QR kód neplatil)
if (empty($_SESSION['totp_temp_secret'])) {
    // TOTP::generateSecret() — vygeneruje 32-znakový Base32 secret
    $_SESSION['totp_temp_secret'] = TOTP::generateSecret();
}
$tempSecret = $_SESSION['totp_temp_secret']; // Dočasný secret (ešte nie v DB)

// ==========================================================================
// SPRACOVANIE POST — Overenie zadaného TOTP kódu [BOD 9]
// ==========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Načítame 6-ciferný kód z formulára
    $code = trim($_POST['setup_code'] ?? '');

    // Validácia formátu — musí byť presne 6 číslic
    // preg_match() — regulárny výraz: ^ = začiatok, \d = číslica, {6} = presne 6, $ = koniec
    if (empty($code) || !preg_match('/^\d{6}$/', $code)) {
        $error = 'Zadajte platný 6-ciferný kód.';

    // Overenie TOTP kódu proti dočasnému secretu
    // TOTP::verify() porovná kód s aktuálnym 30s intervalom (±1 interval tolerancia)
    } elseif (!TOTP::verify($tempSecret, $code)) {
        $error = 'Nesprávny kód. Skontrolujte čas zariadenia a skúste znova.';

    } else {
        // ===== ÚSPEŠNÁ VERIFIKÁCIA — uložíme secret do DB =====

        // UPDATE → zapíšeme totp_secret do tabuľky users
        $stmt = $conn->prepare("UPDATE users SET totp_secret = :secret WHERE id = :id");
        $stmt->execute([':secret' => $tempSecret, ':id' => $pendingUserId]);

        // Zaznamenáme prihlásenie do login_history [BOD 7]
        $stmt = $conn->prepare("INSERT INTO login_history (user_id, method) VALUES (:uid, 'local')");
        $stmt->execute([':uid' => $pendingUserId]);

        // Vyčistíme dočasné session premenné (už nie sú potrebné)
        unset($_SESSION['pending_2fa_setup_id'], $_SESSION['totp_temp_secret']);

        // Plné prihlásenie — nastavíme hlavné session premenné [BOD 6]
        $_SESSION['user_id']     = $pendingUserId;                              // ID v DB
        $_SESSION['user_name']   = $user['first_name'] . ' ' . $user['last_name']; // Zobrazované meno
        $_SESSION['user_email']  = $user['email'];                               // **[2.8]** Email pre JWT
        $_SESSION['auth_method'] = 'local';                                     // Typ konta (pre badge)

        // Presmerujeme na import stránku (privátna zóna)
        header('Location: ' . APP_BASE . 'private/import.php');
        exit;
    }
}

// ==========================================================================
// GENEROVANIE QR KÓDU URL [BOD 9]
// ==========================================================================
// TOTP::getQRCodeURL() vytvorí URL pre externý QR API server
// Parametrom je secret + email (zobrazí sa v Google Authenticator)
$qrUrl = TOTP::getQRCodeURL($tempSecret, $user['email']);

// Nastavenia pre layout
$pageTitle = 'Nastavenie 2FA | Olympionici SR';
?>
<!DOCTYPE html>
<html lang="sk">
<head>
    <!-- Spoločná <head> sekcia [BOD 10] -->
    <?php require_once __DIR__ . '/includes/head.php'; ?>
</head>
<body>

<!-- Minimálny navbar (ešte nie je prihlásený, len brand) -->
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
    <div class="container">
        <a class="navbar-brand" href="<?= APP_BASE ?>index.php"> Olympionici SR</a>
    </div>
</nav>

<div class="container mt-5">
    <div class="row justify-content-center">
        <div class="col-md-6">
            <div class="card shadow">
                <div class="card-header bg-dark text-white">
                    <h4 class="mb-0"> Nastavenie dvojfaktorového overovania (2FA)</h4>
                </div>
                <div class="card-body">

                    <!-- Chybová správa -->
                    <?php if ($error): ?>
                        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
                    <?php endif; ?>

                    <!-- Inštrukcie pre používateľa -->
                    <p class="text-muted mb-3">
                        Pre zabezpečenie vášho účtu je potrebné nastaviť dvojfaktorové overovanie.
                        Nainštalujte si aplikáciu <strong>Google Authenticator</strong>, <strong>Authy</strong>
                        alebo podobnú a naskenujte QR kód.
                    </p>

                    <!-- =========================================================== -->
                    <!-- QR KÓD PRE 2FA [BOD 9] -->
                    <!-- =========================================================== -->
                    <!--
                        Obrázok je generovaný externým API (qrserver.com).
                        URL obsahuje otpauth:// URI s tajným kľúčom.
                        Google Authenticator ho naskenuje a začne generovať kódy.
                    -->
                    <div class="text-center mb-4">
                        <img src="<?= htmlspecialchars($qrUrl) ?>"
                             alt="QR kód pre 2FA"
                             class="border rounded p-2"
                             width="220" height="220">
                        <!-- Manuálny kľúč pre prípad ak QR skener nefunguje -->
                        <p class="text-muted mt-2 small">
                            Alebo zadajte manuálne kľúč:<br>
                            <!-- user-select-all — kliknutím sa vyberie celý text (kopírovanie) -->
                            <code class="user-select-all fw-bold"><?= htmlspecialchars($tempSecret) ?></code>
                        </p>
                    </div>

                    <!-- =========================================================== -->
                    <!-- FORMULÁR: Overenie TOTP kódu [BOD 9] -->
                    <!-- =========================================================== -->
                    <form method="POST" action="<?= APP_BASE ?>2fa_setup.php" id="totpSetupForm" novalidate>
                        <div class="mb-3">
                            <label for="setup_code" class="form-label fw-bold">
                                Overovací kód z aplikácie:
                            </label>
                            <input
                                type="text"
                                name="setup_code"
                                id="setup_code"
                                class="form-control form-control-lg text-center"
                                inputmode="numeric"
                                autocomplete="one-time-code"
                                maxlength="6"
                                placeholder="000000"
                                required
                            >
                            <!--
                                inputmode="numeric" — mobilný telefón zobrazí číselnú klávesnicu
                                autocomplete="one-time-code" — prehliadač ponúkne automatické vyplnenie
                                maxlength="6" — max 6 znakov
                            -->
                        </div>
                        <button type="submit" class="btn btn-dark w-100">
                            Potvrdiť a aktivovať 2FA
                        </button>
                    </form>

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
