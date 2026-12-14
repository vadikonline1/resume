# Instalare pe shared hosting (cPanel / Apache)

Ghid pentru un hosting partajat cu PHP 8.3+ (cPanel, MultiPHP sau echivalent) și Apache. **Nu ai nevoie de Node și nici de Composer pe server**: arhiva de release include `vendor/` și `public/build/`.

SSH ajută mult, dar nu e obligatoriu. Fără SSH, migrările și crearea adminului se fac cu un cron „o singură dată” (pasul 5).

Varianta IIS: [`iis.md`](iis.md). Docker: [`README.md`](../../README.md).

## 1. Cerințe

- PHP **8.3 sau mai nou** (recomandat 8.6) cu extensiile: `ctype`, `fileinfo`, `mbstring`, `openssl`, `pdo`, `tokenizer`, `xml`, `json`, `intl`, `gd`, `zip`, `bcmath`, `pdo_sqlite` (sau `pdo_mysql`).
- Apache cu `mod_rewrite` și `AllowOverride` care permite `.htaccess` (de obicei activ implicit).
- Cron-uri (minim unul pe minut) și, opțional, bază de date MySQL.

## 2. Obține arhiva

Descarcă `resume-shared-hosting-<versiune>.zip` din pagina **Releases** a repo-ului și verifică suma din `SHA256SUMS`. Arhiva are `public/` (cu `index.php`, `.htaccess`, `web.config`, `build/`), `vendor/`, `app/`, `config/`, `storage/` (goală) și celelalte foldere de runtime.

Nu construi arhiva pe server. Dacă o construiești pe propria mașină, rulează `composer install --no-dev --optimize-autoloader` și `npm ci && npm run build`, apoi împachetează, fără `node_modules/`, `tests/` și `.env`.

## 3. Alege layout-ul

Două variante. Varianta **A** e recomandată: doar `public/` e expus, iar restul aplicației stă deasupra lui `public_html`.

### Varianta A: aplicația în `~/resume`, public în `public_html` (recomandată)

```
~/resume/            ← dezarhivezi aici tot conținutul arhivei (cu public/ în el)
~/public_html/       ← copiezi conținutul din ~/resume/public/ aici
```

1. Dezarhivează arhiva în `~/resume`.
2. Copiază conținutul folderului `~/resume/public/` în `~/public_html/` (inclusiv `.htaccess`, `index.php`, `web.config`, `build/`).
3. Indică aplicația în `~/public_html/.htaccess`, adăugând la început:

   ```apache
   SetEnv APP_BASE_PATH /home/UTILIZATOR/resume
   ```

   Alternativ, în `~/public_html/index.php` poți pune calea direct în locul lui `dirname(__DIR__)`. Varianta cu `.htaccess` e mai ușor de întreținut, dar unele hosting-uri ignoră `SetEnv`: dacă nu merge, folosește `index.php`.

4. Link-ul pentru fișierele publice (dacă ai SSH):

   ```bash
   ln -s ~/resume/storage/app/public ~/public_html/storage
   ```

   Fotografiile CV-urilor se servesc prin rute și nu depind de acest link.

### Varianta B: toată aplicația în `public_html`

Dezarhivezi arhiva direct în `~/public_html`. Fișierul `.htaccess` din rădăcină (adăugat din arhivă) trimite toate cererile în `public/`, iar `.env`, `vendor/` și `storage/` rămân inaccesibile din browser. Nu mai ai nevoie de `APP_BASE_PATH`. Ai grijă ca `.env` să nu fie niciodată în folder public (cu varianta asta e protejat doar de regula din `.htaccess`).

## 4. Fișierul .env și permisiunile

În folderul aplicației (`~/resume` la varianta A, `~/public_html` la B), copiază `.env.example` ca `.env` și completează:

```dotenv
APP_NAME="Resume"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://cv.exemplu.ro
APP_LOCALE=ro
APP_KEY=                        # pasul următor

DB_CONNECTION=sqlite
DB_DATABASE=/home/UTILIZATOR/resume/database/database.sqlite

SESSION_DRIVER=database
QUEUE_CONNECTION=database
QUEUE_RUN_VIA_SCHEDULER=true    # coada rulează din cron, fără worker permanent
CACHE_STORE=database

MAIL_MAILER=smtp
MAIL_HOST=...
MAIL_PORT=587
MAIL_USERNAME=...
MAIL_PASSWORD=...
MAIL_FROM_ADDRESS="nu-raspunde@cv.exemplu.ro"

ADMIN_NAME="Administrator"
ADMIN_EMAIL=admin@exemplu.ro
ADMIN_PASSWORD=                 # minim 12 caractere, schimb-o după prima logare
```

