<?php
/**
 * ==========================================================================
 * config.php — Hlavný konfiguračný súbor aplikácie
 * ==========================================================================
 *
 * ÚČEL:
 *   Centrálna konfigurácia celej aplikácie — pripojenie k databáze,
 *   nastavenie PHP sessions, databázové migrácie, TOTP trieda pre 2FA
 *   a konštanty pre Google OAuth2.
 *
 * ZODPOVEDÁ ZA BODY:
 *   (1) — Kódovanie utf8mb4 v PDO connection stringu
 *   (2) — Funkcia connectDatabase() + runMigrations()
 *   (5) — Google OAuth2 konštanty (GOOGLE_CLIENT_ID, SECRET, REDIRECT_URI)
 *   (6) — Session management (session_start)
 *   (9) — TOTP trieda implementujúca RFC 6238 pre dvojfaktorové overenie
 *
 * KONCEPT — ini_set():
 *   PHP runtime konfigurácia. Nastavenia sa aplikujú len počas behu skriptu.
 *   V produkcii by sme errors VYPLI (display_errors = 0) a logovali do súboru.
 *
 * KONCEPT — error_reporting(E_ALL):
 *   Zobrazí VŠETKY typy PHP chýb vrátane notices a warnings.
 *   Užitočné pri vývoji — pomáha odhaliť problémy skôr.
 *
 * TENTO SÚBOR JE VYŽADOVANÝ VŠETKÝMI OSTATNÝMI PHP SÚBORMI cez require_once.
 */

// ---------- PHP Error Reporting (len pre vývoj!) ----------
ini_set('display_errors', 1);            // Zobrazuj chyby priamo na stránke
ini_set('display_startup_errors', 1);    // Zobrazuj aj chyby pri štarte PHP
error_reporting(E_ALL);                  // Reportuj všetky typy chýb (E_ALL = bitmask)

// ==========================================================================
// ZÁKLADNÁ URL CESTA APLIKÁCIE
// ==========================================================================
// Auto-detekcia: '/zadanie2/' na VPS, '/' v Dockeri — nevyžaduje manuálnu zmenu.
define('APP_BASE', str_starts_with($_SERVER['SCRIPT_NAME'] ?? '/', '/zadanie2/') ? '/zadanie2/' : '/');

// ==========================================================================
// DATABÁZOVÉ PRIHLASOVACIE ÚDAJE [BOD 1, 2]
// ==========================================================================
// Auto-detekcia: na VPS (zadanie2 prefix) → VPS DB, inak → Docker DB
if (str_starts_with($_SERVER['SCRIPT_NAME'] ?? '/', '/zadanie2/')) {
    $hostname = "";
    $database = "";
    $username = "";
    $password = "";
} else {
    $hostname = "db";           // Hostname Docker kontajnera
    $database = "app_db";       // MYSQL_DATABASE z docker-compose.yml
    $username = "app_user";     // MYSQL_USER z docker-compose.yml
    $password = "app_pass";     // MYSQL_PASSWORD z docker-compose.yml
}

// ==========================================================================
// FUNKCIA: connectDatabase() — pripojenie k databáze cez PDO [BOD 1, 2]
// ==========================================================================
/**
 * KONCEPT — PDO (PHP Data Objects):
 *   Univerzálne rozhranie pre prístup k rôznym databázam (MySQL, PostgreSQL,
 *   SQLite...). Podporuje prepared statements → ochrana pred SQL Injection.
 *
 * KONCEPT — DSN (Data Source Name):
 *   Reťazec "mysql:host=...;dbname=...;charset=utf8mb4" definuje:
 *   - typ databázy (mysql)
 *   - adresu servera (host)
 *   - názov databázy (dbname)
 *   - kódovanie (charset=utf8mb4 pre plnú Unicode podporu vrátane emoji)
 *
 * KONCEPT — Nullable typ (?PDO):
 *   Funkcia vráti PDO objekt pri úspechu, alebo null pri chybe.
 *   Otáznik pred typom (?) znamená "nullable" = môže byť null.
 *
 * @param string $hostname — adresa DB servera
 * @param string $database — názov databázy
 * @param string $username — prihlasovacie meno
 * @param string $password — heslo
 * @return PDO|null — PDO objekt alebo null pri chybe
 */
