/**
 * ==========================================================================
 * validation.js — Frontend validácia všetkých formulárov [BOD 5]
 * ==========================================================================
 *
 * ÚČEL:
 *   Klientská (frontend) validácia formulárov PRED odoslaním na server.
 *   Poskytuje okamžitú spätnú väzbu bez čakania na odpoveď servera.
 *
 * ZODPOVEDÁ ZA BODY:
 *   (5) — „Validácia vstupov na strane klienta" (JavaScript)
 *   (10) — UX vylepšenia (vizuálna spätná väzba)
 *
 * POZNÁMKA:
 *   Frontend validácia je len UX vylepšenie — NIE bezpečnostné opatrenie!
 *   Server (PHP) VŽDY validuje znova, lebo JS sa dá obísť (DevTools, cURL...).
 *
 * KONCEPT — 'use strict':
 *   Zapne prísny režim JS → zabraňuje bežným chybám:
 *   - Nedeklarované premenné vyhodia chybu
 *   - Duplicitné parametre sú zakázané
 *   - 'this' v globálnom scope je undefined (nie window)
 *
 * KONCEPT — document.getElementById():
 *   Nájde DOM element podľa jeho HTML id atribútu.
 *   Vráti Element objekt alebo null (ak element neexistuje).
 *
 * KONCEPT — addEventListener('submit', callback):
 *   Zaregistruje callback funkciu, ktorá sa zavolá pri odoslaní formulára.
 *   e.preventDefault() v callbacku zabráni skutočnému odoslaniu (ak validácia zlyhá).
 *
 * KONCEPT — classList.add() / classList.remove():
 *   Pridáva/odoberá CSS triedy z DOM elementu.
 *   Bootstrap triedy 'is-valid' a 'is-invalid' menia vizuálny štýl inputov.
 */
'use strict';

/* ═══════════════════════════════════════════════════════════════════════════
   POMOCNÉ FUNKCIE (Helpers)
   ═══════════════════════════════════════════════════════════════════════════ */

/**
 * showError() — Zobrazí chybovú správu pod input elementom
 *
 * KONCEPT — Bootstrap validačné triedy:
 *   'is-invalid' — červený border + zobrazí .invalid-feedback element
 *   'is-valid'   — zelený border + zobrazí .valid-feedback element
 *
 * KONCEPT — insertAdjacentElement():
 *   Vloží nový DOM element na špecifickú pozíciu relatívne k elementu.
 *   'afterend' — hneď za uzatváracím tagom elementu.
 *
 * @param {HTMLElement} input   - Input element (napr. <input id="email">)
 * @param {string}      message - Chybová správa na zobrazenie
 */
function showError(input, message) {
    input.classList.remove('is-valid');   // Odoberieme zelenú triedu
    input.classList.add('is-invalid');    // Pridáme červenú triedu

    // Hľadáme existujúci .invalid-feedback element v rodičovi
    let fb = input.parentElement.querySelector('.invalid-feedback');
    if (!fb) {
        // Ak neexistuje, vytvoríme nový <div class="invalid-feedback">
        fb = document.createElement('div');  // Vytvoríme DOM element
        fb.className = 'invalid-feedback';   // Nastavíme CSS triedu
        input.insertAdjacentElement('afterend', fb); // Vložíme za input
    }
    fb.textContent = message; // Nastavíme text chyby (bezpečné — neinterpretuje HTML)
}

/**
 * showValid() — Označí input ako validný (zelený border)
 *
 * @param {HTMLElement} input - Input element na označenie
 */
function showValid(input) {
    input.classList.remove('is-invalid'); // Odoberieme červenú
    input.classList.add('is-valid');      // Pridáme zelenú

    // Vyčistíme prípadnú starú chybovú správu
    const fb = input.parentElement.querySelector('.invalid-feedback');
    if (fb) fb.textContent = '';
}

/**
 * isValidEmail() — Overí formát emailovej adresy pomocou regex
 *
 * KONCEPT — Regular Expression (Regex):
 *   /pattern/.test(string) — vráti true/false
 *   ^[^\s@]+ — začiatok: 1+ znakov (nie medzera, nie @)
 *   @[^\s@]+ — potom @, potom 1+ znakov
 *   \.[^\s@]+$ — potom bodka, potom 1+ znakov do konca
 *
 * @param  {string}  v - Emailový reťazec na overenie
 * @return {boolean}   - true ak má platný formát
 */
function isValidEmail(v) {
    return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v);
}

/**
 * validateRequired() — Overí či povinné pole nie je prázdne
 *
 * KONCEPT — trim():
 *   Odstráni medzery na začiatku a konci reťazca.
 *   " Janko " → "Janko"
 *
 * @param  {HTMLElement} input - Input element
 * @param  {string}      label - Názov poľa pre chybovú správu
 * @return {boolean}           - true ak je vyplnené
 */
