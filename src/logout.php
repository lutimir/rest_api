<?php
/**
 * ==========================================================================
 * logout.php — Odhlásenie používateľa [BOD 6]
 * ==========================================================================
 *
 * ÚČEL:
 *   Zruší aktuálnu session (prihlásenie) a presmeruje na hlavnú stránku.
 *
 * ZODPOVEDÁ ZA BODY:
 *   (6) — Ukončenie prihlásenej relácie (session)
 *
 * KONCEPT — Session destroy:
 *   $_SESSION = [] — vyprázdni pole session premenných (user_id, user_name, ...)
 *   session_destroy() — zničí session súbor na serveri
 *   Po tomto už session_id neexistuje a používateľ nie je prihlásený.
 *
 * KONCEPT — HTTP 302 Redirect:
 *   header('Location: ...') posiela HTTP 302 Found → prehliadač sa presmeruje.
 *   exit zastaví skript aby sa nevykonával žiadny ďalší kód.
 */

// Načítame konfiguráciu (session_start() sa volá v config.php)
require_once __DIR__ . '/config.php';

// Vyprázdnime všetky session premenné
$_SESSION = [];

// Zničíme session na serveri (zmažeme session súbor)
session_destroy();

// Presmerujeme na hlavnú stránku (verejnú — zoznam olympionikov)
header('Location: ' . APP_BASE . 'index.php');
exit; // Zastavíme skript — nič viac sa nevykoná
?>

