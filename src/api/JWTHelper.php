<?php
/**
 * ==========================================================================
 * api/JWTHelper.php — JSON Web Token pomocná trieda  **[2.8 BONUS]**
 * ==========================================================================
 *
 * ČO JE JWT (JSON Web Token)?
 *   JWT je ako "preukaz totožnosti" pre API. Keď sa používateľ prihlási
 *   (POST /auth/login), server mu vygeneruje token — dlhý reťazec znakov.
 *   Pri každej ďalšej požiadavke klient pošle tento token v hlavičke
 *   "Authorization: Bearer <token>" a server vie, kto to je.
 *
 *   Token má 3 časti oddelené bodkou: HEADER.PAYLOAD.PODPIS
 *   - HEADER:  hovorí aký algoritmus sa používa (HS256)
 *   - PAYLOAD: obsahuje dáta (user_id, email, čas expirácie)
 *   - PODPIS:  kryptografický hash — server vie overiť, že token nebol zmenený
 *
 *   Výhoda oproti sessions: server nemusí nič ukladať — všetko je v tokene.
 *   Stačí overiť podpis tajným kľúčom.
 *
 * PREČO NIE EXTERNÁ KNIŽNICA?
 *   Zadanie požaduje vlastnú implementáciu. JWT je jednoduchý štandard —
 *   stačí base64 kódovanie + HMAC-SHA256 hash, čo PHP vie natívne.
 *
 * ÚČEL:
 *   Vytvára a overuje JWT tokeny pre autentifikáciu API požiadaviek.
 *   Implementácia bez externých knižníc — len pomocou natívnych PHP funkcií.
 *
 * ZODPOVEDÁ ZA BODY:
 *   (8) BONUS — Autentifikácia všetkých API požiadaviek pomocou JWT tokenu
 *
 * KONCEPT — JWT (JSON Web Token):
 *   JWT je štandard (RFC 7519) pre bezpečný prenos informácií medzi stranami.
 *   Skladá sa z 3 častí oddelených bodkou:
 *   1. HEADER  — typ tokenu a algoritmus ({"alg":"HS256","typ":"JWT"})
 *   2. PAYLOAD — dáta (claims): user_id, email, exp (expirácia)
 *   3. SIGNATURE — podpis = HMAC-SHA256(header.payload, secret_key)
 *
 *   Token: xxxxx.yyyyy.zzzzz (Base64URL kódovaný)
 *
 * KONCEPT — HMAC-SHA256:
 *   Kryptografický hash s tajným kľúčom. Bez znalosti kľúča nie je
 *   možné vytvoriť platný podpis → server vie overiť autenticitu tokenu.
 *
 * KONCEPT — Base64URL vs Base64:
 *   Base64URL nahradí + za -, / za _ a odstraňuje = padding.
 *   Je bezpečný pre URL a HTTP hlavičky (žiadne špeciálne znaky).
 *
 * KONCEPT — Expirácia (exp claim):
 *   Token má obmedzenú platnosť (napr. 1 hodina). Po uplynutí server
 *   token odmietne → používateľ sa musí znova prihlásiť. Toto chráni
 *   pred zneužitím ukradnutého tokenu.
 *
 * KONCEPT — Bearer Token:
 *   Štandardný spôsob posielania JWT v HTTP hlavičke:
 *   Authorization: Bearer <token>
 *   Server extrahuje token z hlavičky a overí ho.
 */
class JWTHelper {

    /**
     * Tajný kľúč pre HMAC-SHA256 podpis.
     * V produkcii by bol v environment premennej alebo konfigurácii.
     * DÔLEŽITÉ: Tento kľúč musí zostať tajný — ak ho útočník pozná,
     * môže vytvárať platné tokeny.
     */
    private static string $secretKey = 'olympionici-sr-jwt-secret-2025-webte2';

    /** Platnosť tokenu v sekundách (1 hodina = 3600 sekúnd) */
    private static int $ttl = 3600;