function validateRequired(input, label) {
    if (!input.value.trim()) {           // Ak je prázdne po trim()
        showError(input, label + ' je povinné.');
        return false;
    }
    showValid(input);                    // OK — zelená
    return true;
}

/* ═══════════════════════════════════════════════════════════════════════════
   FORMULÁR: LOGIN (login.php) [BOD 5]
   ═══════════════════════════════════════════════════════════════════════════ */
/**
 * Validácia prihlasovacieho formulára:
 *   - Email: povinný + platný formát
 *   - Heslo: povinné
 */
const loginForm = document.getElementById('loginForm');
if (loginForm) {
    loginForm.addEventListener('submit', function (e) {
        let ok = true; // Flag — ak čokoľvek zlyhá, nastavíme na false

        // Nájdeme inputy podľa ID
        const email    = document.getElementById('login_email');
        const password = document.getElementById('login_password');

        // Najprv len overíme (bez zelenej) — červenú zobrazíme okamžite
        if (!email.value.trim()) {
            showError(email, 'Email je povinný.'); ok = false;
        } else if (!isValidEmail(email.value.trim())) {
            showError(email, 'Zadajte platný email.'); ok = false;
        } else {
            email.classList.remove('is-invalid');
        }

        if (!password.value) {
            showError(password, 'Heslo je povinné.'); ok = false;
        } else {
            password.classList.remove('is-invalid');
        }

        // Zelená len ak celý formulár prešiel
        if (ok) {
            showValid(email);
            showValid(password);
        }

        // Ak validácia zlyhala → zastavíme odoslanie formulára
        if (!ok) e.preventDefault();
    });
}

/* ═══════════════════════════════════════════════════════════════════════════
   FORMULÁR: REGISTRÁCIA (register.php) [BOD 5]
   ═══════════════════════════════════════════════════════════════════════════ */
/**
 * Validácia registračného formulára:
 *   - Meno, Priezvisko: povinné
 *   - Email: povinný + platný formát
 *   - Heslo: povinné + min. 8 znakov
 *   - Potvrdenie hesla: povinné + musí sa zhodovať
 */
const registerForm = document.getElementById('registerForm');
if (registerForm) {
    // Live indikátor zhody hesiel (pri písaní do druhého poľa)
    const pw2 = document.getElementById('reg_password2');
    if (pw2) {
        /**
         * KONCEPT — 'input' event:
         *   Spustí sa pri KAŽDEJ zmene hodnoty inputu (po každom stlačení kláves).
         *   Na rozdiel od 'change', ktorý sa spustí až pri opustení poľa.
         */
        pw2.addEventListener('input', function () {
            const pw1 = document.getElementById('reg_password');
            if (pw2.value && pw1.value !== pw2.value) {
                showError(pw2, 'Heslá sa nezhodujú.');  // Nesúhlas → červená
            } else if (pw2.value) {
                showValid(pw2);                          // Súhlas → zelená
            }
        });
    }

    // Validácia pri odoslaní formulára
    registerForm.addEventListener('submit', function (e) {
        let ok = true;

        // Nájdeme všetky inputy
        const fn  = document.getElementById('reg_first_name');
        const ln  = document.getElementById('reg_last_name');
        const em  = document.getElementById('reg_email');
        const pw  = document.getElementById('reg_password');
        const pw2 = document.getElementById('reg_password2');

        // Validácia bez zelenej — len červená pri chybe
        if (!fn.value.trim()) {
            showError(fn, 'Meno je povinné.'); ok = false;
        } else { fn.classList.remove('is-invalid'); }

        if (!ln.value.trim()) {
            showError(ln, 'Priezvisko je povinné.'); ok = false;
        } else { ln.classList.remove('is-invalid'); }

        if (!em.value.trim()) {
            showError(em, 'Email je povinný.'); ok = false;
        } else if (!isValidEmail(em.value.trim())) {
            showError(em, 'Zadajte platný email.'); ok = false;
        } else { em.classList.remove('is-invalid'); }

        if (!pw.value) {
            showError(pw, 'Heslo je povinné.'); ok = false;
        } else if (pw.value.length < 8) {
            showError(pw, 'Heslo musí mať aspoň 8 znakov.'); ok = false;
        } else { pw.classList.remove('is-invalid'); }

        if (!pw2.value) {
            showError(pw2, 'Zopakujte heslo.'); ok = false;
        } else if (pw.value !== pw2.value) {
            showError(pw2, 'Heslá sa nezhodujú.'); ok = false;
        } else { pw2.classList.remove('is-invalid'); }

        // Zelená len ak celý formulár prešiel
        if (ok) {
            [fn, ln, em, pw, pw2].forEach(function(inp) { showValid(inp); });
        }

        if (!ok) e.preventDefault(); // Zastavíme odoslanie ak niečo zlyhalo
    });
}

/* ═══════════════════════════════════════════════════════════════════════════
   FORMULÁR: Zmena mena (profile.php) [BOD 5]
   ═══════════════════════════════════════════════════════════════════════════ */
