# Olympionici SR — Technická správa (README)

**Odkaz na funkčné riešenie:** https://node69.webte.fei.stuba.sk/zadanie2/

## 1. Popis aplikácie

Webová aplikácia „Olympionici SR" slúži na prezeranie, filtrovanie a správu dát o slovenských olympionikoch. Obsahuje:

- **Verejnú časť**: zoznam olympionikov s DataTables tabuľkou (stránkovanie, triedenie, filtrovanie), detail športovca.
- **Privátnú časť** (len pre prihlásených): import CSV súborov, vymazanie dát, profil používateľa, správa olympionikov (CRUD).
- **Autentifikáciu**: lokálne konto s 2FA (TOTP) aj prihlásenie cez Google OAuth2.
- **REST API**: Kompletné CRUD API pre olympionikov, JWT autentifikácia, DataTables server-side processing, API dokumentácia.

---

## 2. Technológie a knižnice

| Technológia | Verzia | Účel |
|---|---|---|
| PHP | 8.3 (Docker) / 8.4 (VPS) | Backend, spracovanie formulárov, CSV import, REST API |
| MariaDB | 11 (Docker) / 10.11 (VPS) | Relačná databáza |
| Nginx | latest | Webový server, reverse proxy pre PHP-FPM |
| Bootstrap | 5.3.2 (CDN) | Responzívny frontend framework |
| DataTables | 1.13.6 (CDN) | Interaktívne tabuľky so server-side processing |
| jQuery | 3.7.0 (CDN) | Závislosť DataTables |
| Google Fonts | Inter | Typografia |
| JWT | vlastná impl. | Autentifikácia REST API požiadaviek (HS256) |

### Externé knižnice (composer/npm): **ŽIADNE**
- **TOTP/2FA**: Vlastná implementácia triedy `TOTP` v `config.php` podľa RFC 6238 (HMAC-SHA1, Base32).
- **Google OAuth2**: Vlastná implementácia v `oauth_callback.php` cez PHP cURL (bez google/apiclient knižnice).
- **QR kód**: Externé API `api.qrserver.com` generuje PNG obrázok QR kódu.
- Nie je potrebný `composer.json` ani `package.json` — projekt nemá žiadne PHP/JS závislosti na inštaláciu.

---

## 3. Štruktúra súborov

```
src/
├── config.php                 — Konfigurácia DB, session, trieda TOTP, Google OAuth konštanty
├── index.php                  — Hlavná stránka (zoznam olympionikov + DataTables + filtre)
├── detail.php                 — Detail športovca (osobné údaje + olympijské výsledky)
├── login.php                  — Prihlásenie (lokálne heslo + 2FA alebo Google OAuth2)
├── register.php               — Registrácia (meno, email, heslo, vygeneruje TOTP QR kód)
├── logout.php                 — Odhlásenie (zruší session)
├── 2fa_setup.php              — Prvé nastavenie 2FA po registrácii (QR kód)
├── 2fa_verify.php             — Overenie TOTP kódu pri prihlásení
├── oauth_callback.php         — Google OAuth2 callback (výmena code→token→userinfo)

├── _cookie_consent.php        — GDPR cookie consent banner
├── api/
│   ├── index.php              — Front Controller pre REST API (router)
│   ├── Router.php             — URL router s pattern matching
│   ├── Response.php           — JSON response helper
│   ├── JWTHelper.php          — JWT encode/decode/verify (HS256)
│   ├── athletes.php           — Starý DataTables endpoint (zachovaný)
│   ├── controllers/
│   │   ├── AthleteController.php  — CRUD endpoints pre olympionikov
│   │   └── AuthController.php     — POST /auth/login, GET /auth/session-token
│   └── models/
│       └── Athlete.php            — DB operácie pre olympionikov
├── api_docs.php               — Verejná dokumentácia REST API
├── assets/
│   ├── style.css              — Vlastné CSS štýly (Bootstrap rozšírenia)
│   └── validation.js          — Frontend validácia formulárov (JS)
├── includes/
│   ├── auth_check.php         — Guard — overenie prihlásenia, redirect na login
│   ├── db_helpers.php         — Pomocné funkcie: getOrCreate (country, games, athlete...)
│   ├── head.php               — Spoločná <head> sekcia (meta, Bootstrap CDN, fonty, CSS)
│   └── navbar.php             — Responzívna navigačná lišta s auth badge
└── private/
    ├── import.php             — Import 2 CSV súborov (OH + športovci) s validáciou
    ├── manage.php             — CRUD správa olympionikov (formuláre + DataTables + JWT)
    ├── clear_data.php         — Vymazanie všetkých olympijských dát (TRUNCATE)
    └── profile.php            — Profil používateľa (zmena mena, hesla, história prihlásení)
```

