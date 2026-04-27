<?php
/**
 * ==========================================================================
 * includes/auth_check.php — Autentifikačný strážca (Authentication Guard)
 * ==========================================================================
 *
 * ÚČEL:
 *   Tento súbor sa vloží (require) na začiatok každej stránky v privátnej
 *   zóne (/private/*). Overí, či je používateľ prihlásený — ak nie, presmeruje
 *   ho na prihlasovaciu stránku.
 *
 * ZODPOVEDÁ ZA BOD:
 *   (6) — „Neprihlásený používateľ nesmie mať prístup na podstránky
 *          pre prihláseného používateľa. V prípade, že sa sem pokúsi dostať
 *          a nemá oprávnenia, presmerujte ho na stránku s prihlásením."
 *
 * KONCEPT — SESSION:
 *   $_SESSION je serverová superglobálna premenná (asociatívne pole).
 *   Dáta v nej sa ukladajú na serveri a priraďujú sa klientovi pomocou
 *   session cookie (PHPSESSID). Pokiaľ v $_SESSION existuje kľúč 'user_id',
 *   používateľ je prihlásený.
 *
 * KONCEPT — HTTP REDIRECT:
 *   header('Location: ...') odošle HTTP hlavičku 302 (presmerovanie).
 *   Prehliadač klienta automaticky načíta novú URL. Po header() musíme
 *   zavolať exit; inak by PHP pokračovalo vo vykonávaní zvyšku skriptu.
 */

// Overíme, či v session existuje 'user_id' — t.j. či je používateľ prihlásený
if (!isset($_SESSION['user_id'])) {
    // Neprihlásený → HTTP 302 presmerovanie na login stránku
    header('Location: ' . APP_BASE . 'login.php');
    // Ukončíme skript — nič ďalšie sa nevykoná
    exit;
}