function connectDatabase($hostname, $database, $username, $password): ?PDO {
    try {
        // Vytvoríme nové PDO pripojenie s DSN reťazcom
        // charset=utf8mb4 — podporuje plný Unicode (4 bajty) vrátane emoji [BOD 1]
        $conn = new PDO(
            "mysql:host=$hostname;dbname=$database;charset=utf8mb4",
            $username,
            $password
        );

        // ERRMODE_EXCEPTION — PDO bude hádzať výnimky (Exception) pri SQL chybách
        // Toto je bezpečnejšie ako tiché zlyhanie — chybu okamžite vidíme
        $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        // FETCH_ASSOC — výsledky dotazov budú asociatívne polia (kľúč = názov stĺpca)
        // Napr. $row['first_name'] namiesto $row[0]
        $conn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        // Spustíme databázové migrácie (pridanie nových stĺpcov ak neexistujú)
        runMigrations($conn);

        // Vrátime PDO objekt — pripojenie je aktívne
        return $conn;

    } catch (PDOException $e) {
        // PDOException — špeciálna výnimka pre DB chyby
        // getMessage() vráti popis chyby od databázy
        echo "Chyba pripojenia: " . $e->getMessage();
        return null; // Vrátime null — volajúci kód musí skontrolovať
    }
}

// ==========================================================================
// SPUSTENIE SESSION [BOD 6]
// ==========================================================================
/**
 * KONCEPT — PHP Sessions:
 *   session_start() aktivuje session mechanizmus. PHP vytvorí unikátny
 *   identifikátor (PHPSESSID cookie) a pošle ho prehliadaču. Pri každej
 *   ďalšej požiadavke prehliadač pošle tento cookie naspäť → server vie,
 *   ktoré $_SESSION dáta patria tomuto používateľovi.
 *
 *   $_SESSION je superglobálne pole kde ukladáme:
 *   - user_id     → ID prihláseného používateľa
 *   - user_name   → zobrazované meno
 *   - auth_method → 'local' alebo 'google'
 *
 *   session_status() === PHP_SESSION_NONE → session ešte nebola spustená
 *   Toto overenie zabraňuje chybe "session already started"
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start(); // Spustíme session (čítame/vytvárame PHPSESSID cookie)
}

// ==========================================================================
// DATABÁZOVÉ MIGRÁCIE [BOD 5, 9]
// ==========================================================================
/**
 * KONCEPT — Migrácie:
 *   Automatická úprava štruktúry DB pri prvom behu. ALTER TABLE ADD COLUMN
 *   IF NOT EXISTS bezpečne pridá stĺpec — ak už existuje, nič sa nestane.
 *   Toto zaisťuje, že DB schéma je vždy aktuálna bez manuálnych zásahov.
 *
 * @param PDO $conn — aktívne PDO pripojenie
 */
function runMigrations(PDO $conn): void {
    // Pridáme stĺpec totp_secret pre 2FA tajný kľúč [BOD 9]
    // VARCHAR(64) — Base32 kódovaný secret má 32 znakov, ale dáme rezervu
    $conn->exec("ALTER TABLE users ADD COLUMN IF NOT EXISTS totp_secret VARCHAR(64) DEFAULT NULL");

    // Pridáme stĺpec google_id pre Google OAuth2 prepojenie [BOD 5]
    // VARCHAR(255) — Google sub ID je dlhý číselný reťazec
    $conn->exec("ALTER TABLE users ADD COLUMN IF NOT EXISTS google_id VARCHAR(255) DEFAULT NULL");

    // Pridáme UNIQUE constraint na athlete_medals — zabráni duplicitným záznamom pri opakovanom importe
    try {
        $conn->exec("ALTER TABLE athlete_medals ADD UNIQUE KEY unique_medal (athlete_id, olympic_games_id, discipline_id, medal_type_id)");
    } catch (PDOException $e) {
        // Ignorujeme chybu ak UNIQUE KEY už existuje (Duplicate key name)
    }
}

