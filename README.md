# Resume: platformă open-source de CV-uri

Platformă în care fiecare persoană își gestionează CV-ul (în stil Europass), îl publică pe un link propriu, îl traduce în **română, rusă și engleză**, îl trimite companiilor pe email cu urmărirea vizualizărilor, iar companiile publică anunțuri de angajare din interfață sau prin API.

> Proiectul este în construcție, fază cu fază, după planul din [docs/PLAN.md](docs/PLAN.md).
> Faza 1 (schelet + Docker) este gata: autentificare, verificare email, 2FA, passkeys.

## Stack

- **Laravel 13**, PHP **8.6** (rulează și pe 8.3+)
- **PostgreSQL 18** (implicit în Docker); merg și MySQL/MariaDB și SQLite
- **Livewire 4** + Flux UI + Tailwind CSS 4 (build cu Vite)
- Autentificare: starter kit-ul oficial Laravel Livewire (Fortify)
- CV-uri: 5 șabloane (Europass, Classic, Modern, Minimal, Creative) și export PDF cu **dompdf** (PHP pur, fără Chrome/Node; fonturi DejaVu cu diacritice românești și chirilice)
- Cozi, cache și sesiuni pe driverul `database` (merge la fel pe Docker, IIS și shared hosting)
- Teste: **Pest**, stil: **Pint**, analiză statică: **Larastan** (nivel 7)

## Pornire rapidă cu Docker

Ai nevoie doar de Docker (cu Docker Compose v2).

```bash
git clone https://github.com/vadikonline1/resume.git
cd resume
docker compose up -d --build    # sau: make up
```

- Aplicația: <http://localhost:8004>
- Emailurile trimise (Mailpit): <http://localhost:8025>

La prima pornire, containerul `app` generează automat `APP_KEY` (păstrat în volumul `storage`) și rulează migrările pe PostgreSQL. Înregistrează-te, deschide emailul de verificare în Mailpit și ești în dashboard.

Serviciile din `docker-compose.yml`:

| Serviciu    | Rol                                                         |
|-------------|-------------------------------------------------------------|
| `app`       | PHP-FPM 8.6 (mbstring, pdo_pgsql, pdo_mysql, pdo_sqlite, intl, gd, zip, bcmath, opcache) |
| `web`       | Nginx, servește `public/` și trimite PHP către `app`        |
| `db`        | PostgreSQL 18                                                |
| `mailpit`   | captează emailurile local                                    |
| `queue`     | `php artisan queue:work` (coada pe baza de date)            |
| `scheduler` | `php artisan schedule:work`                                  |

Imaginea se construiește în mai multe etape: asset-urile se compilează cu Node într-o etapă separată, iar imaginea finală conține doar PHP 8.6.

### Comenzi `make`

| Comandă      | Ce face                                                     |
|--------------|-------------------------------------------------------------|
| `make up`    | construiește imaginile și pornește aplicația                |
| `make down`  | oprește containerele (datele rămân în volume)               |
| `make test`  | rulează Pint, Larastan și Pest într-un container            |
| `make fresh` | reface baza de date de la zero (`migrate:fresh`)            |
| `make logs`  | urmărește logurile                                          |
| `make shell` | shell în containerul aplicației                             |

### Configurare

Docker Compose citește automat fișierul `.env` de lângă `docker-compose.yml`. Poți seta, de exemplu:

```dotenv
APP_PORT=8000                 # portul aplicației (implicit 8004)
MAILPIT_PORT=8026             # portul Mailpit (implicit 8025)
DOCKER_APP_URL=https://cv.exemplu.md
DOCKER_DB_PASSWORD=o-parola-puternica
APP_KEY=base64:...            # opțional; altfel se generează automat
ADMIN_EMAIL=admin@exemplu.md  # contul de administrator global
ADMIN_PASSWORD=minim-12-caractere
ADMIN_NAME="Administrator"
```

Contul de administrator global se creează automat la pornire (după migrări) din `ADMIN_*`.
Parola se folosește doar la creare; ulterior o schimbi din interfață sau rulezi
`php artisan app:ensure-admin --reset-password`. Fără Docker (IIS, shared hosting) rulezi
`php artisan app:ensure-admin` o dată, după `migrate`.

Protecția anti-robot (reCAPTCHA sau Cloudflare Turnstile) e opțională și se configurează prin `RECAPTCHA_*`, `TURNSTILE_*` și `CAPTCHA_PROVIDER`: vezi [`docs/captcha.md`](docs/captcha.md).

### Roluri și limbi