    /**
     * Base64URL kódovanie — bezpečné pre URL a HTTP hlavičky
     *
     * KONCEPT — strtr() (string translate):
     *   Nahradí znaky v reťazci podľa mapovania:
     *   + → -, / → _ (Base64 → Base64URL konverzia)
     *
     * @param string $data — binárne dáta na kódovanie
     * @return string — Base64URL kódovaný reťazec
     */
    private static function base64UrlEncode(string $data): string {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /**
     * Base64URL dekódovanie — opačná operácia
     *
     * @param string $data — Base64URL kódovaný reťazec
     * @return string — dekódované binárne dáta
     */
    private static function base64UrlDecode(string $data): string {
        // Doplníme padding (=) na násobok 4 znakov
        $pad = 4 - (strlen($data) % 4);
        if ($pad !== 4) {
            $data .= str_repeat('=', $pad);
        }
        return base64_decode(strtr($data, '-_', '+/'));
    }

    /**
     * Vytvorí nový JWT token pre daného používateľa
     *
     * @param int    $userId — ID používateľa z DB
     * @param string $email  — email používateľa
     * @return string — kompletný JWT token (header.payload.signature)
     */
    public static function encode(int $userId, string $email): string {
        // 1. HEADER — typ tokenu a algoritmus
        $header = self::base64UrlEncode(json_encode([
            'alg' => 'HS256',  // Algoritmus: HMAC-SHA256
            'typ' => 'JWT',    // Typ tokenu
        ]));

        // 2. PAYLOAD — dáta (claims)
        $payload = self::base64UrlEncode(json_encode([
            'sub'   => $userId,              // Subject — ID používateľa
            'email' => $email,               // Email používateľa
            'iat'   => time(),               // Issued At — čas vytvorenia
            'exp'   => time() + self::$ttl,  // Expiration — čas expirácie
        ]));

        // 3. SIGNATURE — HMAC-SHA256 podpis header + payload
        $signature = self::base64UrlEncode(
            hash_hmac('sha256', "$header.$payload", self::$secretKey, true)
        );

        // Spojíme 3 časti bodkou
        return "$header.$payload.$signature";
    }

    /**
     * Overí a dekóduje JWT token
     *
     * @param string $token — JWT token na overenie
     * @return array|null — payload dáta ak je token platný, null ak nie
     */
    public static function decode(string $token): ?array {
        // Token musí mať presne 3 časti oddelené bodkou
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return null;
        }

        [$header, $payload, $signature] = $parts;

        // Overíme podpis — prepočítame a porovnáme s dodaným podpisom
        $expectedSig = self::base64UrlEncode(
            hash_hmac('sha256', "$header.$payload", self::$secretKey, true)
        );

        // hash_equals() — konštantný čas porovnania (ochrana proti timing attack)
        if (!hash_equals($expectedSig, $signature)) {
            return null; // Neplatný podpis → token bol zmenený
        }

        // Dekódujeme payload
        $data = json_decode(self::base64UrlDecode($payload), true);
        if (!$data) {
            return null;
        }

        // Overíme expiráciu
        if (isset($data['exp']) && $data['exp'] < time()) {
            return null; // Token expiroval
        }

        return $data; // Token je platný → vrátime payload
    }

    /**
     * Extrahuje JWT token z HTTP hlavičky Authorization
     *
     * KONCEPT — getallheaders():
     *   PHP funkcia, ktorá vráti VŠETKY HTTP hlavičky ako asociatívne pole.
     *   Hľadáme hlavičku "Authorization: Bearer <token>".
     *
     * @return string|null — JWT token alebo null ak hlavička chýba
     */
    public static function fromRequest(): ?string {
        // Pokúsime sa získať Authorization hlavičku
        $headers = getallheaders();

        // Hľadáme case-insensitive (niektoré servery menia veľkosť písmen)
        $authHeader = null;
        foreach ($headers as $key => $value) {
            if (strtolower($key) === 'authorization') {
                $authHeader = $value;
                break;
            }
        }

        if (!$authHeader) {
            return null;
        }

        // Extrahujeme token za "Bearer "
        if (str_starts_with($authHeader, 'Bearer ')) {
            return substr($authHeader, 7);
        }

        return null;
    }

    /**
     * Overí JWT z aktuálnej požiadavky a vráti payload.
     * Ak token chýba alebo je neplatný, vráti 401 JSON chybu.
     *
     * @return array — payload dáta (sub, email, iat, exp)
     */
    public static function requireAuth(): array {
        $token = self::fromRequest();
        if (!$token) {
            Response::json(['error' => 'Missing Authorization header. Use: Bearer <token>'], 401);
        }

        $payload = self::decode($token);
        if (!$payload) {
            Response::json(['error' => 'Invalid or expired JWT token'], 401);
        }

        return $payload;
    }
}