// ==========================================================================
// TRIEDA TOTP — Dvojfaktorové overenie (RFC 6238) [BOD 9]
// ==========================================================================
/**
 * KONCEPT — TOTP (Time-based One-Time Password):
 *   Algoritmus RFC 6238 generuje 6-ciferné kódy, ktoré sa menia každých 30 sekúnd.
 *   Rovnaký kód generuje server (PHP) aj aplikácia na telefóne (Google Authenticator).
 *   Bezpečnosť spočíva v zdieľanom tajnom kľúči (secret), ktorý pozná len
 *   server a telefón.
 *
 * KONCEPT — HMAC-SHA1:
 *   Hash-based Message Authentication Code so SHA1 hashom.
 *   Vstup: tajný kľúč + aktuálny čas (zaokrúhlený na 30s intervaly)
 *   Výstup: 20-bajtový hash, z ktorého sa extrahuje 6-ciferný kód
 *
 * KONCEPT — Base32:
 *   Kódovanie binárnych dát do 32-znakového alfabetu (A-Z + 2-7).
 *   Google Authenticator vyžaduje secret v Base32 formáte.
 */
class TOTP {

    /**
     * Generovanie náhodného Base32 tajného kľúča (secret)
     * Tento kľúč sa uloží do DB a zároveň sa zobrazí používateľovi ako QR kód
     *
     * @return string — 32-znakový Base32 reťazec (160 bitov entropie)
     */
    public static function generateSecret(): string {
        // Base32 abeceda — 32 znakov (A-Z + 2-7)
        $chars  = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $secret = '';
        for ($i = 0; $i < 32; $i++) {
            // random_int() — kryptograficky bezpečný generátor náhodných čísiel
            // (bezpečnejší ako rand() alebo mt_rand())
            $secret .= $chars[random_int(0, 31)];
        }
        return $secret; // Napr. "JBSWY3DPEHPK3PXP..."
    }

    /**
     * Dekódovanie Base32 reťazca na binárne dáta
     * Potrebné pre HMAC-SHA1 výpočet (vyžaduje binárny kľúč)
     *
     * @param string $b32 — Base32 kódovaný reťazec
     * @return string — binárne dáta (raw bytes)
     */
    private static function base32Decode(string $b32): string {
        $chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        // Prevedieme na veľké písmená a odstránime whitespace
        $b32   = strtoupper(preg_replace('/\s/', '', $b32));
        $bits  = ''; // Binárna reprezentácia ako string '0' a '1'

        // Každý Base32 znak → 5 bitov
        foreach (str_split($b32) as $c) {
            $v = strpos($chars, $c);         // Nájdeme pozíciu znaku (0-31)
            if ($v === false) continue;       // Neplatný znak → preskočíme
            // decbin() — konvertuje číslo na binárny reťazec
            // str_pad() — doplní nulami zľava na 5 znakov
            $bits .= str_pad(decbin($v), 5, '0', STR_PAD_LEFT);
        }

        // Konverzia bitového reťazca na bajty (8 bitov = 1 bajt)
        $bytes = '';
        foreach (str_split($bits, 8) as $chunk) {
            if (strlen($chunk) === 8) {
                // bindec() — binárny reťazec → číslo, chr() — číslo → ASCII znak
                $bytes .= chr(bindec($chunk));
            }
        }
        return $bytes; // Raw binárne dáta
    }

    /**
     * Výpočet TOTP kódu pre daný čas (alebo aktuálny čas)
     * Toto je jadro algoritmu RFC 6238
     *
     * @param string   $secret    — Base32 tajný kľúč
     * @param int|null $timeSlice — časový úsek (null = aktuálny)
     * @return string — 6-ciferný kód (napr. "482931")
     */
    public static function getCode(string $secret, ?int $timeSlice = null): string {
        if ($timeSlice === null) {
            // Aktuálny čas / 30 sekúnd = číslo 30s intervalu
            // floor() zaokrúhli nadol → rovnaký výsledok počas celých 30s
            $timeSlice = (int)floor(time() / 30);
        }

        // Dekódujeme Base32 secret na binárny kľúč
        $key  = self::base32Decode($secret);

        // Zabalíme timeSlice do 8-bajtového big-endian tvaru
        // pack('N*', ...) — unsigned 32-bit big-endian
        $msg  = pack('N*', 0) . pack('N*', $timeSlice);

        // HMAC-SHA1: hash_hmac(algoritmus, správa, kľúč, raw_output=true)
        // Výsledok je 20-bajtový binárny hash
        $hash = hash_hmac('sha1', $msg, $key, true);

        // Dynamic truncation — vyberieme 4 bajty z hashu
        // Posledné 4 bity posledného bajtu = offset (0-15)
        $offset = ord($hash[19]) & 0xF;

        // Extrahujeme 4 bajty od offsetu a zostavíme 31-bitové číslo
        $code = (
            ((ord($hash[$offset])     & 0x7F) << 24) |  // 7 bitov (bez sign bitu)
            ((ord($hash[$offset + 1]) & 0xFF) << 16) |  // 8 bitov
            ((ord($hash[$offset + 2]) & 0xFF) << 8)  |  // 8 bitov
            ( ord($hash[$offset + 3]) & 0xFF)            // 8 bitov
        ) % 1000000; // Modulo 10^6 → 6-ciferný kód

        // Doplníme nulami zľava na presne 6 číslic (napr. 7 → "000007")
        return str_pad((string)$code, 6, '0', STR_PAD_LEFT);
    }