---

## 4. Databázová schéma

### Olympijské tabuľky (6 tabuliek):

| Tabuľka | Stĺpce | Cudzie kľúče |
|---|---|---|
| `countries` | id, name (UNIQUE), code | — |
| `olympic_games` | id, year, city, type (ENUM LOH/ZOH), country_id | country_id → countries.id |
| `athletes` | id, first_name, last_name, birth_date, birth_place, birth_country_id, death_date, death_place, death_country_id | birth_country_id → countries.id, death_country_id → countries.id |
| `disciplines` | id, name, category | — |
| `medal_types` | id, placing, name, description | — |
| `athlete_medals` | id, athlete_id, olympic_games_id, discipline_id, medal_type_id | athlete_id → athletes.id, olympic_games_id → olympic_games.id, discipline_id → disciplines.id, medal_type_id → medal_types.id |

### Používateľské tabuľky (2 tabuľky):

| Tabuľka | Stĺpce | Cudzie kľúče |
|---|---|---|
| `users` | id, first_name, last_name, email (UNIQUE), password_hash, google_id, totp_secret, created_at | — |
| `login_history` | id, user_id, login_at, method (ENUM local/google) | user_id → users.id (ON DELETE CASCADE) |

---

## 5. Zmeny v konfigurácii VPS servera

### 5.1 Systémové balíky (už nainštalované podľa návodu):
```sh
sudo apt install -y nginx php-fpm mariadb-server phpmyadmin nano
```

### 5.2 Dodatočné PHP rozšírenia (ak chýbajú):
```sh
sudo apt install -y php8.4-mysql php8.4-curl php8.4-mbstring
```
- `php8.4-mysql` — PDO driver pre MariaDB/MySQL
- `php8.4-curl` — pre Google OAuth2 HTTP requesty
- `php8.4-mbstring` — pre prácu s UTF-8 reťazcami

### 5.3 PHP konfigurácia (veľkosť uploadov):
V súbore `/etc/php/8.4/fpm/php.ini`:
```ini
upload_max_filesize = 500M
post_max_size = 500M
```
Po zmene reštartovať:
```sh
sudo service php8.4-fpm restart
```

### 5.4 Nginx konfigurácia:
Súbor: `/etc/nginx/sites-available/nodeXX.webte.fei.stuba.sk`
- Pridaný `client_max_body_size 500M;` pre upload veľkých CSV súborov.
- Pridaný `location ~* /vendor/ { deny all; return 403; }` pre bezpečnosť.
- Kompletná konfigurácia je v súbore `nginx_server.conf`.

```sh
sudo service nginx restart
```

---

## 6. Postup nasadenia na VPS server

### Krok 1: Pripojenie k serveru
```sh
ssh username@147.175.105.XX
```

### Krok 2: Vytvorenie databázy a tabuliek
```sh
mariadb -u username -p
```
V MariaDB konzole:
```sql
CREATE DATABASE IF NOT EXISTS app_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE app_db;
SOURCE /cesta/k/schema.sql;
```
Alebo cez phpMyAdmin: import `schema.sql` v záložke SQL.

### Krok 3: Nahratie súborov cez WinSCP
**Pripojiť sa:** `node69.webte.fei.stuba.sk`, port 22, protokol SFTP.

