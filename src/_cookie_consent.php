<?php
/**
 * ==========================================================================
 * _cookie_consent.php — Cookie consent banner (GDPR) [BOD 10]
 * ==========================================================================
 *
 * ÚČEL:
 *   Zobrazuje banner na spodku stránky informujúci o cookies a osobných údajoch.
 *   Podľa GDPR/ePrivacy musí web pred ukladaním cookies získať súhlas.
 *
 * ZODPOVEDÁ ZA BODY:
 *   (10) — „Cookie consent bar" (GDPR)
 *
 * KONCEPT — Cookies:
 *   Cookie = malý textový súbor uložený v prehliadači.
 *   document.cookie — JS API na čítanie/zápis cookies.
 *   max-age — životnosť cookie v sekundách.
 *   path=/ — cookie platí pre celý web.
 *   SameSite=Lax — ochrana proti CSRF (cookie sa posiela len z rovnakého webu).
 *
 * KONCEPT — Logika zobrazenia:
 *   Banner sa zobrazí LEN ak cookie 'cookie_consent' ešte neexistuje.
 *   Po kliknutí na tlačidlo sa cookie nastaví a banner zmizne.
 *   Súhlas = platí 1 rok, Odmietnutie = platí 7 dní (potom sa znova ukáže).
 *
 * KONCEPT — Prečo _ prefix:
 *   Konvencia: _súbor.php = partial/fragment určený na vloženie cez require.
 *   Nie je to samostatná stránka — nemá vlastný <html>, <head>...
 */
?>
<?php if (!isset($_COOKIE['cookie_consent'])): ?>
<!-- ================================================================== -->
<!-- GDPR Cookie Consent Banner [BOD 10] -->
<!-- Fixne pozicionovaný na spodku stránky (CSS v style.css) -->
<!-- ================================================================== -->
<div id="cookieBanner" role="dialog" aria-live="polite" aria-label="Cookie súhlas">
    <p class="mb-0">
        🍪 Táto stránka ukladá <strong>cookies</strong> a osobné údaje (e-mail, meno) 
        za účelom prihlásenia a vedenia histórie prihlásení. 
        Pokračovaním súhlasíte s ich ukladaním.
    </p>
    <div class="d-flex gap-2 flex-shrink-0">
        <!-- onclick — inline event handler, volá JS funkciu nižšie -->
        <button onclick="acceptCookies()" class="btn btn-warning btn-sm fw-bold">
            Súhlasím
        </button>
        <button onclick="declineCookies()" class="btn btn-outline-light btn-sm">
            Odmietnuť
        </button>
    </div>
</div>

<script>
/**
 * acceptCookies() — Používateľ súhlasí s cookies
 *
 * Nastavíme cookie 'cookie_consent=accepted' na 1 rok (365 dní).
 * document.cookie — reťazec vo formáte "name=value; path=/; max-age=..."
 * Skryjeme banner zmenou display style na 'none'.
 */
function acceptCookies() {
    // 365 * 24 * 3600 = 31 536 000 sekúnd = 1 rok
    document.cookie = 'cookie_consent=accepted; path=/; max-age=' + (365 * 24 * 3600) + '; SameSite=Lax';
    document.getElementById('cookieBanner').style.display = 'none'; // Skryjeme banner
}

/**
 * declineCookies() — Používateľ odmietne cookies
 *
 * Nastavíme cookie na 7 dní — po uplynutí sa banner znova zobrazí.
 * 7 * 24 * 3600 = 604 800 sekúnd = 7 dní
 */
function declineCookies() {
    document.cookie = 'cookie_consent=declined; path=/; max-age=' + (7 * 24 * 3600) + '; SameSite=Lax';
    document.getElementById('cookieBanner').style.display = 'none'; // Skryjeme banner
}
</script>
<?php endif; ?>
