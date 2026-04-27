<?php
/**
 * ==========================================================================
 * includes/navbar.php — Znovupoužiteľná navigačná lišta (Navbar)
 * ==========================================================================
 *
 * ÚČEL:
 *   Zobrazuje Bootstrap navbar na každej stránke. Obsah sa mení podľa
 *   toho, či je používateľ prihlásený alebo nie.
 *
 * ZODPOVEDÁ ZA BODY:
 *   (4)  — „Doporučujeme stránku urobiť s vlastným menu, aby bola
 *           navigácia jednoduchá."
 *   (6)  — Zobrazenie info o prihlásenom používateľovi na každej
 *           podstránke + typ konta (Google / Lokálne) + tlačidlo Odhlásiť.
 *   (10) — Responzívny navbar (navbar-expand-lg collapse na mobile).
 *
 * KONCEPT — $_SESSION:
 *   Superglobálna premenná PHP, kde ukladáme dáta prihlásenia:
 *   - $_SESSION['user_id']    = ID používateľa v DB
 *   - $_SESSION['user_name']  = meno + priezvisko pre zobrazenie
 *   - $_SESSION['auth_method'] = 'local' alebo 'google'
 *
 * PREMENNÉ používané v tomto súbore:
 *   $activePage — string identifikujúci aktuálnu stránku pre zvýraznenie
 *                 v menu (napr. 'index', 'import', 'profile'). Nastavuje
 *                 sa pred require tohto súboru.
 */

// Ak $activePage nie je nastavené, predvolene prázdne
$activePage = $activePage ?? '';
?>

<!-- ==================== NAVBAR [BOD 4, 6, 10] ==================== -->
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
    <div class="container">
        <!-- Logo / názov aplikácie — odkaz na hlavnú stránku -->
        <a class="navbar-brand" href="<?= APP_BASE ?>index.php"> Olympionici SR</a>

        <!-- Navigačné odkazy — zarovnané doprava (ms-auto = margin-start auto) -->
        <div class="navbar-nav ms-auto">

    <?php if (isset($_SESSION['user_id'])): ?>
        <!-- ===== PRIHLÁSENÝ POUŽÍVATEĽ [BOD 6] ===== -->

        <!-- Zobrazenie mena + typu konta (badge) — viditeľné na KAŽDEJ podstránke -->
        <span class="navbar-text text-white me-3">
            <!-- htmlspecialchars() chráni pred XSS útokom — escapuje < > & " znaky -->
            Prihlásený: <?= htmlspecialchars($_SESSION['user_name']) ?>

            <!-- Badge zobrazujúci typ prihlásenia: Google (červený) alebo Lokálne (šedý) -->
            <?php if (isset($_SESSION['auth_method']) && $_SESSION['auth_method'] === 'google'): ?>
                <span class="badge bg-danger ms-1">Google</span>
            <?php else: ?>
                <span class="badge bg-secondary ms-1">Lokálne</span>
            <?php endif; ?>
        </span>

        <!-- Odkaz na verejný zoznam olympionikov -->
        <a class="nav-link text-white <?= $activePage === 'index' ? 'active' : '' ?>"
           href="<?= APP_BASE ?>index.php">Zoznam olympionikov</a>

        <!-- **[2.4]** Odkaz na API dokumentáciu -->
        <a class="nav-link text-white <?= $activePage === 'api_docs' ? 'active' : '' ?>"
           href="<?= APP_BASE ?>api_docs.php">API Dokumentácia</a>

        <!-- Odkaz do privátnej zóny — import dát [BOD 8] -->
        <a class="nav-link text-white <?= $activePage === 'import' ? 'active' : '' ?>"
           href="<?= APP_BASE ?>private/import.php">Import dát</a>

        <!-- **[2.5]** Odkaz na správu olympionikov (CRUD formuláre) -->
        <a class="nav-link text-white <?= $activePage === 'manage' ? 'active' : '' ?>"
           href="<?= APP_BASE ?>private/manage.php">Správa záznamov</a>

        <!-- Odkaz na profil používateľa [BOD 7] -->
        <a class="nav-link text-white <?= $activePage === 'profile' ? 'active' : '' ?>"
           href="<?= APP_BASE ?>private/profile.php">Môj profil</a>

        <!-- Tlačidlo na odhlásenie [BOD 6] -->
        <a class="nav-link text-white" href="<?= APP_BASE ?>logout.php">Odhlásiť</a>

    <?php else: ?>
        <!-- ===== NEPRIHLÁSENÝ POUŽÍVATEĽ ===== -->

        <!-- Odkaz na verejný zoznam -->
        <a class="nav-link text-white" href="<?= APP_BASE ?>index.php">Zoznam olympionikov</a>
        <!-- **[2.4]** Odkaz na API dokumentáciu (verejná) -->
        <a class="nav-link text-white <?= $activePage === 'api_docs' ? 'active' : '' ?>"
           href="<?= APP_BASE ?>api_docs.php">API Dokumentácia</a>
        <!-- Odkaz na prihlásenie [BOD 5] -->
        <a class="nav-link text-white" href="<?= APP_BASE ?>login.php">Prihlásiť sa</a>
        <!-- Odkaz na registráciu [BOD 5] -->
        <a class="nav-link text-white" href="<?= APP_BASE ?>register.php">Registrácia</a>

    <?php endif; ?>

        </div>
    </div>
</nav>