    /**
     * Overenie TOTP kódu zadaného používateľom
     * Kontroluje nielen aktuálny interval, ale aj predchádzajúci a nasledujúci
     * (window) — kompenzuje nesynchronizované hodiny na telefóne
     *
     * @param string $secret — Base32 tajný kľúč z DB
     * @param string $code   — 6-ciferný kód od používateľa
     * @param int    $window — tolerancia (1 = ±30 sekúnd)
     * @return bool — true ak kód je platný
     */
    public static function verify(string $secret, string $code, int $window = 1): bool {
        $timeSlice = (int)floor(time() / 30); // Aktuálny 30s interval

        // Skontrolujeme interval -1, 0, +1 (celkom 90 sekúnd tolerancia)
        for ($i = -$window; $i <= $window; $i++) {
            if (self::getCode($secret, $timeSlice + $i) === $code) {
                return true; // Kód sa zhoduje → overenie úspešné
            }
        }
        return false; // Žiadna zhoda → nesprávny kód
    }

    /**
     * Generovanie URL pre QR kód
     * Používateľ naskenuje QR kód v Google Authenticator → secret sa prenesie
     *
     * KONCEPT — otpauth:// URI:
     *   Štandardný formát pre prenos TOTP konfigurácie:
     *   otpauth://totp/LABEL?secret=SECRET&issuer=ISSUER
     *
     * @param string $secret — Base32 tajný kľúč
     * @param string $email  — email používateľa (zobrazí sa v aplikácii)
     * @param string $issuer — názov služby (zobrazí sa v aplikácii)
     * @return string — URL na externý API server, ktorý vráti PNG obrázok QR kódu
     */
    public static function getQRCodeURL(string $secret, string $email, string $issuer = 'Olympionici SR'): string {
        // rawurlencode() — zakóduje špeciálne znaky pre URL (%20 namiesto medzery)
        $label = rawurlencode($issuer . ':' . $email);
        // otpauth:// URI podľa štandardu pre TOTP aplikácie
        $data  = "otpauth://totp/{$label}?secret={$secret}&issuer=" . rawurlencode($issuer);
        // Použijeme externé API na generovanie QR kódu (PNG obrázok 220×220px)
        return 'https://api.qrserver.com/v1/create-qr-code/?data=' . rawurlencode($data) . '&size=220x220';
    }
}

// ==========================================================================
// GOOGLE OAUTH2 KONŠTANTY [BOD 5]
// ==========================================================================
/**
 * KONCEPT — OAuth2:
 *   Protokol pre bezpečné prihlásenie cez tretiu stranu (Google).
 *   Používateľ sa prihlási na Google stránke, Google vráti autorizačný kód,
 *   server ho vymení za access token a získa údaje používateľa.
 *
 * KONCEPT — define() vs $variable:
 *   define() vytvorí konštantu — nemožno ju zmeniť ani prepísať.
 *   Konštanty sú globálne dostupné bez $ prefixu.
 *
 * KONCEPT — getenv():
 *   Čítanie environment premenných nastavených v docker-compose.yml.
 *   ?: (null coalescing-like) — ak getenv vráti false/empty, použije sa fallback.
 */
define('GOOGLE_CLIENT_ID',     ''); // Client ID z Google Cloud Console
define('GOOGLE_CLIENT_SECRET', '');                                       // Client Secret

// Auto-detekcia redirect URI: Docker (localhost:8080) vs VPS (node69)
if (str_starts_with($_SERVER['SCRIPT_NAME'] ?? '/', '/zadanie2/')) {
    define('GOOGLE_REDIRECT_URI', '');
} else {
    define('GOOGLE_REDIRECT_URI', '');
}