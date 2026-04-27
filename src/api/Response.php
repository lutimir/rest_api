<?php
/**
 * ==========================================================================
 * api/Response.php — Pomocná trieda pre JSON odpovede API  **[2.3]**
 * ==========================================================================
 *
 * ČO JE RESPONSE HELPER?
 *   Keď API spracuje požiadavku, musí odpovedať klientovi. Táto trieda
 *   to robí jednotne — nastaví HTTP stavový kód (napr. 200 = OK, 404 = nenájdené)
 *   a vráti dáta vo formáte JSON.
 *
 *   Bez tejto triedy by sme v každom controlleri písali:
 *     http_response_code(200);
 *     echo json_encode($data);
 *     exit;
 *   S Response::json($data, 200) je to jednoduchšie a konzistentné.
 *
 * PREČO STATUS KÓDY?
 *   Klient (prehliadač, Hoppscotch, JavaScript) podľa kódu vie,
 *   čo sa stalo:
 *   200 = všetko OK         201 = nový záznam vytvorený
 *   400 = zlý vstup         401 = neprihlásený
 *   404 = záznam neexistuje 500 = chyba servera
 *
 * ÚČEL:
 *   Formátuje a odosiela HTTP JSON odpovede s korektným stavovým kódom.
 *   Každá metóda API controlleru volá Response::json() na vrátenie výsledku.
 *
 * ZODPOVEDÁ ZA BODY:
 *   (3) — Správne HTTP status kódy (200, 201, 400, 401, 404, 409, 500)
 *
 * KONCEPT — http_response_code():
 *   Nastavuje HTTP stavový kód odpovede. Predvolený je 200 (OK).
 *   Rôzne kódy informujú klienta o výsledku:
 *   200 = OK, 201 = Created, 400 = Bad Request,
 *   401 = Unauthorized, 404 = Not Found, 409 = Conflict, 500 = Server Error.
 *
 * KONCEPT — JSON_UNESCAPED_UNICODE:
 *   Zachová slovenské znaky (č, š, ž) v JSON výstupe bez escapovania
 *   na \uXXXX sekvencie. Výsledok je čitateľnejší a menší.
 *
 * KONCEPT — exit:
 *   Po odoslaní JSON odpovede ukončíme skript, aby sa nevykonával
 *   ďalší kód (napr. ďalšie echo alebo HTML výstup).
 */
class Response {

    /**
     * Odošle JSON odpoveď s daným stavovým kódom a ukončí skript.
     *
     * @param mixed $data    — dáta na serializáciu do JSON (pole, objekt, string)
     * @param int   $status  — HTTP stavový kód (predvolene 200)
     */
    public static function json($data, int $status = 200): void {
        http_response_code($status);
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }
}
