<?php
/**
 * ==========================================================================
 * private/clear_data.php — Vymazanie všetkých olympijských dát [BOD 2]
 * ==========================================================================
 *
 * ÚČEL:
 *   POST-only endpoint: vymaže všetky záznamy z tabuliek olympionikov.
 *   Volaný z formulára na import.php. Po vymazaní presmeruje späť.
 *
 * ZODPOVEDÁ ZA BODY:
 *   (2) — Správa dát (vymazanie pre opätovný import)
 *   (6) — Prístup len pre prihlásených
 *
 * KONCEPT — TRUNCATE TABLE:
 *   Na rozdiel od DELETE, TRUNCATE okamžite vymaže VŠETKY riadky
 *   a resetuje AUTO_INCREMENT počítadlo. Je rýchlejší ale nepodporuje WHERE.
 *
 * KONCEPT — FOREIGN_KEY_CHECKS:
 *   Kvôli cudzím kľúčom (napr. athlete_medals → athletes) nemôžeme
 *   TRUNCATE parent tabuľky za normálnych okolností.
 *   SET FOREIGN_KEY_CHECKS = 0 — dočasne vypne kontrolu FK
 *   SET FOREIGN_KEY_CHECKS = 1 — znova zapne po skončení
 *
 * KONCEPT — Flash message:
 *   Uložíme správu do $_SESSION. Po redirect na import.php sa zobrazí
 *   a hneď zmaže (jednorazové zobrazenie).
 */

// Načítame konfiguráciu (DB, session)
require_once __DIR__ . '/../config.php';

// Kontrola prihlásenia [BOD 6]
require_once __DIR__ . '/../includes/auth_check.php';

// Tento skript akceptuje LEN POST requesty (bezpečnosť)
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . APP_BASE . 'private/import.php'); // GET → redirect späť
    exit;
}

// Pripojíme sa k databáze
$conn = connectDatabase($hostname, $database, $username, $password);

// Vypneme kontrolu cudzích kľúčov (inak TRUNCATE zlyhá)
$conn->exec("SET FOREIGN_KEY_CHECKS = 0");

// Mažeme v poradí od detailov po hlavné tabuľky
$conn->exec("TRUNCATE TABLE athlete_medals");  // Medaily (child)
$conn->exec("TRUNCATE TABLE athletes");        // Atleti
$conn->exec("TRUNCATE TABLE disciplines");     // Disciplíny
$conn->exec("TRUNCATE TABLE medal_types");     // Typy medailí
$conn->exec("TRUNCATE TABLE olympic_games");   // Olympijské hry
$conn->exec("TRUNCATE TABLE countries");       // Krajiny (parent)

// Znova zapneme kontrolu FK
$conn->exec("SET FOREIGN_KEY_CHECKS = 1");

// Nastavíme flash správu pre import.php
$_SESSION['flash_success'] = 'Všetky dáta olympionikov boli vymazané. Import zostáva funkčný.';

// Presmerujeme späť na import stránku
header('Location: ' . APP_BASE . 'private/import.php');
exit;
?>
