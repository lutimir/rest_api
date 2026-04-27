<?php
/**
 * ==========================================================================
 * private/profile.php — Profil používateľa + história prihlásení [BOD 6, 7, 8]
 * ==========================================================================
 *
 * ÚČEL:
 *   Privátna stránka kde prihlásený používateľ môže:
 *   1) Zmeniť meno a priezvisko
 *   2) Zmeniť heslo (aktuálne → nové)
 *   3) Vidieť históriu prihlásení (posledných 20 záznamov)
 *
 * ZODPOVEDÁ ZA BODY:
 *   (6) — Správa profilu prihláseného používateľa
 *   (7) — Zobrazenie histórie prihlásení (login_history tabuľka)
 *   (8) — „Zmena mena, hesla" v privátnej časti
 *   (5) — Backend validácia formulárov
 *
 * KONCEPT — Viacero formulárov na jednej stránke:
 *   Oba formuláre majú <input type="hidden" name="action" value="...">
 *   Server rozlíši formulár podľa $_POST['action']:
 *     'update_name'     → zmena mena
 *     'update_password' → zmena hesla
 *
 * KONCEPT — password_verify() a password_hash():
 *   password_hash($heslo, PASSWORD_BCRYPT) → jednoznačný hash (bezpečné uloženie)
 *   password_verify($zadane, $hash) → porovná zadané heslo s hashom
 *   Nikdy neukladáme heslá v čistej forme (plaintext)!
 */

// Načítame konfiguráciu (DB, session)
require_once __DIR__ . '/../config.php';

// Kontrola prihlásenia [BOD 6]
require_once __DIR__ . '/../includes/auth_check.php';

// Pripojíme sa k databáze
$conn = connectDatabase($hostname, $database, $username, $password);

// Premenné pre flash správy (osobitné pre každý formulár)
$successName     = '';  // Úspech pri zmene mena
$errorName       = '';  // Chyba pri zmene mena
$successPassword = '';  // Úspech pri zmene hesla
$errorPassword   = '';  // Chyba pri zmene hesla

// ==========================================================================
// NAČÍTANIE ÚDAJOV POUŽÍVATEĽA z DB [BOD 6]
// ==========================================================================
// KONCEPT — Prepared statement: :id = placeholder, execute() dosadí hodnotu
$stmt = $conn->prepare("SELECT id, first_name, last_name, email FROM users WHERE id = :id LIMIT 1");
$stmt->execute([':id' => $_SESSION['user_id']]);
$user = $stmt->fetch(); // fetch() — vráti jeden riadok ako asociatívne pole

// ==========================================================================
// FORMULÁR 1: Zmena mena a priezviska [BOD 8]
// ==========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_name') {

    // trim() — odstráni medzery na začiatku/konci
    $firstName = trim($_POST['first_name'] ?? '');
    $lastName  = trim($_POST['last_name'] ?? '');

    // Validácia: obe polia musia byť vyplnené
    if (empty($firstName) || empty($lastName)) {
        $errorName = 'Vyplňte meno aj priezvisko.';
    } else {
        // UPDATE — zmena mena v databáze
        $stmt = $conn->prepare("UPDATE users SET first_name = :fn, last_name = :ln WHERE id = :id");
        $stmt->execute([
            ':fn' => $firstName,            // Nové meno
            ':ln' => $lastName,             // Nové priezvisko
            ':id' => $_SESSION['user_id']   // WHERE podmienka
        ]);

        // Aktualizujeme aj session (aby sa navbar hneď zmenil)
        $_SESSION['user_name'] = $firstName . ' ' . $lastName;

        // Aktualizujeme lokálne dáta pre formulár
        $user['first_name'] = $firstName;
        $user['last_name']  = $lastName;

        $successName = 'Meno a priezvisko boli úspešne zmenené.';
    }
}

