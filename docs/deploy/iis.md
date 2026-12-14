# Instalare pe IIS (Windows)

Ghid pentru Windows Server / Windows 10–11 cu IIS. Aplicația rulează cu PHP prin FastCGI. **Node nu este necesar** pe server: asset-urile sunt construite înainte (arhiva de release le include în `public/build/`).

Documentația generală: [`README.md`](../../README.md). Varianta shared hosting: [`shared-hosting.md`](shared-hosting.md).

## 1. Cerințe

- IIS cu modulele **URL Rewrite** și **FastCGI** (FastCGI e inclus în IIS; URL Rewrite se instalează separat de la Microsoft).
- **PHP 8.3 sau mai nou** (recomandat 8.6), build **NTS** (non-thread-safe), de pe [windows.php.net](https://windows.php.net/download). Extensii obligatorii: `ctype`, `fileinfo`, `mbstring`, `openssl`, `pdo`, `tokenizer`, `xml`, `session`, `json`. Pentru aplicație mai trebuie `intl`, `gd`, `zip`, `bcmath`, `pdo_sqlite` (sau `pdo_pgsql` / `pdo_mysql`).
- Pentru PDF-uri și import CV: `dom`, `gd` și `zip` (dompdf și parserul PDF).

## 2. Obține aplicația

Descarcă arhiva `resume-shared-hosting-<versiune>.zip` din pagina **Releases** a repo-ului (se construiește automat la fiecare tag `v*`). Verifică suma cu `SHA256SUMS`.

Dezarhivează-o în `C:\sites\resume`. Structura finală:

```
C:\sites\resume\
├── app\, bootstrap\, config\, routes\, resources\, database\, lang\
├── vendor\                  (dependențele de producție)
├── public\                  (DOCUMENT ROOT: aici e index.php, web.config, public\build\)
├── storage\, bootstrap\cache\, secrets\
└── .env                     (îl creezi tu, la pasul 4)
```

## 3. Site-ul în IIS

1. Deschide **IIS Manager** → **Sites** → **Add Website**.
2. **Physical path**: `C:\sites\resume\public` (nu folderul aplicației!).
3. Setează numele, legătura (hostname, port 443 cu certificat) și pornește site-ul.
4. Fișierul `public\web.config` conține regulile URL Rewrite (front controller `index.php`) și antetul `Authorization` pentru tokenurile API. Nu îl modifica fără motiv.

## 4. PHP prin FastCGI

1. Dezarhivează PHP în `C:\PHP` și copiază `php.ini-production` ca `php.ini`.
2. În `php.ini` setează cel puțin:

   ```ini
   extension_dir = "ext"
   extension=ctype
   extension=fileinfo
   extension=mbstring
   extension=openssl
   extension=pdo_sqlite
   extension=intl
   extension=gd
   extension=zip
   extension=bcmath
   extension=pdo_pgsql      ; sau pdo_mysql, după baza de date
   date.timezone = Europe/Bucharest
   cgi.force_redirect = 0
   cgi.fix_pathinfo = 1
   fastcgi.impersonate = 1
   upload_max_filesize = 12M
   post_max_size = 12M
   memory_limit = 256M
   display_errors = Off
   opcache.enable = 1
   ```

3. În IIS Manager, la nivel de server sau site: **Handler Mappings** → **Add Module Mapping**:
   - **Request path**: `*.php`
   - **Module**: `FastCgiModule`
   - **Executable**: `C:\PHP\php-cgi.exe`
   - **Name**: `PHP-FastCGI`

   Alternativ, instalează **PHP Manager for IIS** (de la Microsoft), care face pasul acesta din interfață.

4. Adaugă `index.php` la **Default Document** dacă nu e deja acolo (web.config îl declară deja).

## 5. Permisiuni de scriere

Utilizatorul IIS (`IIS_IUSRS`, sau identitatea application pool-ului) trebuie să poată scrie în trei foldere. Rulează ca administrator:

```bat
icacls "C:\sites\resume\storage" /grant "IIS_IUSRS:(OI)(CI)M"
icacls "C:\sites\resume\bootstrap\cache" /grant "IIS_IUSRS:(OI)(CI)M"
icacls "C:\sites\resume\secrets" /grant "IIS_IUSRS:(OI)(CI)M"
```

`secrets\` este necesar: din `/admin/settings` se scriu cheile platformei în `secrets\resume.env`.

Nu acorda drepturi de scriere pe `public\`, `app\` sau `.env`.

## 6. Fișierul .env

Copiază `C:\sites\resume\.env.example` ca `C:\sites\resume\.env` și completează:

```dotenv
APP_NAME="Resume"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://cv.exemplu.ro
APP_KEY=                       # generează-l (pasul următor)
APP_LOCALE=ro

DB_CONNECTION=sqlite
DB_DATABASE=C:/sites/resume/database/database.sqlite

SESSION_DRIVER=database
QUEUE_CONNECTION=database
QUEUE_RUN_VIA_SCHEDULER=true   # pe IIS nu există worker permanent, coada rulează din Task Scheduler
CACHE_STORE=database

MAIL_MAILER=smtp
MAIL_HOST=...
MAIL_PORT=587
MAIL_USERNAME=...
MAIL_PASSWORD=...
MAIL_FROM_ADDRESS="nu-raspunde@cv.exemplu.ro"

ADMIN_NAME="Administrator"
ADMIN_EMAIL=admin@exemplu.ro
ADMIN_PASSWORD=                # minim 12 caractere, schimb-o din interfață după prima logare
```

Creează fișierul SQLite gol: `type nul > C:\sites\resume\database\database.sqlite`.

Pentru PostgreSQL sau MySQL completează `DB_*` și creează baza de date înainte de migrare.

**Nu rula `php artisan config:cache`.** Valorile din `/admin/settings` trebuie să se vadă imediat, fără cache de configurație. `route:cache` și `view:cache` sunt în regulă.

## 7. Cheia, migrările și adminul

Din `C:\sites\resume`, cu PHP din `C:\PHP` (sau din `PATH`):

```bat
php artisan key:generate --ansi
php artisan migrate --force
php artisan app:ensure-admin
```

`key:generate` completează `APP_KEY` în `.env`. Dacă rulezi comenzile ca administrator, fișierele noi moștenesc permisiunile din `icacls` de la pasul 5 (moștenirea e activă pe foldere), deci IIS le poate scrie.

Link-ul pentru fotografii și fișierele publice (junction, nu cere drepturi de administrator):

```bat
mklink /J C:\sites\resume\public\storage C:\sites\resume\storage\app\public
```

## 8. Scheduler și coadă (Task Scheduler)

Aplicația are o coadă (`database`) și sarcini programate (curățarea importurilor, agregarea statisticilor, expirarea anunțurilor). Pe IIS, o singură sarcină programată le rulează pe toate:

1. **Task Scheduler** → **Create Task…**
2. **General**: nume `resume-scheduler`, „Run whether user is logged on or not”, contul cu drepturi de citire pe `C:\sites\resume`.
3. **Triggers** → **New** → **Daily**, pornește acum; bifează **Repeat task every 1 minute** pentru **Indefinitely**.
4. **Actions** → **New**:
   - **Program/script**: `C:\PHP\php.exe`
   - **Add arguments**: `artisan schedule:run`
   - **Start in**: `C:\sites\resume`
5. **Settings**: bifează **Run task as soon as possible after a scheduled start is missed** și **Stop the task if it runs longer than** 5 minute.

Scheduler-ul rulează `queue:work --stop-when-empty --max-time=50` în fiecare minut, deci coada se golește fără worker permanent (`QUEUE_RUN_VIA_SCHEDULER=true`).

## 9. Verificare

- `https://cv.exemplu.ro/up` → pagina de sănătate (200).
- `https://cv.exemplu.ro/ro` → pagina principală.
- Autentificare cu contul admin; în `/admin/settings` și `/admin/notification-job` nu trebuie să apară erori.
- Dacă ceva nu merge, activează temporar `APP_DEBUG=true` **doar** pe un test, apoi revino la `false`. Jurnalul e în `storage\logs\laravel.log`.

## 10. Actualizare

1. Descarcă arhiva nouă și dezarhivează-o peste aplicație. **Nu șterge** `.env`, `storage\`, `secrets\` și `database\`.
2. Rulează `php artisan migrate --force` din `C:\sites\resume`.
3. Dacă release-ul spune că s-a schimbat `public\index.php` sau `web.config`, copiază fișierele respective și în site.
4. Curăță cache-ul: `php artisan optimize:clear`, apoi `php artisan route:cache` și `php artisan view:cache` (opțional).

## Depanare

| Simptom | Cauză probabilă |
|---|---|
| 404 pe toate paginile, în afară de `/` | URL Rewrite lipsește sau `web.config` nu e în `public\` |
| 500 cu „Permission denied” în log | `IIS_IUSRS` nu poate scrie în `storage`, `bootstrap\cache` sau `secrets` |
| Pagina se încarcă, dar fără stiluri | `public\build\` lipsește din arhivă (ai dezarhivat o sursă fără build) |
| Coada nu avansează (emailuri, import) | Sarcina din Task Scheduler nu rulează; verifică `QUEUE_RUN_VIA_SCHEDULER=true` |
| Tokenuri API cu 401 | Modulul URL Rewrite nu trimite `Authorization`; verifică `web.config` |