- La înregistrare alegi tipul contului: **candidat** sau **companie** (pentru companie se creează și profilul companiei, cu tine ca proprietar). Proprietarii invită membri pe email din *Companie → Membri*.
- Administratorul gestionează conturile (rol, suspendare) și companiile (verificare, editare, ștergere) din *Administrare*.
- Interfața este în **română** (implicit, `APP_LOCALE=ro`), **rusă** și **engleză**: comutator în meniu, preferință salvată în cont, prefix `/ro`, `/ru`, `/en` pe paginile publice. Textele sunt în `lang/{ro,ru,en}.json` și `lang/{ro,ru,en}/*.php`.
- **Candidaturi**: candidatul aplică la un anunț cu unul dintre CV-urile lui, iar compania îl deschide sau îl descarcă din *Anunțurile noastre → Candidaturi*, chiar dacă CV-ul e privat pe web. În *Candidaturile mele* candidatul vede statusul (în așteptare, interviu, acceptat, respins), cronologia, deschiderile și se poate retrage. Ambele părți primesc email la pașii importanți.
- **Căutare de candidați și mesaje**: companiile verificate găsesc doar CV-urile publicate cu opțiunea „Companiile îmi pot găsi CV-ul” (implicit oprită) și scriu candidatului pe platformă, fără să-i vadă emailul. Candidatul poate bloca o companie. Limite: `MESSAGING_NEW_PER_DAY`, `MESSAGING_PER_HOUR`.
- **Autentificare în doi pași**: aplicație TOTP, cod pe email sau cod pe Telegram (alegi metodele în *Setări → Securitate*). Pentru Telegram: pune `TELEGRAM_BOT_TOKEN` (de la @BotFather) și `TELEGRAM_BOT_USERNAME` (implicit `useename_bot`), apoi în *Setări → Profil* scrie ID-ul Telegram pe care îl primești de la bot după `/start`. Scheduler-ul (`php artisan schedule:run`) trebuie să ruleze, ca botul să răspundă.
- **Publicare în Telegram (grup cu topicuri)**: anunțurile publicate și CV-urile publice se trimit automat într-un grup Telegram, în topicul categoriei lor. Setează `TELEGRAM_BOT_TOKEN` și `TELEGRAM_CHAT_ID` (ID-ul grupului, negativ, ex. `-1001234567890`); botul trebuie să fie admin în grup cu drept de a posta. Mapările se fac din linia de comandă: `php artisan telegram:topics set it 42` (categoria `it` → topicul 42), `set general 7` (topicul implicit), `list`, `remove it`, iar `retry` repune în coadă publicările eșuate. ID-ul topicului e în linkul lui (`t.me/c/<grup>/<ID>`). Publicarea trece prin coada de joburi (worker-ul sau scheduler-ul), cu reîncercări la erori temporare; un anunț sau CV se publică o singură dată. CV-urile private sau doar prin link nu se publică niciodată.
- `php artisan db:seed` creează conturi demo: `test@example.com` (candidat) și `company@example.com` (companie „Demo Company”), ambele cu parola `password`, cu o candidatură și o conversație între ele. Nu rula seed-ul în producție.

## Dezvoltare fără Docker

Cerințe: PHP 8.3+ (recomandat 8.6) cu extensiile `intl`, `gd`, `zip`, `bcmath`, `pdo_pgsql`/`pdo_sqlite`/`pdo_mysql`, Composer 2 și Node 22.

```bash
composer setup      # install, .env, cheie, migrări pe SQLite, npm install + build
composer dev        # server local + Vite + coadă + loguri
composer test       # Pint + Larastan + Pest
```

## Integrare continuă

GitHub Actions rulează la fiecare push: Pint, Larastan, Pest pe matricea PHP 8.3 / 8.6 × SQLite / PostgreSQL / MySQL, și un test de fum care pornește tot stack-ul Docker (`docker compose up`) și verifică paginile principale.

## Deploy

- **Docker** (implicit): [`docs/deploy/docker.md`](docs/deploy/docker.md), cu HTTPS, backup și actualizare.
- **IIS** (Windows, FastCGI + URL Rewrite): [`docs/deploy/iis.md`](docs/deploy/iis.md).
- **Shared hosting** (cPanel, Apache, fără Node pe server): [`docs/deploy/shared-hosting.md`](docs/deploy/shared-hosting.md). Arhiva de release (`resume-shared-hosting-<versiune>.zip`, cu `vendor/` și `public/build/`) se atașează la fiecare tag `v*` din pagina Releases.

Pe IIS și shared hosting nu există un worker permanent: un singur task/cron rulează `schedule:run` în fiecare minut, iar coada se golește din scheduler (`QUEUE_RUN_VIA_SCHEDULER=true`).

## Date personale și confidențialitate

- Fiecare utilizator își descarcă toate datele din *Setări → Date personale și confidențialitate* (ZIP cu JSON și PDF pentru fiecare CV și limbă), cu confirmarea parolei.
- Ștergerea contului retrage CV-urile imediat, iar datele se șterg definitiv după `ACCOUNT_PURGE_AFTER_DAYS` zile (implicit 30), prin `php artisan accounts:purge` rulat zilnic de scheduler.
- Politica de confidențialitate și termenii sunt șabloane editabile în `resources/legal/{ro,ru,en}/`; datele operatorului vin din `LEGAL_OPERATOR_NAME` și `LEGAL_CONTACT_EMAIL`.
- Statisticile brute ale vizualizărilor se păstrează 13 luni, apoi rămân doar agregatele zilnice.

## Contribuții și securitate

- [Cum contribui](CONTRIBUTING.md) (inclusiv cum adaugi un șablon de CV)
- [Codul de conduită](CODE_OF_CONDUCT.md)
- [Raportarea vulnerabilităților](SECURITY.md): nu deschide issue public pentru probleme de securitate

## Licență

[MIT](LICENSE)