// ==========================================================================
// FORMULÁR 2: Zmena hesla [BOD 8]
// ==========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_password') {

    // Získame hodnoty z formulára
    $currentPassword  = $_POST['current_password'] ?? '';  // Aktuálne heslo
    $newPassword      = $_POST['new_password'] ?? '';      // Nové heslo
    $newPassword2     = $_POST['new_password2'] ?? '';     // Potvrdenie nového hesla

    // Backend validácia (viacstupňová)
    if (empty($currentPassword) || empty($newPassword) || empty($newPassword2)) {
        $errorPassword = 'Vyplňte všetky polia.';

    } elseif (strlen($newPassword) < 8) {
        $errorPassword = 'Nové heslo musí mať aspoň 8 znakov.';

    } elseif ($newPassword !== $newPassword2) {
        $errorPassword = 'Nové heslá sa nezhodujú.';

    } else {
        // Načítame aktuálny hash hesla z DB
        $stmt = $conn->prepare("SELECT password_hash FROM users WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $_SESSION['user_id']]);
        $currentHash = $stmt->fetchColumn(); // fetchColumn() — vráti jednu hodnotu

        // password_verify() — porovná zadané heslo s uloženým hashom
        if (!password_verify($currentPassword, $currentHash)) {
            $errorPassword = 'Aktuálne heslo nie je správne.';
        } else {
            // password_hash() — vytvorí nový bcrypt hash pre nové heslo
            $newHash = password_hash($newPassword, PASSWORD_BCRYPT);
            $stmt = $conn->prepare("UPDATE users SET password_hash = :hash WHERE id = :id");
            $stmt->execute([':hash' => $newHash, ':id' => $_SESSION['user_id']]);

            $successPassword = 'Heslo bolo úspešne zmenené.';
        }
    }
}

// ==========================================================================
// NAČÍTANIE HISTÓRIE PRIHLÁSENÍ [BOD 7]
// ==========================================================================
/**
 * KONCEPT — ORDER BY ... DESC LIMIT 20:
 *   Zoradíme podľa login_at zostupne (najnovší prvý).
 *   LIMIT 20 — zobrazíme maximálne 20 posledných prihlásení.
 */
