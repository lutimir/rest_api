<?php
/**
 * ==========================================================================
 * api/Router.php — Jednoduchý PHP router pre REST API  **[2.1]**
 * ==========================================================================
 *
 * ČO JE ROUTER?
 *   Router je ako telefónna ústredňa. Keď príde požiadavka na server
 *   (napr. GET /api/athletes/42), router sa pozrie do svojho zoznamu
 *   a podľa URL + HTTP metódy rozhodne, ktorú funkciu zavolať.
 *
 *   Bez routera by sme museli mať samostatný PHP súbor pre každý
 *   endpoint (athletes.php, athletes_detail.php, athletes_delete.php...).
 *   S routerom máme jeden vstupný bod (index.php) a elegantné mapovanie.
 *
 *   Príklad: GET /api/athletes/{id} → zavolá AthleteController::show(id)
 *
 * AKO FUNGUJE MATCHING?
 *   Route "/athletes/{id}" sa prevedie na regex "/athletes/([^/]+)".
 *   Ak URL sedí (napr. /athletes/42), číslo 42 sa "zachytí" a pošle
 *   ako parameter do funkcie show(42).
 *
 * ÚČEL:
 *   Implementuje Front Controller pattern — všetky API požiadavky
 *   smerujú na api/index.php, ktorý využíva tento Router na
 *   mapovanie URL ciest a HTTP metód na metódy controllerov.
 *
 * ZODPOVEDÁ ZA BODY:
 *   (1) — REST API routovanie (GET, POST, PUT, DELETE)
 *   (3) — Vrátenie 404 ak route neexistuje
 *
 * KONCEPT — Front Controller Pattern:
 *   Všetky požiadavky prechádzajú jedným vstupným bodom (index.php).
 *   Router rozhodne, ktorý controller a metódu zavolať.
 *   Rovnaký princíp používajú frameworky ako Laravel, Symfony.
 *
 * KONCEPT — preg_replace() pre dynamické parametre:
 *   Route "/athletes/{id}" sa konvertuje na regex "([^/]+)"
 *   aby zachytila ľubovoľný segment URL (napr. "42").
 *   Zachytené hodnoty sa odovzdajú ako argumenty controlleru.
 *
 * KONCEPT — call_user_func_array():
 *   PHP funkcia na dynamické volanie metódy s poľom argumentov.
 *   call_user_func_array([$controller, 'show'], [42])
 *   je ekvivalent $controller->show(42).
 *
 * KONCEPT — parse_url(... PHP_URL_PATH):
 *   Extrahuje len path časť z URL (bez query stringu).
 *   "/api/athletes?year=2024" → "/api/athletes"
 *
 * KONCEPT — $_SERVER['REQUEST_METHOD']:
 *   HTTP metóda aktuálnej požiadavky: GET, POST, PUT, DELETE.
 *   REST API využíva rôzne metódy na rôzne operácie (CRUD).
 */
class Router {

    /**
     * @var array $routes — pole definovaných routes
     * Každý prvok: ['method' => 'GET', 'route' => '/athletes', 'handler' => [Class, 'method']]
     */
    private $routes = [];

    /**
     * @var string $basePath — prefix URL, ktorý router odfiltruje
     * Napr. '/api' alebo '/zadanie1/api'
     */
    private $basePath = '';

    /**
     * Nastaví base path (prefix) pre router.
     * Tento prefix sa odsekne z URL pred porovnávaním s routes.
     *
     * @param string $basePath — prefix (napr. '/api')
     */
    public function setBasePath(string $basePath): void {
        $this->basePath = rtrim($basePath, '/');
    }

    /**
     * Zaregistruje novú route v internom poli.
     *
     * @param string $method  — HTTP metóda (GET, POST, PUT, DELETE)
     * @param string $route   — URL vzor (napr. '/athletes/{id}')
     * @param array  $handler — [ClassName::class, 'methodName']
     */
    public function add(string $method, string $route, array $handler): void {
        $this->routes[] = [
            'method'  => $method,
            'route'   => $route,
            'handler' => $handler,
        ];
    }

    /** Skratka pre GET route  **[2.1]** */
    public function get(string $route, array $handler): void {
        $this->add('GET', $route, $handler);
    }

    /** Skratka pre POST route  **[2.1]** */
    public function post(string $route, array $handler): void {
        $this->add('POST', $route, $handler);
    }

    /** Skratka pre PUT route  **[2.1]** */
    public function put(string $route, array $handler): void {
        $this->add('PUT', $route, $handler);
    }

    /** Skratka pre DELETE route  **[2.1]** */
    public function delete(string $route, array $handler): void {
        $this->add('DELETE', $route, $handler);
    }

    /**
     * Spustí router — porovná aktuálnu URL s definovanými routes
     * a zavolá príslušný controller. Ak nenájde zhodu → 404.
     *
     * LOGIKA:
     *   1. Zistíme HTTP metódu a URL path
     *   2. Odrežeme basePath prefix z URL
     *   3. Pre každú route: ak metóda nesedí → skip
     *   4. Konvertujeme route vzor na regex ({id} → ([^/]+))
     *   5. Ak regex matchne URL → zachytíme parametre → zavoláme controller
     *   6. Ak žiadna route nematchne → 404 JSON odpoveď
     */
    public function run(): void {
        // Zistíme HTTP metódu (GET, POST, PUT, DELETE)
        $method = $_SERVER['REQUEST_METHOD'];

        // Extrahujeme path z URL (bez query stringu)
        $uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

        // Odrežeme base path prefix (napr. '/api' alebo '/zadanie1/api')
        if ($this->basePath && str_starts_with($uri, $this->basePath)) {
            $uri = substr($uri, strlen($this->basePath));
        }

        // Zabezpečíme, že URI začína lomkou
        if ($uri === '' || $uri === false) {
            $uri = '/';
        }

        // Odstránime trailing lomku (okrem root)
        $uri = $uri !== '/' ? rtrim($uri, '/') : $uri;

        // Iterujeme cez všetky definované routes
        foreach ($this->routes as $route) {
            // Ak HTTP metóda nesedí → preskočíme
            if ($route['method'] !== $method) {
                continue;
            }

            // Konvertujeme route vzor na regex
            // {id} → ([^/]+)  — zachytí ľubovoľný segment bez lomky
            $pattern = preg_replace('#\{[a-zA-Z]+\}#', '([^/]+)', $route['route']);
            $pattern = '#^' . $pattern . '$#';

            // Testujeme regex proti aktuálnej URL
            if (preg_match($pattern, $uri, $matches)) {
                // Odstránime celý match (index 0), ponecháme len skupiny
                array_shift($matches);

                // Rozbalíme handler: [ClassName, 'methodName']
                [$class, $function] = $route['handler'];

                // Vytvoríme inštanciu controlleru
                $controller = new $class();

                // Zavoláme metódu s parametrami z URL
                call_user_func_array([$controller, $function], $matches);
                return;
            }
        }

        // Žiadna route nematchla → 404 Not Found  **[2.3]**
        Response::json(['error' => 'Endpoint not found'], 404);
    }
}
