<?php
/**
 * ==========================================================================
 * api/controllers/AuthController.php — Autentifikácia pre API  **[2.8 BONUS]**
 * ==========================================================================
 *
 * ČO ROBÍ AUTENTIFIKAČNÝ CONTROLLER?
 *   Tento controller má 2 endpointy pre prihlásenie:
 *
 *   1. POST /auth/login — klasické prihlásenie (email + heslo)
 *      Klient pošle JSON: {"email": "...", "password": "..."}
 *      Server overí heslo cez password_verify (bcrypt hash)
 *      Ak je správne → vráti JWT token
 *      Ak nie → vráti 401 (Unauthorized)
 *
 *   2. GET /auth/session-token — prihlásenie cez existujúcu session
 *      Ak je používateľ už prihlásený v prehliadači (cez login.php),
 *      má PHP session cookie. Tento endpoint vydá JWT token na základe
 *      tejto session — nemusí znova zadávať heslo.
 *
 * AKO SA JWT POTOM POUŽÍVA?
 *   Po získaní tokenu ho klient posiela v KAŽDEJ API požiadavke
 *   v hlavičke: Authorization: Bearer eyJhbG...
 *   Endpointy, ktoré menia dáta (POST, PUT, DELETE) vyžadujú tento token.
 *
 * ÚČEL:
 *   Endpoint POST /auth/login pre získanie JWT tokenu.
 *   Používateľ pošle email + heslo, dostane späť JWT token.
 *
 * ZODPOVEDÁ ZA BODY:
 *   (8) BONUS — Autentifikácia API požiadaviek pomocou JWT tokenu
 *
 * KONCEPT — JWT Workflow:
 *   1. POST /auth/login s email + password → server vráti JWT token
 *   2. Klient uloží token (localStorage, premenná...)
 *   3. Pri každom API požiadavku pošle: Authorization: Bearer <token>
 *   4. Server overí podpis a expiráciu tokenu
 *
 * KONCEPT — Bezstavová autentifikácia (Stateless):
 *   Na rozdiel od session-based auth, JWT nepotrebuje stav na serveri.
 *   Token obsahuje všetky potrebné informácie (user_id, exp...).
 *   Server len overí podpis — nemusí hľadať session v DB/pamäti.
 */

require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../Response.php';
require_once __DIR__ . '/../JWTHelper.php';

class AuthController {

    /** @var PDO $pdo — pripojenie k databáze */
    private PDO $pdo;

    public function __construct() {
        global $hostname, $database, $username, $password;
        $pdo = connectDatabase($hostname, $database, $username, $password);
        if (!$pdo) {
            Response::json(['error' => 'Database connection failed'], 500);
        }
        $this->pdo = $pdo;
    }

    /**
     * POST /auth/login — Prihlásenie a získanie JWT tokenu  **[2.8]**
     *
     * Telo požiadavky (JSON):
     * { "email": "user@example.com", "password": "heslo123" }
     *
     * Odpoveď (200):
     * { "token": "eyJhbG...", "expires_in": 3600, "user": { ... } }
     *
     * Chyba (401):
     * { "error": "Nesprávne prihlasovacie údaje" }
     */
    public function login(): void {
        $data = json_decode(file_get_contents('php://input'), true);

        // Validácia vstupov  **[2.3, 2.6]**
        if (!$data || empty($data['email']) || empty($data['password'])) {
            Response::json(['error' => 'Povinné polia: email, password'], 400);
        }

        // Hľadáme používateľa podľa emailu
        $stmt = $this->pdo->prepare("
            SELECT id, first_name, last_name, email, password_hash
            FROM users WHERE email = :email LIMIT 1
        ");
        $stmt->execute([':email' => trim($data['email'])]);
        $user = $stmt->fetch();

        // Overíme heslo cez password_verify (bcrypt)
        if (!$user || !password_verify($data['password'], $user['password_hash'])) {
            Response::json(['error' => 'Nesprávne prihlasovacie údaje'], 401);
        }

        // Vygenerujeme JWT token  **[2.8]**
        $token = JWTHelper::encode($user['id'], $user['email']);

        Response::json([
            'token'      => $token,
            'expires_in' => 3600,
            'user' => [
                'id'         => $user['id'],
                'first_name' => $user['first_name'],
                'last_name'  => $user['last_name'],
                'email'      => $user['email'],
            ],
        ]);
    }

    /**
     * GET /auth/session-token — Vydá JWT token na základe aktívnej PHP session.
     * Používateľ nemusí znova zadávať heslo — je už overený session cookie.
     */
    public function sessionToken(): void {
        // Spustíme session ak ešte nebeží
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        if (empty($_SESSION['user_id'])) {
            Response::json(['error' => 'Nie ste prihlásený'], 401);
        }

        $userId = (int)$_SESSION['user_id'];
        $email  = $_SESSION['user_email'] ?? '';

        // Ak nemáme email v session, načítame z DB
        if (empty($email)) {
            $stmt = $this->pdo->prepare("SELECT email FROM users WHERE id = :id LIMIT 1");
            $stmt->execute([':id' => $userId]);
            $row   = $stmt->fetch();
            $email = $row['email'] ?? '';
        }

        $token = JWTHelper::encode($userId, $email);

        Response::json([
            'token'      => $token,
            'expires_in' => 3600,
        ]);
    }
}