Skopírovať **obsah priečinku `src/`** (teda všetky PHP/JS/CSS súbory) do:
```
/var/www/node69.webte.fei.stuba.sk/zadanie2/
```
> Ak adresár `zadanie2` neexistuje, vytvorte ho (“pravý klik → Nový priečinok” vo WinSCP).

**NEODOSIELAŤ:** docker-compose.yml, php/Dockerfile, nginx/default.conf

### Krok 4: config.php — nevyžaduje zmenu
`config.php` automaticky deteguje prostredie podľa URL prefixu `/zadanie2/`:
- Na VPS (URL obsahuje `/zadanie2/`) → použije `localhost` / databázu `Olympionici` / `xlutisan`
- V Dockeri → použije `db` / `app_db` / `app_user`

Jedinou zmenou je vypnutie zobrazovania chýb pre produkciu:
```php
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
```

### Krok 5: Aktualizácia Google Cloud Console
**Odkaz:** https://console.cloud.google.com/apis/credentials

Postup:
1. Otvoriť projekt → **APIs & Services → Credentials**
2. Kliknúť na OAuth 2.0 Client ID
3. Do **"Authorized redirect URIs"** pridať:
   ```
   https://node69.webte.fei.stuba.sk/zadanie2/oauth_callback.php
   ```
4. Kliknúť **Save**.

### Krok 6: Nginx konfigurácia
`/etc/nginx/sites-available/` vyžaduje `sudo` — WinSCP tam nemôže zapisovať priamo. Postup:

Najprv nahrať súbor do `/tmp/` (lokálny PowerShell):
```powershell
scp nginx_server.conf xlutisan@147.175.105.69:/tmp/node69.conf
```

Potom na serveri (po SSH pripojení) skopírovať so sudo a reštartovať:
```sh
sudo cp /tmp/node69.conf /etc/nginx/sites-available/node69.webte.fei.stuba.sk
sudo nginx -t
sudo service nginx restart
```

### Krok 7: PHP upload limit
```sh
sudo nano /etc/php/8.4/fpm/php.ini
```
Nájsť a zmeniť:
```
upload_max_filesize = 500M
post_max_size = 500M
```
Reštartovať:
```sh
sudo service php8.4-fpm restart
```

### Krok 8: Import CSV dát
Po prihlásení na stránku → Import a správa dát → nahrať CSV súbory.

### Krok 9: Oprávnenia súborov
```sh
cd /var/www
sudo chown -R www-data:www-data nodeXX.webte.fei.stuba.sk/
sudo chmod -R g+w nodeXX.webte.fei.stuba.sk/
```

---

## 7. Obsah ZIP archívu na odovzdanie

```
idStudenta_priezvisko_z2.zip
├── src/                        — Všetky PHP, JS, CSS súbory
│   ├── config.php
│   ├── index.php
│   ├── detail.php
│   ├── login.php
│   ├── register.php
│   ├── logout.php
│   ├── 2fa_setup.php
│   ├── 2fa_verify.php
│   ├── oauth_callback.php
│   ├── api_docs.php
│   ├── _cookie_consent.php
│   ├── api/
│   │   ├── index.php
│   │   ├── Router.php
│   │   ├── Response.php
│   │   ├── JWTHelper.php
│   │   ├── athletes.php
│   │   ├── controllers/AthleteController.php
│   │   ├── controllers/AuthController.php
│   │   └── models/Athlete.php
│   ├── assets/style.css
│   ├── assets/validation.js
│   ├── includes/auth_check.php
│   ├── includes/db_helpers.php
│   ├── includes/head.php
│   ├── includes/navbar.php
│   ├── private/import.php
│   ├── private/manage.php
│   ├── private/clear_data.php
│   └── private/profile.php
├── schema.sql           — Kompletný dump databázy (schéma + dáta)
├── nginx_server.conf           — Nginx konfigurácia pre VPS
└── README.md                   — Táto technická správa
```

**NESMIE obsahovať:** node_modules, vendor, docker-compose.yml, php/Dockerfile, nginx/default.conf
