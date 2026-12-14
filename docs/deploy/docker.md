# Deploy cu Docker

Varianta implicită de rulare: un singur `docker compose up` pornește aplicația, PostgreSQL, coada, scheduler-ul și un server web (Nginx) care servește `public/`. Ghidurile pentru IIS și shared hosting sunt în [`iis.md`](iis.md) și [`shared-hosting.md`](shared-hosting.md).

## Cerințe

- Docker Engine 24+ cu Docker Compose v2.
- Porturile 8004 (aplicație) și 8025 (Mailpit, doar pentru test) libere. Pe un server public, lasă doar portul web în fața unui reverse proxy cu HTTPS.

## Pornire

```bash
git clone https://github.com/vadikonline1/resume.git
cd resume
docker compose up -d --build      # sau: make up
docker compose ps                 # toate serviciile trebuie să fie "healthy" sau "running"
```

Aplicația: <http://localhost:8004>. La prima pornire, `app`:

1. generează `APP_KEY` dacă lipsește (îl păstrează în volumul `storage`);
2. rulează migrările pe PostgreSQL (`RUN_MIGRATIONS=true`);
3. creează contul de administrator din `ADMIN_*`, dacă sunt setate.

## Servicii

| Serviciu    | Rol |
|-------------|-----|
| `app`       | PHP 8.6-FPM: aplicația, migrările și generarea cheii |
| `web`       | Nginx: servește `public/` și trimite PHP către `app` |
| `queue`     | `queue:work` pe coada din baza de date (importuri, trimiteri de email, agregarea statisticilor) |
| `scheduler` | `schedule:work`: expirarea anunțurilor, purge-ul conturilor șterse, retenția jurnalelor |
| `db`        | PostgreSQL 18 |
| `mailpit`   | captează emailurile în medii de test (nu-l expune public) |

Volumele: `storage` (fișiere, fotografii, chei generate, export-uri temporare) și `db` (datele PostgreSQL). Secretele gestionate din `/admin/settings` sunt în `./secrets`, montat în `app`.

## Configurare

Docker Compose citește `.env` de lângă `docker-compose.yml`. Variabilele principale:

| Variabilă | Implicit | Rol |
|-----------|----------|-----|
| `APP_PORT` | `8004` | portul pe care este publicată aplicația |
| `DOCKER_APP_URL` | `http://localhost:8004` | adresa publică (fără ea, linkurile din emailuri sunt greșite) |
| `DOCKER_DB_PASSWORD` | `resume` | parola PostgreSQL. **Schimb-o înainte de producție** |
| `ADMIN_EMAIL`, `ADMIN_PASSWORD`, `ADMIN_NAME` | gol | contul de administrator global, creat la prima pornire |
| `MAIL_FROM_ADDRESS` | `hello@example.com` | expeditorul emailurilor |
| `LEGAL_OPERATOR_NAME`, `LEGAL_CONTACT_EMAIL` | gol | datele operatorului în politica de confidențialitate și în termeni |
| `ACCOUNT_PURGE_AFTER_DAYS` | `30` | după câte zile se șterg definitiv conturile dezactivate |
| `SECURITY_HSTS` | `true` | trimite `Strict-Transport-Security` (doar pe HTTPS) |
| `CV_IMPORT_AI_DRIVER` și cheile furnizorului | gol | extractor AI opțional la importul CV-ului; gol = parserul propriu |

Pentru producție, schimbă și `MAIL_*` ca să folosești un furnizor SMTP real, în loc de Mailpit.

## HTTPS și reverse proxy

Aplicația trebuie servită prin HTTPS (Caddy, Traefik sau Nginx cu certificat). Lasă proxy-ul să treacă antetul `X-Forwarded-Proto`, și setează `DOCKER_APP_URL` la adresa publică `https://…`. HSTS se trimite numai pentru cererile HTTPS.

## Operațiuni obișnuite

```bash
make logs                                              # loguri în timp real
make shell                                             # shell în containerul app
docker compose exec -u www-data app php artisan app:ensure-admin --reset-password
docker compose exec -u www-data app php artisan accounts:purge --days=30   # rulare manuală
docker compose exec -u www-data app php artisan jobs:expire               # rulare manuală
```

## Backup și restaurare

- **Baza de date:** `docker compose exec db pg_dump -U resume resume > backup-$(date +%F).sql`.
- **Fișiere:** volumul `storage` conține fotografiile CV-urilor (disc privat) și cheia generată. Copiază-l împreună cu baza de date; fără ele fotografiile nu pot fi citite.
- **Restaurare:** pornește serviciile, apoi `psql` cu dump-ul, apoi `docker compose restart app queue scheduler`.

## Actualizare

```bash
git pull
docker compose up -d --build
```

`app` rulează migrările la fiecare pornire. Înainte de o actualizare majoră, fă backup la baza de date.

## Teste în container

```bash
make test        # Pint, Larastan și Pest, într-un container de test
```

## Probleme frecvente

- **Pagina dă 500 fără mesaj în log:** volumul `storage` nu e scriibil pentru `www-data`. Rulează `docker compose down -v` numai dacă poți pierde datele; altfel repară permisiunile volumului.
- **`app` nu devine healthy:** de obicei PostgreSQL nu a pornit încă. Verifică `docker compose logs db`.
- **Emailurile nu ajung:** în Docker implicit ele sunt în Mailpit (<http://localhost:8025>). Configurează `MAIL_*` pentru producție.