Cheia `APP_KEY` se generează **o singură dată** și se păstrează (fără ea se pierd datele criptate). Pe orice mașină cu PHP:

```bash
php -r 'echo "base64:".base64_encode(random_bytes(32)), PHP_EOL;'
```

Creează baza SQLite: `touch ~/resume/database/database.sqlite`. Pentru MySQL, creează baza din cPanel și completează `DB_*`.

Permisiuni: `storage/`, `bootstrap/cache/` și `secrets/` trebuie să fie scriibile de PHP. De obicei ajunge `chmod -R 775` pe ele (la unele hosting-uri scrierea merge doar cu `775`, nu cu `755`). `secrets/` e necesar pentru `/admin/settings`.

Nu rula `php artisan config:cache`: valorile din `/admin/settings` trebuie să se vadă imediat. `route:cache` și `view:cache` sunt în regulă.

## 5. Migrări și admin

Cu SSH:

```bash
cd ~/resume
php artisan migrate --force
php artisan app:ensure-admin
```

Fără SSH: din cPanel → **Cron Jobs**, adaugă o sarcină care rulează o singură dată (de exemplu la următorul minut) comanda de mai sus, apoi șterg-o. Verifică în `storage/logs/laravel.log` că migrarea a reușit.

Dacă `php` din cron nu e versiunea corectă, folosește calea completă din MultiPHP (de exemplu `/opt/cpanel/ea-php86/root/usr/bin/php`).

## 6. Cron-ul unic (scheduler + coadă)

În cPanel → **Cron Jobs**, o singură sarcină, la fiecare minut:

```cron
* * * * * php /home/UTILIZATOR/resume/artisan schedule:run >> /dev/null 2>&1
```

Scheduler-ul rulează toate sarcinile aplicației: curățarea importurilor, agregarea statisticilor, expirarea anunțurilor, jurnalele și coada. Cu `QUEUE_RUN_VIA_SCHEDULER=true`, coada se golește în fiecare minut cu `queue:work --stop-when-empty --max-time=50`, deci nu ai nevoie de un proces permanent.

Nu adăuga alt cron pentru `queue:work`: două cozi care rulează în paralel nu sunt necesare.

## 7. Verificare

- `https://cv.exemplu.ro/up` → 200.
- `https://cv.exemplu.ro/ro` → pagina principală.
- Login cu adminul; `/admin/settings` nu trebuie să arate erori de scriere.
- Ca să verifici sarcinile programate: `php artisan schedule:list` (rulat în folderul aplicației) arată și `queue-worker-via-scheduler`.

## 8. Actualizare

1. Descarcă arhiva nouă și dezarhivează-o peste `~/resume`. **Nu șterge** `.env`, `storage/`, `secrets/` și `database/`.
2. Copiază din nou `public/` în `public_html` dacă release-ul spune că s-a schimbat `index.php`, `.htaccess` sau `web.config` (păstrează linia `SetEnv APP_BASE_PATH`).
3. `php artisan migrate --force`.
4. `php artisan optimize:clear`, apoi `php artisan route:cache` și `php artisan view:cache` (opțional).

## Limite de luat în seamă

- Cronul rulează cel mult o dată pe minut și coada se golește în maximum 50 de secunde pe rulare. Emailurile și importurile apar cu o întârziere de până la un minut.
- Importul AI și trimiterea de emailuri depind de conexiunea serverului la furnizorii externi; unele hosting-uri blochează conexiunile ieșite.
- Fără cron, aplicația funcționează, dar nu trimite emailuri, nu procesează importuri și nu curăță datele expirate.

## Depanare

| Simptom | Cauză probabilă |
|---|---|
| 500 la prima accesare | `APP_KEY` lipsă sau `.env` nu e în folderul aplicației; verifică `APP_BASE_PATH` |
| Pagina e goală sau fără stiluri | `build/` lipsește din `public_html` (ai copiat doar PHP-ul) |
| „Failed opening required vendor/autoload.php” | `APP_BASE_PATH` indică alt folder decât cel unde e `vendor/` |
| Imaginile din `/storage/…` dau 404 | Link-ul `storage` lipsește; vezi pasul 3 |
| Emailurile și importurile nu se trimit | Cronul nu rulează sau `QUEUE_RUN_VIA_SCHEDULER` nu e `true` |
| Tokenuri API cu 401 | Serverul elimină `Authorization`; verifică `.htaccess` (liniile cu `HTTP_AUTHORIZATION`) |