$stmt = $conn->prepare("
    SELECT login_at, method
    FROM login_history
    WHERE user_id = :id
    ORDER BY login_at DESC
    LIMIT 20
");
$stmt->execute([':id' => $_SESSION['user_id']]);
$loginHistory = $stmt->fetchAll(); // fetchAll() — vráti VŠETKY riadky ako pole polí

// Nastavenie pre layout
$pageTitle  = 'Môj profil | Olympionici SR';
$activePage = 'profile'; // Pre zvýraznenie v navbare
?>
<!DOCTYPE html>
<html lang="sk">
<head>
    <!-- Spoločná <head> sekcia [BOD 10] -->
    <?php require_once __DIR__ . '/../includes/head.php'; ?>
</head>
<body>

<!-- Zdieľaný navbar [BOD 4, 6, 10] -->
<?php require_once __DIR__ . '/../includes/navbar.php'; ?>

<div class="container mt-4">

    <h1 class="mb-4">Môj profil</h1>

    <div class="row">

        <!-- ============================================================= -->
        <!-- KARTA: Zmena mena a priezviska [BOD 8] -->
        <!-- ============================================================= -->
        <div class="col-md-6 mb-4">
            <div class="card shadow-sm">
                <div class="card-header bg-dark text-white">
                    <h5 class="mb-0">Zmena mena a priezviska</h5>
                </div>
                <div class="card-body">

                    <!-- Výsledok akcie (úspech/chyba) -->
                    <?php if ($successName): ?>
                        <div class="alert alert-success"><?= htmlspecialchars($successName) ?></div>
                    <?php endif; ?>
                    <?php if ($errorName): ?>
                        <div class="alert alert-danger"><?= htmlspecialchars($errorName) ?></div>
                    <?php endif; ?>

                    <!-- Formulár na zmenu mena -->
                    <form method="POST" action="<?= APP_BASE ?>private/profile.php" id="nameForm" novalidate>
                        <!-- Hidden input rozlišuje formuláre na rovnakej stránke -->
                        <input type="hidden" name="action" value="update_name">

                        <div class="mb-3">
                            <label for="first_name" class="form-label">Meno</label>
                            <!-- value — predvyplnené aktuálnym menom z DB -->
                            <input
                                type="text"
                                name="first_name"
                                id="first_name"
                                class="form-control"
                                required
                                value="<?= htmlspecialchars($user['first_name']) ?>"
                            >
                        </div>

                        <div class="mb-3">
                            <label for="last_name" class="form-label">Priezvisko</label>
                            <input
                                type="text"
                                name="last_name"
                                id="last_name"
                                class="form-control"
                                required
                                value="<?= htmlspecialchars($user['last_name']) ?>"
                            >
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Email (login)</label>
                            <!-- disabled — pole sa nedá editovať + nepošle sa v POST -->
                            <input
                                type="email"
                                class="form-control"
                                value="<?= htmlspecialchars($user['email']) ?>"
                                disabled
                            >
                            <small class="text-muted">Email nie je možné zmeniť.</small>
                        </div>

                        <button type="submit" class="btn btn-dark w-100">
                            Uložiť zmeny
                        </button>
                    </form>

                </div>
            </div>
        </div>

        <!-- ============================================================= -->
        <!-- KARTA: Zmena hesla [BOD 8] — len pre lokálne kontá -->
        <!-- ============================================================= -->
        <?php if (($_SESSION['auth_method'] ?? 'local') !== 'google'): ?>
        <div class="col-md-6 mb-4">
            <div class="card shadow-sm">
                <div class="card-header bg-dark text-white">
                    <h5 class="mb-0">Zmena hesla</h5>
                </div>
                <div class="card-body">

                    <!-- Výsledok akcie -->
                    <?php if ($successPassword): ?>
                        <div class="alert alert-success"><?= htmlspecialchars($successPassword) ?></div>
                    <?php endif; ?>
                    <?php if ($errorPassword): ?>
                        <div class="alert alert-danger"><?= htmlspecialchars($errorPassword) ?></div>
                    <?php endif; ?>

                    <!-- Formulár na zmenu hesla -->
                    <form method="POST" action="<?= APP_BASE ?>private/profile.php" id="passwordForm" novalidate>
                        <input type="hidden" name="action" value="update_password">

                        <div class="mb-3">
                            <label for="current_password" class="form-label">Aktuálne heslo</label>
                            <!-- type="password" — zobrazí bodky namiesto textu -->
                            <input
                                type="password"
                                name="current_password"
                                id="current_password"
                                class="form-control"
                                required
                            >
                        </div>

                        <div class="mb-3">
                            <label for="new_password" class="form-label">Nové heslo (min. 8 znakov)</label>
                            <input
                                type="password"
                                name="new_password"
                                id="new_password"
                                class="form-control"
                                required
                            >
                        </div>

                        <div class="mb-3">
                            <label for="new_password2" class="form-label">Zopakuj nové heslo</label>
                            <input
                                type="password"
                                name="new_password2"
                                id="new_password2"
                                class="form-control"
                                required
                            >
                        </div>

                        <button type="submit" class="btn btn-dark w-100">
                            Zmeniť heslo
                        </button>
                    </form>

                </div>
            </div>
        </div>
        <?php endif; ?>

    </div>

    <!-- ================================================================= -->
    <!-- KARTA: História prihlásení [BOD 7] -->
    <!-- ================================================================= -->
    <div class="card shadow-sm mb-4">
        <div class="card-header bg-dark text-white">
            <h5 class="mb-0">História prihlásení</h5>
        </div>
        <div class="card-body">
            <?php if (empty($loginHistory)): ?>
                <!-- Ak žiadna história neexistuje -->
                <p class="text-muted">Žiadna história prihlásení.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-striped table-hover">
                        <thead class="table-dark">
                            <tr>
                                <th>#</th>
                                <th>Dátum a čas</th>
                                <th>Spôsob prihlásenia</th>
                            </tr>
                        </thead>
                        <tbody>
                            <!-- foreach — iterácia cez pole výsledkov -->
                            <?php foreach ($loginHistory as $i => $log): ?>
                                <tr>
                                    <!-- $i + 1 — poradové číslo (0-indexed → 1-indexed) -->
                                    <td><?= $i + 1 ?></td>
                                    <!-- date() formátuje timestamp z DB na slovenský formát -->
                                    <!-- strtotime() prevedie DB string na Unix timestamp -->
                                    <td><?= date('d.m.Y H:i:s', strtotime($log['login_at'])) ?></td>
                                    <td>
                                        <!-- Badge podľa metódy prihlásenia -->
                                        <?php if ($log['method'] === 'google'): ?>
                                            <span class="badge bg-danger">Google</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary">Lokálne konto</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

</div>

<!-- Frontend validácia (meno, heslo formuláre) [BOD 5] -->
<script src="<?= APP_BASE ?>assets/validation.js"></script>
<!-- Cookie consent [BOD 10] -->
<?php require_once __DIR__ . '/../_cookie_consent.php'; ?>
</body>
</html>