const nameForm = document.getElementById('nameForm');
if (nameForm) {
    nameForm.addEventListener('submit', function (e) {
        let ok = true;
        const fn = document.getElementById('first_name');   // Meno
        const ln = document.getElementById('last_name');    // Priezvisko
        if (!validateRequired(fn, 'Meno'))       ok = false;
        if (!validateRequired(ln, 'Priezvisko')) ok = false;
        if (!ok) e.preventDefault();
    });
}

/* ═══════════════════════════════════════════════════════════════════════════
   FORMULÁR: Zmena hesla (profile.php) [BOD 5]
   ═══════════════════════════════════════════════════════════════════════════ */
const passwordForm = document.getElementById('passwordForm');
if (passwordForm) {
    passwordForm.addEventListener('submit', function (e) {
        let ok = true;
        const cur  = document.getElementById('current_password'); // Aktuálne heslo
        const np   = document.getElementById('new_password');     // Nové heslo
        const np2  = document.getElementById('new_password2');    // Potvrdenie

        // Aktuálne heslo je povinné
        if (!validateRequired(cur, 'Aktuálne heslo')) ok = false;

        // Nové heslo: povinné + min. 8 znakov
        if (!np.value) {
            showError(np, 'Zadajte nové heslo.'); ok = false;
        } else if (np.value.length < 8) {
            showError(np, 'Heslo musí mať aspoň 8 znakov.'); ok = false;
        } else {
            showValid(np);
        }

        // Potvrdenie nového hesla: povinné + zhoda
        if (!np2.value) {
            showError(np2, 'Zopakujte nové heslo.'); ok = false;
        } else if (np.value !== np2.value) {
            showError(np2, 'Heslá sa nezhodujú.'); ok = false;
        } else {
            showValid(np2);
        }

        if (!ok) e.preventDefault();
    });
}

/* ═══════════════════════════════════════════════════════════════════════════
   FORMULÁR: 2FA overenie (2fa_verify.php) [BOD 5, 9]
   ═══════════════════════════════════════════════════════════════════════════ */
/**
 * Validácia TOTP kódu: presne 6 číslic.
 * replace(/\s/g, '') — odstráni medzery (niektorí používatelia kopírujú "123 456")
 */
const totpForm = document.getElementById('totpForm');
if (totpForm) {
    totpForm.addEventListener('submit', function (e) {
        const code    = document.getElementById('totp_code');
        const cleaned = code.value.replace(/\s/g, ''); // Odstránime medzery

        // Regex: presne 6 číslic
        if (!cleaned || !/^\d{6}$/.test(cleaned)) {
            showError(code, 'Zadajte 6-ciferný kód z autentifikátora.');
            e.preventDefault(); // Zastavíme odoslanie
        } else {
            code.value = cleaned; // Prepíšeme vyčistenú hodnotu späť
            showValid(code);
        }
    });
}

/* ═══════════════════════════════════════════════════════════════════════════
   FORMULÁR: 2FA nastavenie (2fa_setup.php) [BOD 5, 9]
   ═══════════════════════════════════════════════════════════════════════════ */
const totpSetupForm = document.getElementById('totpSetupForm');
if (totpSetupForm) {
    totpSetupForm.addEventListener('submit', function (e) {
        const code    = document.getElementById('setup_code');
        const cleaned = code.value.replace(/\s/g, '');

        if (!cleaned || !/^\d{6}$/.test(cleaned)) {
            showError(code, 'Zadajte 6-ciferný kód z autentifikátora.');
            e.preventDefault();
        } else {
            code.value = cleaned;
            showValid(code);
        }
    });
}

/* ═══════════════════════════════════════════════════════════════════════════
   FORMULÁR: Import CSV (import.php) [BOD 5]
   ═══════════════════════════════════════════════════════════════════════════ */
/**
 * Validácia importu:
 *   - Súbor musí byť vybraný
 *   - Prípona musí byť .csv
 *
 * KONCEPT — FileList API:
 *   input.files — FileList objekt s nahranými súbormi
 *   input.files[0] — prvý (a jediný) súbor
 *   .name — pôvodný názov súboru vrátane prípony
 */
const importForm = document.getElementById('importForm');
if (importForm) {
    importForm.addEventListener('submit', function (e) {
        const fileInput = document.getElementById('csv_file');

        // Kontrola: bol vybraný súbor?
        if (!fileInput || !fileInput.files.length) {
            showError(fileInput, 'Vyberte súbor pre import.');
            e.preventDefault();
            return; // Ukončíme callback
        }

        // Kontrola prípony súboru
        var name = fileInput.files[0].name.toLowerCase(); // Prevedieme na malé písmená
        if (!name.endsWith('.csv')) {
            showError(fileInput, 'Povolené sú iba CSV súbory.');
            e.preventDefault();
            return;
        }

        // Všetko OK
        showValid(fileInput);
    });
}
