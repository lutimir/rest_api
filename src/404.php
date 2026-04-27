<?php
/**
 * ==========================================================================
 * 404.php — Vlastná chybová stránka (stránka nenájdená)
 * ==========================================================================
 *
 * ÚČEL:
 *   Zobrazí sa keď používateľ zadá URL, ktorá neexistuje.
 *   Nginx presmeruje všetky 404 chyby na tento súbor.
 *
 * KONCEPT — HTTP stavový kód 404:
 *   Kód 404 (Not Found) informuje prehliadač, že požadovaná stránka
 *   neexistuje. http_response_code(404) nastaví tento kód v odpovedi.
 */

require_once __DIR__ . '/config.php';

// Nastavíme HTTP stavový kód na 404 (Not Found)
http_response_code(404);

$pageTitle = 'Stránka nenájdená | Olympionici SR';
$activePage = '';
?>
<!DOCTYPE html>
<html lang="sk">
<head>
    <?php require_once __DIR__ . '/includes/head.php'; ?>
</head>
<body>

<?php require_once __DIR__ . '/includes/navbar.php'; ?>

<div class="container mt-5">
    <div class="row justify-content-center">
        <div class="col-md-6 text-center">
            <div class="card shadow">
                <div class="card-body py-5">
                    <h1 class="display-1 fw-bold text-muted">404</h1>
                    <h3 class="mb-3">Stránka nenájdená</h3>
                    <p class="text-muted mb-4">
                        Požadovaná stránka neexistuje alebo bola presunutá.
                    </p>
                    <a href="<?= APP_BASE ?>index.php" class="btn btn-dark">
                        ← Späť na hlavnú stránku
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/_cookie_consent.php'; ?>
</body>
</html>
