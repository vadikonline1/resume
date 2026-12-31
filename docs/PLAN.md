# Plan de prompturi: platformă open-source de CV-uri (Laravel)

> Document de lucru. Îl modificăm pe parcurs și construim proiectul fază cu fază după el.
> Fiecare fază are: scop, ce livrăm, și un **prompt gata de copiat** pentru Claude Code.
> Ultima actualizare: 2026-12-14 (Fazele 1–4 livrate; 5 șabloane CV + export PDF cu chirilice).

**Stare faze:** ✅ Faza 1 · ✅ Faza 2 · ✅ Faza 3 · ✅ Faza 3A · ✅ Faza 4 · ✅ Faza 5 · ✅ Fazele 6–13 · ✅ §14A Contact companie–candidat (2026-12-31)

---

## 0. Rezumat

O platformă unde fiecare persoană își gestionează CV-ul (în stil Europass), îl publică pe un link propriu, îl traduce în **RO / RU / EN**, îl trimite pe email către companii cu urmărire prin `utm_source`, și vede într-un dashboard câte vizualizări a avut și de unde. Companiile pot publica anunțuri de angajare din interfață sau prin **API** (din sistemele lor).

Proiect **open-source**, care rulează:
- **Docker** (implicit, pentru local și servere proprii)
- **IIS** pe Windows (PHP prin FastCGI)
- **Shared hosting** (fără Node, fără worker permanent, fără Redis)

---

## 1. Stack tehnic (verificat la 2026-12-13)

| Componentă | Alegere | De ce |
|---|---|---|
| Framework | **Laravel 13** (ultima stabilă: v13.46.0, 2026-12-08) | Ultima versiune majoră stabilă, cere PHP ^8.3 |
| PHP | **8.6** ca țintă (imaginea Docker, CI); minim 8.3 la rulare | `config.platform.php = 8.3.0` în composer.json ține dependențele compatibile cu 8.3 (altfel Composer alege Symfony 8, care cere 8.4) |
| UI | **Blade + Livewire 4** + Tailwind CSS (build cu Vite) | Fără SPA separat; merge pe shared hosting dacă asset-urile sunt deja construite |
| Autentificare web | Starter kit oficial Laravel (Livewire) / Fortify | Login, înregistrare, verificare email, 2FA |
| API | **Laravel Sanctum** (token-uri personale cu abilități) | Simplu pentru integrări de companii |
| Documentație API | **dedoc/scramble** (OpenAPI 3 generat automat) | `/docs/api` + fișier `openapi.json` |
| Traduceri conținut CV | `spatie/laravel-translatable` (câmpuri JSON pe limbă) | O coloană per câmp, valori `{ro, ru, en}` |
| Export PDF | `barryvdh/laravel-dompdf` | Nu cere Chrome/Node, merge pe shared hosting |
| Import PDF | `smalot/pdfparser` ^2.15 (PHP pur) | Extrage textul din PDF fără binare externe, merge pe shared hosting |
| Cozi / programări | Driver `database` pentru queue, scheduler prin cron | Funcționează identic pe Docker, IIS și shared hosting |
| Baze de date | **PostgreSQL 18** (implicit, Docker), **MySQL/MariaDB** (shared hosting), **SQLite** (local/hosting mic) | Doar Eloquent/Query Builder, fără SQL specific unui motor; CI testează toate trei |
| Teste | **Pest 4** + PHPUnit 12 | Pest 5 cere PHP 8.4; cât timp minimul la rulare e 8.3 rămânem pe Pest 4 (vezi Faza 1) |
| Calitate cod | Laravel Pint, Larastan (PHPStan) | Rulate în CI |
| Licență | **MIT** (de confirmat) | Standard pentru proiecte Laravel |

> Notă: Laravel 14 este așteptat în primul trimestru 2027. Planul ține codul pe convenții standard ca upgrade-ul să fie simplu (Rector + `laravel-update-with-rector`).

Prompt de verificare înainte de start (rulat o dată):
```
Verifică pe packagist.org și laravel.com ultima versiune stabilă de laravel/framework,
livewire/livewire, laravel/sanctum, dedoc/scramble, spatie/laravel-translatable,
barryvdh/laravel-dompdf, pestphp/pest și cerința minimă de PHP. Actualizează tabelul
„Stack tehnic” din docs/PLAN.md dacă ceva s-a schimbat. Nu instala nimic încă.
```

---

## 2. Concepte și roluri

- **Persoană (candidat)**: are cont, unul sau mai multe CV-uri, dashboard cu statistici, trimite CV pe email.
- **Companie**: cont de tip companie (sau membru al unei companii), publică anunțuri din UI sau API, își gestionează token-urile API. ✅ livrat (Faza 2): înregistrare ca firmă, profil companie, membri `owner`/`member`, invitații pe email.
- **Admin**: moderează anunțuri și conturi, gestionează șabloanele CV. Contul de **administrator global** vine din `.env` (`ADMIN_NAME`, `ADMIN_EMAIL`, `ADMIN_PASSWORD`) și e creat de `php artisan app:ensure-admin` (rulat automat în Docker după migrări; pe IIS/shared hosting o dată, manual). ✅ livrat: coloana `users.role`, enum `UserRole`, comanda și testele; din Faza 2 și panoul `/admin` (utilizatori, companii, verificare, suspendare).
- **Vizitator**: vede CV-uri publice (cu datele personale ascunse sau vizibile după setarea persoanei) și anunțurile publice.

---

## 3. Model de date (inițial)

```
users                id, name, email, password, role(enum: person|company|admin), locale, suspended_at,
                     email_verified_at, 2fa...
companies            id, name, slug, legal_name, tax_id, website, email, phone, country, city,
                     industry, size(1-9|10-49|50-249|250+), description, logo_path, verified_at
company_user         company_id, user_id, role(owner|member)            (unic pe company_id+user_id)
company_invitations  id, company_id, invited_by, email, role, token (sha256), expires_at (7 zile)

resumes              id, user_id, title (numele intern al CV-ului), slug (unic, public), template_key, default_locale,
                     enabled_locales (json: ["ro","en"]), is_published, published_at,
                     privacy (json, vezi §6), photo_path, timestamps, soft deletes
resume_sections      id, resume_id, type(enum), title{ro,ru,en} (opțional), position, is_visible
                     tipuri: summary, experience, education, languages,
                     digital_skills, skills, certificates, projects, volunteering,
                     driving_licence, hobbies, references, custom
                     (datele personale nu sunt secțiune: antetul vine din resume_personal)
resume_items         id, section_id, position, title{ro,ru,en}, subtitle{..}, location{..},
                     description{..}, meta (json netradus: url, level, native, cefr{5 competențe}),
                     start_date, end_date, is_current

resume_personal      resume_id, first_name, last_name, headline{ro,ru,en}, email, phone,
                     address, city, country, birth_date, nationality, links(json)
                     (separat, pentru că sunt datele sensibile de ascuns)

resume_views         id, resume_id, viewed_at, locale, utm_source, utm_medium,
                     utm_campaign, utm_content, referrer_host, send_id (nullable),
                     visitor_hash (sha256 ip+ua+zi+salt), country (opțional), is_bot
resume_sends         id, resume_id, user_id, to_email, subject, message, locale,
                     tracking_token (unic, aleator), status(queued|sent|failed),
                     sent_at, first_opened_at, open_count, error
                     (emailul real stă doar aici; în link merge doar token-ul)

job_posts            id, company_id, created_by(user_id|null), source(ui|api),
                     external_id (unic per companie, pentru upsert din API),
                     title{ro,ru,en}, description{ro,ru,en}, location, remote(enum),
                     employment_type, salary_min, salary_max, currency,
                     apply_url, apply_email, status(draft|published|closed|rejected),
                     published_at, expires_at, soft deletes

personal_access_tokens (Sanctum, abilități: jobs:read, jobs:write)
api_request_logs     id, token_id, method, path, status, created_at (pentru audit/rate limit)
resume_imports       id, user_id, resume_id (nullable, setat după confirmare),
                     source(linkedin_zip|linkedin_pdf|europass_pdf|pdf), status(uploaded|
                     processing|review|done|failed), file_path (șters după procesare),
                     detected_locale, draft (json: secțiuni propuse), warnings (json),
                     extractor(heuristic|ai), expires_at (draft șters după 24h)
jobs / failed_jobs / cache / sessions (tabele standard Laravel, driver database)
```

Regulă: statisticile se agregă din `resume_views` (zile, surse). Dacă tabelul crește mult, adăugăm `resume_view_daily` (agregat zilnic de un job programat).

---

## 4. Rute (schiță)

**Web public**
```
GET  /                              landing + ultimele anunțuri
GET  /{locale}/cv/{slug}            CV public (locale ∈ ro|ru|en), înregistrează view
GET  /{locale}/cv/{slug}/pdf        PDF (respectă setările de confidențialitate)
GET  /t/{tracking_token}            link din email -> redirect la CV cu utm-uri, leagă view de send
GET  /{locale}/jobs, /jobs/{id}     anunțuri publice
```

**Web autentificat (persoană)**
```
/dashboard                          statistici: total view-uri, pe zile, top utm_source, trimiteri
/resumes (CRUD)                     listă CV-uri
/resumes/{id}/edit                  constructor: secțiuni, drag&drop ordine, șablon, previzualizare live
/resumes/{id}/translations          editor pe limbi (RO/RU/EN alăturat), marcaj „netradus”
/resumes/{id}/privacy               setări confidențialitate
/resumes/{id}/send                  formular trimitere email + istoric trimiteri
/settings/*                         profil, parolă, 2FA, export/ștergere date (GDPR)
```

**Web autentificat (companie)**
```
/company                            profil companie, membri
/company/jobs (CRUD)                anunțuri
/company/api-tokens                 creare/revocare token-uri, abilități
```

**API v1** (`/api/v1`, Sanctum, JSON, rate limit 60/min per token)
```
GET    /api/v1/jobs                       listă anunțuri proprii (filtre, paginare)
POST   /api/v1/jobs                       creare
GET    /api/v1/jobs/{id}                  detalii
PUT    /api/v1/jobs/{id}                  actualizare
DELETE /api/v1/jobs/{id}                  închidere / ștergere
PUT    /api/v1/jobs/by-external/{extId}   upsert după ID-ul din sistemul companiei (idempotent)
GET    /api/v1/public/jobs                anunțuri publice (fără token, rate limit pe IP)
```
Documentație: `/docs/api` (Scramble) + `public/openapi.json` versionat în repo.

---

## 5. Cele 5 șabloane CV de bază

Toate primesc același model de date și se randează din Blade (HTML + PDF):

1. **Europass** – structura și ordinea secțiunilor Europass, sobru, două coloane la datele personale.
2. **Classic** – o coloană, tipografie serif, potrivit pentru domenii tradiționale.
3. **Modern** – bară laterală colorată cu contacte și competențe, conținut în dreapta.
4. **Minimal** – mult spațiu alb, fără culori, ușor de printat și citit de ATS.
5. **Creative / Compact** – antet cu fotografie, accent de culoare configurabil, încape pe o pagină.

Structură în cod: `resources/views/templates/{key}/{show,pdf}.blade.php` + `config/resume_templates.php` (cheie, nume, preview, culori permise). Adăugarea unui șablon nou = un folder nou + o intrare în config (documentat în CONTRIBUTING pentru comunitate).

---

## 6. Confidențialitate (cerința 2)

Setări per CV (`resumes.privacy`, JSON):
```json
{
  "mode": "public | link_only | private",
  "show_email": false, "show_phone": false, "show_address": false,
  "show_birth_date": false, "show_photo": true, "show_last_name": true,
  "hide_in_search": true
}
```
Reguli:
- Pe pagina publică și în PDF-ul public, câmpurile ascunse **nu ajung deloc în HTML** (nu doar CSS ascuns).
- Când CV-ul e ascuns parțial, apare butonul „Contactează” (formular care trimite mesaj persoanei, fără a-i expune emailul).
- Proprietarul vede mereu varianta completă + o previzualizare „cum mă vede un vizitator”.
- Când CV-ul e trimis pe email de proprietar (§8), el poate alege per trimitere: „include datele de contact” (link semnat temporar care arată datele complete).
- `link_only`: `noindex`, nu apare în căutare/sitemap; `private`: 404 pentru alții.

---

## 7. Traduceri RO / RU / EN (cerința 3)

- Două niveluri separate:
  1. **Interfața aplicației** (butoane, meniuri): fișiere `lang/{ro,ru,en}.json`, comutator de limbă.
  2. **Conținutul CV-ului**: traducerea o face **fiecare persoană**. Câmpurile text sunt JSON `{ro, ru, en}`.
- Persoana alege în setările CV-ului ce limbi activează (`enabled_locales`) și care e implicită.
- Editorul de traduceri arată limba sursă alături de limba țintă, cu indicator de completare (ex. „EN: 80%”).
- Pe pagina publică apare selectorul doar pentru limbile activate; câmp netradus -> se afișează limba implicită (configurabil: sau se ascunde).
- `hreflang` între variantele de limbă ale aceluiași CV; URL cu prefix de limbă.
- Opțional (fază ulterioară): buton „sugerează traducere” printr-un serviciu extern configurabil, dezactivat implicit.

---

## 8. Trimitere CV pe email (cerința 4)

Flux:
1. Persoana deschide `/resumes/{id}/send`, introduce **email(uri) companie**, **subiect**, mesaj opțional, limba CV-ului, „atașează PDF” (da/nu).
2. Se creează câte un rând `resume_sends` per destinatar cu `tracking_token` aleator, și un job în coadă.
3. Emailul conține linkul: `https://site/t/{token}` care redirecționează la
   `/{locale}/cv/{slug}?utm_source={domeniul-sau-emailul}&utm_medium=email&utm_campaign=cv_send&utm_content={token}`.
4. La deschidere se salvează view-ul cu `send_id`; în dashboard persoana vede „company@firma.md a deschis CV-ul de 3 ori”.

Decizie de confidențialitate: cerința spune `utm_source = email`. Recomandarea este ca în URL să fie **domeniul** (`firma.md`) sau doar token-ul, iar emailul complet să rămână în baza de date și să fie afișat doar proprietarului în dashboard. Motiv: adresele de email în URL ajung în loguri, analytics și la terți (GDPR). Comportamentul e configurabil: `CV_UTM_SOURCE_MODE=domain|token|email` (implicit `domain`).

Protecții: verificare email obligatorie înainte de trimitere, limită (ex. 20 trimiteri/zi/persoană), blocare trimitere duplicată la aceeași adresă în 24h, `Reply-To` = emailul persoanei, `From` = adresa platformei (SPF/DKIM corecte), link de dezabonare pentru destinatar (lista `email_suppressions`).

---

## 9. Dashboard și statistici (cerința 1)

- Carduri: total vizualizări, vizitatori unici (după `visitor_hash`), vizualizări în ultimele 7/30 zile, trimiteri și rata de deschidere.
- Grafic pe zile (filtru 7/30/90 zile, per CV, per limbă).
- Tabel `utm_source` (+ medium/campaign), referreri, țări (dacă e activă geolocalizarea).
- Tabel trimiteri: destinatar, dată, status, prima deschidere, număr de deschideri.
- Excludere: vizitele proprietarului, boții (user-agent), refresh-uri repetate (dedupe 30 min pe `visitor_hash`).
- Fără cookie-uri de tracking: hash zilnic cu salt rotit, IP-ul brut nu se salvează.

---

## 10. Anunțuri companii (UI + API)

- Companie se înregistrează, își verifică emailul/domeniul; admin poate marca „verificată”.
- CRUD anunțuri în UI, cu câmpuri traductibile RO/RU/EN.
- API cu token Sanctum generat din `/company/api-tokens` (abilități `jobs:read`, `jobs:write`), afișat o singură dată.
- `external_id` + endpoint de upsert permite sincronizare idempotentă din ATS/ERP-ul companiei.
- Răspunsuri JSON consistente (API Resources), erori standard 422/401/403/404/429, paginare.
- Opțional ulterior: webhooks (ex. `job.expired`), aplicare la anunț cu un CV din platformă.

---

## 10A. Import CV: LinkedIn și PDF

Scop: persoana nu completează CV-ul de la zero. Încarcă exportul din LinkedIn sau un PDF, platforma propune secțiunile completate, iar persoana le verifică înainte de salvare.

**Ce permite LinkedIn oficial.** API-ul public („Sign In with LinkedIn” prin OpenID Connect) dă doar nume, email și poză. Experiența, educația și competențele nu sunt disponibile prin API pentru aplicații obișnuite (doar pentru parteneri aprobați), iar scraping-ul profilului încalcă termenii LinkedIn. De aceea importul folosește fișierele pe care persoana le descarcă singură:

1. **Arhiva de date LinkedIn (ZIP)** – recomandat, cel mai complet. LinkedIn: *Settings → Data privacy → Get a copy of your data*. Arhiva vine pe email (de la câteva minute la ~24h) și conține CSV-uri: `Profile.csv`, `Positions.csv`, `Education.csv`, `Skills.csv`, `Languages.csv`, `Certifications.csv`, `Projects.csv`, `Courses.csv`, `Honors.csv`, `Volunteering.csv`, `Email Addresses.csv`, `PhoneNumbers.csv`. Le mapăm 1:1 pe secțiunile CV-ului. Restul arhivei (mesaje, conexiuni etc.) se ignoră și nu se salvează.
2. **PDF-ul profilului LinkedIn** – din profil, *More → Save to PDF*. Trece prin importul PDF, cu reguli dedicate pentru structura acestui PDF.
3. **Login cu LinkedIn (opțional)** – doar pentru autentificare și precompletare nume/poză.

**Import din orice PDF** (pipeline, rulat ca job în coadă):
1. Upload: doar `application/pdf`, max 10 MB, max 10 pagini, rate limit (ex. 10 importuri/zi).
2. Extragere text cu `smalot/pdfparser`.
3. Detectare tip:
   - **PDF Europass cu XML atașat** (Europass include datele structurate în PDF ca să poată fi reimportat) → import exact din XML.
   - **PDF LinkedIn** → parser dedicat.
   - **PDF generic** → parser euristic: titluri de secțiuni în RO/RU/EN („Experiență”, „Опыт работы”, „Experience”…), regex pentru perioade, email, telefon, linkuri.
4. **Extractor AI** (decis: inclus). Se activează din `.env`: `CV_IMPORT_AI_DRIVER=anthropic|openai|ollama` + cheia/URL-ul furnizorului. Dacă AI-ul **nu e configurat**, dă eroare sau timeout, importul **trece automat pe parserul PDF propriu al sistemului** (pașii 2–3), fără ca persoana să rămână blocată. Persoana e informată înainte de import că textul merge la furnizorul AI (GDPR); cu Ollama rulează local, fără terți.
5. **Ecran de verificare**: textul extras în stânga, secțiunile propuse în dreapta; persoana acceptă, editează sau respinge fiecare secțiune. Abia apoi se creează/completează CV-ul (în limba detectată, setată ca limbă implicită).
6. PDF scanat (fără text): în Docker se poate activa OCR (`tesseract`, opțional); pe shared hosting se afișează un mesaj clar că PDF-ul nu conține text.

GDPR: fișierul încărcat se șterge imediat după procesare; draftul de import expiră în 24h; nu se păstrează nimic din arhiva LinkedIn în afară de ce acceptă persoana.

---

## 11. Deploy pe trei platforme

### 11.1 Docker (implicit)
- `docker-compose.yml`: `app` (PHP 8.6-FPM + extensii: pdo_pgsql, pdo_mysql, pdo_sqlite, intl, gd, zip, bcmath, opcache), `web` (Nginx), `db` (PostgreSQL 18), `mailpit` (emailuri locale), `queue` (`php artisan queue:work`), `scheduler` (`php artisan schedule:work`).
- `Dockerfile` multi-stage: stage Node construiește asset-urile, stage final doar PHP (fără Node în imagine).
- `make up` / `composer setup` pentru prima pornire (key, migrate, seed demo).

### 11.2 IIS (Windows)
- `public/web.config` cu regulile URL Rewrite (echivalentul `.htaccess`), handler FastCGI pentru PHP 8.6 NTS (sau minim 8.3).
- Document root = folderul `public`. Permisiuni de scriere pentru `IIS_IUSRS` pe `storage` și `bootstrap/cache`.
- Cozi și scheduler: **Task Scheduler** la fiecare minut rulează `php artisan schedule:run`; scheduler-ul rulează `queue:work --stop-when-empty`.
- Ghid în `docs/deploy/iis.md` (module necesare: URL Rewrite, FastCGI; `php.ini` recomandat).

### 11.3 Shared hosting
- Arhivă de release construită în CI: `vendor/` + `public/build/` incluse, fără nevoie de Node sau Composer pe server.
- Varianta `public_html`: conținutul din `public/` merge în `public_html`, restul aplicației într-un folder deasupra; `index.php` ajustat prin variabila `APP_BASE_PATH` (documentat). Alternativ, `.htaccess` în rădăcină care redirecționează spre `public/`.
- Un singur cron: `* * * * * php /home/user/app/artisan schedule:run`, iar scheduler-ul rulează `queue:work --stop-when-empty --max-time=50`.
- `QUEUE_CONNECTION=database`, `CACHE_STORE=database` sau `file`, `SESSION_DRIVER=database`.
- Instalator web simplu (opțional) sau instrucțiuni pas cu pas pentru `.env`, `php artisan migrate --force` și `php artisan app:ensure-admin` prin cron/SSH.
- Funcționează cu MySQL sau SQLite.

---

## 12. Securitate și GDPR

- Policies Laravel pentru fiecare resursă (persoana își vede doar CV-urile ei; compania doar anunțurile ei).
- Validare prin FormRequest, protecție CSRF, rate limiting la login, trimitere email, API, formular de contact.
- Upload foto: doar imagini, redimensionare, eliminare EXIF, stocare pe disk `public` cu nume aleatoare.
- Datele personale din `resume_personal` criptate în DB (cast `encrypted`) unde nu e nevoie de căutare.
- GDPR: export al tuturor datelor (JSON + PDF), ștergere cont (soft delete + purge după 30 zile), politică de confidențialitate și termeni, retenție statistici (ex. view-uri brute 13 luni, apoi doar agregat).
- Fără tracking terț implicit; analytics opțional, configurat de cel care instalează.
- Headere de securitate (CSP, HSTS), `noindex` pentru CV-uri `link_only`.
- `SECURITY.md` cu proces de raportare vulnerabilități.

---

## 13. Testare, CI, documentație

- **Pest**: teste de feature pentru fiecare cerință (vizibilitate date, traduceri cu fallback, tracking view + utm, trimitere email cu `Mail::fake()`, API cu token/abilități, policies).
- Matrice CI (GitHub Actions): PHP 8.3 și 8.6 × SQLite, PostgreSQL și MySQL; Pint, Larastan, Pest, build asset-uri, generare `openapi.json` și verificare că e la zi.
- Job de release: arhivă pentru shared hosting + imagine Docker publicată în GHCR.
- Documentație în repo: `README.md` (pornire rapidă Docker), `docs/deploy/{docker,iis,shared-hosting}.md`, `docs/api.md`, `CONTRIBUTING.md` (inclusiv cum adaugi un șablon CV), `LICENSE`, `CODE_OF_CONDUCT.md`.

---

## 14. Faze și prompturi de implementare

Ordinea recomandată. Fiecare fază se termină cu teste verzi și se livrează direct pe `main`.

**Flux de livrare (fără PR, fără confirmare manuală):** pentru fiecare fază se ia o clonă proaspătă a `main`, se implementează, se rulează toate testele (Pest, Pint, Larastan, build asset-uri, iar pentru deploy și `docker compose up` + smoke test). Doar dacă totul trece, se face automat push pe `main`. Dacă ceva pică, se repară și se retestează; nimic stricat nu ajunge pe `main`. CI-ul de pe GitHub rulează aceleași verificări după fiecare push.

### Faza 1 – Schelet proiect + Docker ✅ (livrată 2026-12-13)
```
Creează un proiect Laravel 13 (ultima stabilă) în rădăcina repo-ului vadikonline1/resume,
cu starter kit-ul oficial Livewire (autentificare, verificare email, 2FA), PHP 8.4.
Adaugă: docker-compose.yml (app php-fpm 8.4 cu extensiile pdo_mysql, pdo_sqlite, intl, gd,
zip, bcmath, opcache; nginx; mariadb; mailpit; serviciu queue; serviciu scheduler),
Dockerfile multi-stage (asset-uri construite cu Node într-un stage separat, imaginea finală
fără Node), Makefile cu up/down/test/fresh. Configurează QUEUE_CONNECTION, CACHE_STORE și
SESSION_DRIVER pe database. Adaugă Pest, Pint, Larastan și un workflow GitHub Actions
(PHP 8.3/8.4 × SQLite/MySQL). Licență MIT, README cu pornire rapidă în Docker.
Verifică: `docker compose up` pornește aplicația, login funcționează, testele trec.
```

**Livrat în Faza 1:**
- Laravel 13.46 + starter kit-ul oficial Livewire (Livewire 4, Flux, Fortify): înregistrare, login, verificare email, resetare parolă, 2FA, passkeys, confirmare parolă, setări profil/securitate.
- `Dockerfile` multi-stage (`base` → `vendor` → `assets` cu Node → `app` fără Node; plus `web` cu Nginx și `test` pentru verificări), extensiile instalate cu `install-php-extensions`.
- `docker-compose.yml`: app (PHP 8.6), web (port 8004), db (PostgreSQL 18), mailpit (8025), queue, scheduler. `APP_KEY` se generează automat la prima pornire și se păstrează în volumul `storage`; migrările rulează în containerul `app`.
- `Makefile`: `up`, `down`, `test`, `fresh` (+ `logs`, `shell`, `ps`, `build`).
- `QUEUE_CONNECTION`, `CACHE_STORE`, `SESSION_DRIVER` = `database` (în `.env.example` și în Docker).
- Pest (testele starter kit-ului convertite), Pint, Larastan nivel 7; `composer test` le rulează pe toate.
- CI GitHub Actions (`.github/workflows/ci.yml`): Pint + Larastan (PHP 8.6), Pest pe PHP 8.3/8.6 × SQLite/PostgreSQL/MySQL, test de fum `docker compose up` + `make test` în container.
- `LICENSE` (MIT), `README.md` cu pornire rapidă în Docker.
- Pagina **Home** (`/`) a proiectului în locul paginii demo Laravel: prezentare, funcționalități, „cum funcționează”, secțiune pentru companii; link „Home” în navigarea aplicației. Lista de anunțuri de pe Home vine în Faza 9.

**Decizii luate în Faza 1:**
- **PHP 8.6 și PostgreSQL 18** (cerute la review, 2026-12-13): imaginea Docker și CI folosesc PHP 8.6; baza implicită în Docker este PostgreSQL. Minimul la rulare rămâne 8.3, iar MySQL/MariaDB și SQLite rămân suportate (testate în CI) pentru shared hosting.
- **Pest 4 în loc de Pest 5**: Pest 5 cere PHP 8.4, iar planul cere rulare și pe 8.3 (și CI pe 8.3). Trecem la Pest 5 când ridicăm minimul la 8.4.
- **Fonturi locale**: fontul interfeței (Instrument Sans) vine din pachetul npm `@fontsource/instrument-sans`, nu de la un CDN extern. Fără cereri la terți la build sau în browser (GDPR). Atenție: Instrument Sans nu are chirilice; pentru RU se folosește fontul de rezervă al sistemului până alegem un font cu chirilice (Faza 2/4).
- Fișierele Livewire **nu** au prefixul ⚡ (scriptul opțional al starter kit-ului nu a fost rulat), ca numele să fie portabile pe Windows/IIS și în arhivele zip.
- Verificarea parolelor compromise (`uncompromised()`, activă în producție) apelează `api.pwnedpasswords.com`; dacă serviciul nu răspunde, înregistrarea merge mai departe și eroarea apare în log.

### Faza 2 – Roluri, limbi interfață, companii ✅ (livrată 2026-12-13)
```
Rolurile există deja (users.role + App\Enums\UserRole, admin global din ADMIN_* prin
app:ensure-admin). Adaugă alegerea rolului la înregistrare, middleware/Gate pentru admin,
tabelele companies și company_user,
middleware pentru limbă cu prefix /{locale} (ro, ru, en; implicit ro) și fișiere
lang/{ro,ru,en}.json pentru tot textul UI existent. La înregistrare utilizatorul alege
„persoană” sau „companie”. Policies de bază și teste Pest pentru acces pe roluri.
```

**Livrat în Faza 2 (2026-12-13):**
- **Înregistrare cu tipul contului**: „Candidat” (`person`) sau „Companie” (`company`); pentru companie se cere numele firmei și se creează compania cu utilizatorul ca `owner`. Rolul `admin` nu se poate alege (doar din `.env` sau din panoul admin). Link-ul „Creează un cont de companie” de pe Home preselectează tipul.
- **Companii**: tabelele `companies`, `company_user`, `company_invitations`; profil detaliat (denumire juridică, cod fiscal IDNO/CUI, mărime, domeniu, site, email, telefon, țară, oraș, descriere) la `/company`; slug unic generat automat.
- **Membri** (`/company/members`): proprietarii invită pe email (link valabil 7 zile, în DB doar hash-ul token-ului), schimbă rolul owner/member, elimină membri; compania păstrează mereu cel puțin un proprietar; membrii pot părăsi compania. Invitatul fără cont se înregistrează direct din invitație (emailul e considerat confirmat); un candidat care acceptă devine cont de companie.
- **Administrare** (`/admin`, Gate `admin`): statistici, utilizatori (căutare, filtre rol/stare, schimbare rol, suspendare/reactivare; nu pe propriul cont), companii (filtru verificate/în așteptare, verificare, editare, ștergere, membri). Contul suspendat e deconectat la următoarea cerere.
- **Navigare și dashboard pe roluri**: meniul „Companie” doar pentru conturile de companie, „Administrare” doar pentru admin; dashboard diferit pentru candidat, companie și admin.
- **Policies**: `CompanyPolicy` (view/create/update/manageMembers/verify/delete), `UserPolicy` (viewAny/changeRole/suspend), middleware `role:` pentru zona companiei.
- **Limbi interfață RO / RU / EN**: middleware `SetLocale` (prefix `/{locale}` → preferința contului → sesiune → `Accept-Language` → `APP_LOCALE`, implicit `ro`), comutator în meniu/Home/autentificare (`/locale/{lang}`), limba în *Setări → Profil*, `hreflang` + canonical pe Home. Tot textul UI în `lang/{ro,ru,en}.json` (inclusiv emailurile Laravel și paginarea), validări/autentificare în `lang/{ro,ru,en}/*.php`.
- **Teste**: înregistrare pe roluri, profil/membri/invitații, admin, policies, limbi; test care pică dacă un text din view-uri nu are traducere sau dacă fișierele de limbă au chei diferite. E2E Playwright (desktop + mobil): `qa/e2e-faza2.js` în fișierele proiectului.
- Seeder: cont demo de companie `company@example.com` / `password` cu „Demo Company”.
- **Confirmare manuală și 2FA extins** (cerut la review, 2026-12-14): administratorul poate confirma manual emailul unui utilizator și poate reseta 2FA din `/admin/users`. Autentificarea în doi pași poate fi aplicația TOTP, codul pe **email** sau codul pe **Telegram** (botul configurat cu `TELEGRAM_BOT_TOKEN`/`TELEGRAM_BOT_USERNAME`, implicit `useename_bot`). La login utilizatorul alege metoda activă; codurile expiră în 10 minute, au 5 încercări și sunt limitate la 5 trimiteri. În *Setări → Profil* există câmpul **Telegram ID** cu link la bot; botul răspunde la `/start` cu ID-ul (comanda `telegram:poll` din scheduler, fără webhook).
- **Validare live a parolei** (cerută la review, 2026-12-14): la înregistrare și la resetarea parolei, cerințele din `Password::defaults()` (lungime, literă mică/mare, cifră, simbol) se bifează pe măsură ce scrii, plus „Parolele coincid”; butonul rămâne blocat până când tot formularul e valid (`App\Support\PasswordRequirements` + `passwordForm` în `resources/js/app.js`, aceleași expresii ca pe server). Verificarea „parolă compromisă” rămâne doar pe server. E2E: `qa/e2e-password.js`.

**Decizii și abateri în Faza 2:**
- **Prefixul `/{locale}` doar pe paginile publice** (acum Home: `/ro`, `/ru`, `/en`; în fazele următoare CV-ul public și anunțurile, ca în §4). Paginile din cont (`/dashboard`, `/company`, `/admin`, setări) folosesc limba salvată în cont, ca să nu dublăm toate rutele Fortify/Livewire.
- **Un utilizator face parte din cel mult o companie** (tabela pivot permite mai multe; restricția e în invitații și la crearea profilului). Se poate relaxa mai târziu cu un „switch” de companie.
- **Logo-ul companiei** (`logo_path`) există în tabel, dar upload-ul vine odată cu prelucrarea imaginilor (Faza 5/12: redimensionare, fără EXIF).
- `config('app.default_locale')` ține limba implicită, pentru că `App::setLocale()` suprascrie `app.locale` în timpul cererii.
- Fontul Instrument Sans nu are chirilice; în rusă se folosește fontul de rezervă al sistemului (rezolvat în Faza 4: Noto Sans cu subsetul chirilic e fontul de rezervă al interfeței).

### Faza 3 – Model CV + constructor ✅ (livrată 2026-12-14)
```
Implementează modelul de date din docs/PLAN.md §3: resumes, resume_sections, resume_items,
resume_personal, cu spatie/laravel-translatable pentru câmpurile text (ro, ru, en) și
cast encrypted pe datele personale sensibile. Construiește în Livewire 4 editorul de CV:
listă secțiuni (tipurile Europass), adăugare/editare/ștergere elemente, reordonare
drag&drop, upload foto (fără EXIF, redimensionat), previzualizare live. Slug public unic.
Teste Pest: CRUD, policies (nimeni nu editează CV-ul altcuiva), validări.
```

**Livrat în Faza 3 (2026-12-14):**
- **Tabele** `resumes` (soft delete), `resume_personal`, `resume_sections`, `resume_items` (migrarea `2026_12_14_000000_create_resumes_tables.php`); modele `Resume`, `ResumePersonal`, `ResumeSection`, `ResumeItem` cu factory-uri.
- **Traduceri conținut** cu `spatie/laravel-translatable` ^6.14 (6.15 cere PHP 8.4, deci Composer ține 6.14 cât timp minimul e 8.3): `headline`, titlul secțiunii, `title/subtitle/location/description` pe elemente sunt `{ro, ru, en}`.
- **Criptare**: `email`, `phone`, `address`, `birth_date` din `resume_personal` au cast `encrypted` (coloane `text`). Testul verifică explicit că valorile nu apar în clar în DB.
- **Enum-uri**: `ResumeSectionType` (tipurile Europass, câmpurile formularului per tip, etichete, `defaults()`), `LanguageLevel` (CEFR A1–C2, 5 competențe Europass), `SkillLevel`.
- **Lista CV-uri** `/resumes` (Livewire `pages::resumes.index`): creare (nume + limba CV-ului), duplicare completă (inclusiv fotografia, slug nou, nepublicat), ștergere (soft delete). Limită `CV_MAX_PER_USER` (implicit 10) în `config/resumes.php`. Doar conturile `person` (middleware `role:person` + `ResumePolicy`).
- **Constructor** `/resumes/{id}/edit` (`pages::resumes.edit`): date personale (+ până la 6 linkuri), fotografie, secțiuni (adăugare, redenumire, ascundere, ștergere, reordonare), elemente (adăugare/editare/ștergere în modal, câmpuri după tipul secțiunii, perioade lună/an + „În prezent”, nivel CEFR sau limbă maternă), **drag & drop** cu `wire:sort` din Livewire 4 (fără bibliotecă JS în plus) plus „Mută mai sus/jos” din meniu (accesibil de la tastatură și pe mobil), **previzualizare live** (se actualizează la fiecare salvare), setări (nume, slug, limba principală, limbile CV-ului).
- **Limba de editare**: dacă CV-ul are mai multe limbi activate, apare selectorul; fiecare limbă se salvează separat, elementele netraduse au marcajul „Netradus”, iar previzualizarea folosește limba principală pentru câmpurile goale.
- **Fotografie** (`App\Support\ResumePhotoProcessor`, doar GD): JPG/PNG/WebP, max 5 MB (`CV_PHOTO_MAX_KB`), min 100×100, protecție la imagini uriașe (40 MP), rotire după EXIF, redimensionare la max 600 px, recodare JPEG, deci EXIF/GPS eliminate. Stocată pe discul **privat** `local` (`resume-photos/<aleator>.jpg`) și servită prin `GET /resumes/{id}/photo` doar proprietarului (și adminului). Nu cere `storage:link`, deci merge identic pe IIS și shared hosting.
- **Slug public** `nume-xxxxxx` (sufix aleator de 6 caractere), unic inclusiv față de CV-urile șterse; editabil în setări (litere mici, cifre, cratime).
- **Confidențialitate**: coloana `privacy` se completează la creare cu valorile implicite din §6 (`mode=private`, totul ascuns). Interfața de setare vine în Faza 5.
- **Navigare**: grupul „CV → CV-urile mele” în meniu (doar candidați), dashboard-ul candidatului are cardul „CV-urile mele” activ și pasul „Primul CV creat”.
- **Seeder**: `test@example.com` primește un CV demo „CV Developer” (RO + EN, experiență, educație, limbi, competențe digitale) prin `DemoResumeSeeder`.
- **Teste**: `tests/Feature/Resumes/*` (CRUD, editor, fotografie fără EXIF, acces) + `tests/Unit/ResumePolicyTest.php`; 130 de teste în total. E2E Playwright desktop + mobil: `qa/e2e-faza3.js` în fișierele proiectului (44 de pași, inclusiv drag & drop real).

**Decizii și abateri în Faza 3:**
- `resume_items.data` din schița inițială a devenit coloane traductibile separate (`title`, `subtitle`, `location`, `description`) + `meta` netradus. Motiv: `spatie/laravel-translatable` lucrează pe coloane, editorul de traduceri din Faza 6 poate număra procentul de completare per câmp, iar importul din Faza 3A mapează direct pe aceste câmpuri.
- Tipul `personal` a fost scos din `resume_sections`: datele personale formează mereu antetul CV-ului (`resume_personal`).
- `resumes.title` (numele intern, ex. „CV Developer”) adăugat, ca persoana să își deosebească CV-urile.
- Fotografia stă pe discul privat, nu pe `public` (cum scria §12): pagina publică din Faza 5 trebuie să o servească printr-o rută care verifică `privacy.show_photo` și `mode`.
- Câmpurile netraduse cad pe limba principală (comportamentul implicit din §7); varianta „ascunde netradus” rămâne pentru Faza 6.

**De știut pentru fazele următoare:**
- **Faza 3A (import)**: creează CV-ul cu `Resume::create()` + `initialize()` (antet + secțiuni implicite) sau adaugă secțiuni cu `$resume->addSection(type, title, locale)`; elementele se salvează ca în `DemoResumeSeeder::item()` (`setTranslations` pe câmpurile text, `meta` pentru url/level/native/cefr, date `Y-m-01`). Tipurile și câmpurile permise sunt în `ResumeSectionType::fields()`.
- **Faza 4 (șabloane)**: `resources/views/resumes/preview.blade.php` este previzualizarea provizorie din editor; se înlocuiește cu `ResumeViewModel` + `templates/{key}/show.blade.php`. `template_key` există deja (implicit `europass`). Fotografia: `Storage::disk('local')->path($resume->photo_path)` pentru PDF.
- **Faza 5 (public)**: `Resume::defaultPrivacy()` are cheile din §6; antetul are `fullName()`, iar `ResumeItem::text($field, $locale)` face fallback pe limba principală.
- **Faza 6 (traduceri)**: setările de limbi (`default_locale`, `enabled_locales`) se editează deja din modalul „Setări”; editorul alăturat și procentele de completare rămân de făcut.

### Faza 3A – Import din LinkedIn și PDF ✅ (livrată 2026-12-14)
```
Implementează importul din docs/PLAN.md §10A și tabelul resume_imports din §3.
1) Import arhivă LinkedIn (ZIP): citește CSV-urile Profile, Positions, Education, Skills,
   Languages, Certifications, Projects, Courses, Honors, Volunteering, Email Addresses,
   PhoneNumbers (toleră coloane lipsă și antete diferite între versiuni de export),
   ignoră restul fișierelor, protecție la zip bomb și path traversal.
2) Import PDF cu smalot/pdfparser ca job în coadă: detectare PDF Europass cu XML atașat
   (import exact), PDF LinkedIn „Save to PDF” (parser dedicat), PDF generic (parser euristic
   cu titluri de secțiuni RO/RU/EN, perioade, email, telefon, linkuri).
3) Interfață ImportExtractor cu implementările AiExtractor și HeuristicExtractor:
   AiExtractor (driver anthropic|openai|ollama din .env) e folosit când e configurat;
   dacă lipsește configurarea, dă eroare sau timeout, se folosește automat
   HeuristicExtractor (parserul PDF propriu). Notificare GDPR înainte de trimiterea
   textului la un furnizor extern. Teste pentru fallback (AI absent / AI care eșuează).
4) Ecran Livewire de verificare: text extras vs secțiuni propuse, acceptare/editare/respingere
   per secțiune, apoi creare CV nou sau completare CV existent.
5) Ștergere fișier după procesare, expirare draft după 24h (scheduler), rate limit.
Fixturi de test în tests/Fixtures/imports (arhivă LinkedIn anonimizată, PDF LinkedIn,
PDF Europass, PDF generic RO și RU, PDF scanat). Teste Pest pentru fiecare tip de sursă,
pentru cazurile de eroare și pentru policies.
```

**Livrat în Faza 3A (2026-12-14):**
- **Tabel** `resume_imports` (migrarea `2026_12_14_100000`), model `ResumeImport` (`Prunable`), enum-uri `ResumeImportSource` și `ResumeImportStatus`, `ResumeImportPolicy` (doar proprietarul). Coloane în plus față de §3: `original_name`, `use_ai` (consimțământul pentru AI), `extracted_text`, `error`. `draft` și `extracted_text` sunt criptate (`encrypted`).
- **Ecrane**: `/resumes/import` (încărcare PDF sau ZIP, tipul real după primii octeți, nu după extensie; lista importurilor recente) și `/resumes/import/{id}` (verificare: text extras în stânga, secțiuni propuse în dreapta, fiecare secțiune bifată/debifată și editabilă, elemente eliminabile; salvare ca **CV nou** sau **adăugare la un CV existent**). Buton „Importă din LinkedIn sau PDF” în lista de CV-uri.
- **Pipeline** (`App\Imports\ResumeImportProcessor`, rulat de jobul `ProcessResumeImport` în coadă): arhivă LinkedIn → `LinkedInArchiveParser`; PDF (`smalot/pdfparser` ^2.15, limită 10 pagini) → XML Europass atașat (`EuropassXmlParser`, SkillsPassport v3 și „Candidate” din editorul europass.eu) → import exact; altfel PDF LinkedIn (`LinkedInPdfParser`, inclusiv mai multe funcții la aceeași companie) sau PDF generic (`GenericTextParser`: titluri RO/RU/EN, perioade „03.2021 – prezent”, „янв. 2020 – настоящее время”, email, telefon, linkuri, limbi CEFR/maternă).
- **Format comun** `App\Imports\ImportDraft`: orice sursă (parser, AI, formularul de verificare) trece prin `normalize()` (tipuri cunoscute, doar câmpurile tipului, lungimile din editor, date `YYYY-MM`, URL-uri http(s), fără HTML).
- **AI** (`AiExtractor`, interfața `ImportExtractor` + `HeuristicExtractor`): `CV_IMPORT_AI_DRIVER=anthropic|openai|ollama`, apel HTTP cu clientul Laravel și răspuns JSON cu schemă (structured outputs). Implicit `claude-opus-5-5` cu efort `low` (Anthropic), `gpt-5-mini` (OpenAI), `llama3.2` (Ollama); se schimbă cu `CV_IMPORT_AI_MODEL`. Orice eroare, timeout, JSON invalid sau refuz → **parserul propriu automat**, cu avertisment în ecranul de verificare. Arhivele LinkedIn și PDF-urile Europass nu folosesc niciodată AI.
- **GDPR**: bifa AI e debifată implicit la furnizorii externi (textul pleacă doar cu acordul persoanei), bifată la Ollama (local). Fișierul se șterge imediat după procesare (și la eșec); după salvare draftul și textul se golesc; `model:prune` (programat orar în `routes/console.php`) șterge importurile mai vechi de 24h. Mesajele de eroare se scriu în limba persoanei, chiar dacă jobul rulează în worker.
- **Siguranță arhivă**: nu se dezarhivează pe disc; se citesc în memorie doar CSV-urile profilului, cu limite pe fișier (5 MB), total (20 MB), raport de compresie și număr de intrări; intrările cu `..`, căi absolute sau litere de disc sunt ignorate; mesajele și conexiunile nu se citesc deloc.
- **Limite** (`config/resumes.php` → `import`): `CV_IMPORT_MAX_KB` (10 MB), `CV_IMPORT_MAX_PAGES` (10), `CV_IMPORT_DAILY_LIMIT` (10 importuri/24h).
- **Aplicare** (`App\Actions\Resumes\ApplyResumeImport`): CV nou în limba detectată (limba principală); la un CV existent se adaugă limba detectată, se completează doar câmpurile personale goale, secțiunile unice primesc elementele în secțiunea existentă. Limbile: un singur nivel CEFR se pune pe toate cele 5 competențe Europass.
- **Teste**: `tests/Feature/Imports/*` (arhivă LinkedIn, zip bomb, path traversal, antete vechi; Europass v3 și Candidate, PDF LinkedIn, PDF RO, PDF RU, scanat, prea multe pagini; AI absent / fără consimțământ / eroare 5xx / timeout / JSON invalid / refuz / OpenAI / Ollama; verificare, CV nou, CV existent, sanitizare, policies, limită CV, prune, criptare) + `tests/Unit/Imports/DateParserTest.php`; 190 de teste în total. Fixturi fictive în `tests/Fixtures/imports` (generate cu `generate.py`). E2E Playwright desktop + mobil: `qa/e2e-faza3a.js` în fișierele proiectului (44 de pași).

**Decizii și abateri în Faza 3A:**
- AI-ul se apelează prin HTTP direct (clientul Laravel), nu prin SDK-uri: un singur mecanism pentru trei furnizori, fără dependențe în plus pe shared hosting, testabil cu `Http::fake()`.
- OCR pentru PDF-uri scanate nu e inclus: se afișează mesajul că PDF-ul nu are text. Se poate adăuga ulterior (tesseract opțional în Docker).
- Formatul „Candidate” Europass e implementat după structura cunoscută a XML-ului (HR-XML/Europass); fixtura e construită de noi. De verificat pe un PDF Europass real când apare unul.

**De știut pentru fazele următoare:**
- Importul creează CV-uri cu `privacy` implicit (privat); Faza 5 nu are nimic special de făcut.
- Dacă Faza 6 adaugă „ascunde netradus”, CV-urile completate dintr-un import în altă limbă au elemente doar în limba importului.

### Faza 4 – Cele 5 șabloane + PDF ✅ (livrată 2026-12-14)
```
Creează sistemul de șabloane din docs/PLAN.md §5: config/resume_templates.php și
resources/views/templates/{europass,classic,modern,minimal,creative}/{show,pdf}.blade.php.
Toate primesc un ResumeViewModel comun (date deja filtrate după confidențialitate și limbă).
Export PDF cu barryvdh/laravel-dompdf (fonturi cu suport chirilic pentru RU, ex. DejaVu Sans).
Selector de șablon cu miniaturi în editor. Teste: fiecare șablon randează HTML și PDF
fără erori pentru un CV demo în toate cele 3 limbi.
```

**Livrat în Faza 4 (2026-12-14):**
- **Șabloane** `europass`, `classic`, `modern`, `minimal`, `creative` în `resources/views/templates/{cheie}/{show,pdf}.blade.php`, plus `templates/_partials/` (corpul secțiunilor comun: perioadă în stânga sau pe rândul titlului, grila CEFR sau limbi pe o linie, etichete pentru competențe; documentul PDF comun). Registrul în `config/resume_templates.php` (nume, descriere, miniatură `public/images/templates/{cheie}.svg`, culori de accent permise, `page_band` opțional) citit prin `App\Resumes\ResumeTemplates`.
- **`App\Resumes\ResumeViewModel`**: datele CV-ului într-o singură limbă, gata de afișat: antet, contacte (cu etichete), linkuri doar http(s), secțiuni vizibile și nevide, elemente cu fallback pe limba principală, nivelul CEFR rezumat („B2–C1”). Primește opțional setările de confidențialitate din §6: câmpurile ascunse (email, telefon, adresă, data nașterii, fotografia) nu intră deloc în obiect, iar `show_last_name=false` lasă doar inițiala. Fără setări = vederea proprietarului (date complete).
- **`App\Resumes\ResumeRenderer`**: `viewModel()`, `html($cv, $photoUrl)`, `pdf($cv)`, `fileName($cv)`. Etichetele se traduc în limba CV-ului (limba aplicației se schimbă doar pe durata randării și se restabilește). PDF-ul folosește `barryvdh/laravel-dompdf` ^3.1 (A4, fără acces la rețea, fără PHP/JS în HTML), fotografia inline ca data URI.
- **Fonturi**: în PDF DejaVu Sans / DejaVu Serif (incluse în dompdf; diacritice românești ș/ț și chirilice verificate în teste prin extragerea textului din PDF). Pe web Noto Sans / Noto Serif din `@fontsource` (subseturi latin, latin-ext, cyrillic) prin pluginul de fonturi din `vite.config.js`; Noto Sans e și fontul de rezervă al interfeței pentru rusă, iar Instrument Sans primește și subsetul latin-ext.
- **Coloană nouă** `resumes.template_color` (migrarea `2026_12_14_200000`): doar culorile din config; la schimbarea șablonului se păstrează culoarea dacă e permisă, altfel prima din listă (sau `null` pentru șabloanele fără culoare).
- **Editor**: card „Șablon” deasupra previzualizării, cu cele 5 miniaturi (radiogroup accesibil), culorile de accent pentru Modern și Creative, butonul **„Descarcă PDF”** (în limba de editare). Previzualizarea folosește acum șablonul ales; `resources/views/resumes/preview.blade.php` a fost șters.
- **Rută** `GET /resumes/{id}/pdf?lang=ro|ru|en[&inline=1]` (`ResumePdfController`, policy `view`: proprietarul și adminul). O limbă neactivată cade pe limba principală. Numele fișierului: `nume-prenume-cv-{limba}.pdf`.
- **Seeder**: CV-ul demo are acum și rusa (RO + EN + RU).
- **Teste**: `tests/Feature/Resumes/ResumeTemplatesTest.php` (fiecare șablon × fiecare limbă în HTML și PDF, diacritice, fotografie, secțiuni ascunse, escaping/XSS, confidențialitate în HTML și PDF, culori, limba restabilită, descărcare și acces, selectorul din editor); 211 teste în total. E2E Playwright desktop + mobil: `qa/e2e-faza4.js` în fișierele proiectului (54 de pași).

**Decizii și abateri în Faza 4:**
- dompdf nu împarte pe pagini un rând de tabel mai înalt decât pagina (rezultă pagini goale). În PDF, șabloanele cu două coloane nu folosesc tabel: Modern pune bara laterală cu `position: absolute` pe prima pagină și conținutul curge în dreapta, iar fundalul colorat al barei e desenat de `ResumeRenderer` la începutul fiecărei pagini (callback dompdf `begin_page_render`, configurat prin `page_band`); Creative pune coloana din dreapta absolut lângă începutul conținutului. Pe web ambele folosesc tabel, cu coloane stivuite sub 640 px.
- Bara laterală (Modern) și coloana din dreapta (Creative) trebuie să încapă pe prima pagină; conținutul lung din secțiunile principale continuă pe pagini noi fără probleme.
- Șablonul Minimal nu afișează fotografia și nu folosește grile (text liniar pentru ATS).
- Stilurile fiecărui șablon stau în `<style>` cu prefixul `.cv-{cheie}`, nu în Tailwind: același CSS servește și pentru dompdf (care nu știe flex/grid), iar șabloanele comunității nu depind de build-ul front-end.

**De știut pentru fazele următoare:**
- **Faza 5 (public)**: `ResumeRenderer::viewModel($resume, $locale, privacy: $resume->privacy)` dă deja datele filtrate; pagina publică pune `html($cv, <ruta publică a fotografiei>)` într-un layout public, iar `/{locale}/cv/{slug}/pdf` folosește `pdf($cv)`. Testele din Faza 4 verifică deja că email/telefon/adresă lipsesc din HTML și PDF când sunt ascunse.
- **Faza 8 (trimitere pe email)**: atașamentul PDF = `$renderer->pdf($renderer->viewModel(...))` + `fileName()`.
- **Șablon nou** (comunitate): folder nou în `resources/views/templates/{cheie}/` cu `show.blade.php` (primește `$cv` și `$pdf`) și `pdf.blade.php` (de regulă `@include('templates._partials.pdf-document', ...)`), miniatură SVG și intrare în config. De documentat în CONTRIBUTING (Faza 12).

**Ajustări 2026-12-15 (import Europass și șabloane după modelele trimise):**
- Importul din PDF-ul Europass citește complet XML-ul atașat: rezumatul („Despre mine”), linkurile din canalele „Social Media”/„InstantMessage” (LinkedIn, Telegram), adresa cu codul poștal, limba maternă (`PrimaryLanguageCode`), competențele digitale din `Skills`, permisul (`Licenses`), localitatea studiilor și descrierile cu buline (HTML-ul din XML devine rânduri cu „• ”). Titlul profesional lipsește în Europass: se ia din funcția actuală (sau cea mai recentă) din experiență.
- Șablonul Europass arată ca PDF-ul Europass (fotografie rotundă lângă nume, titluri de secțiune cu punct și linie, perioada în stânga).
- Șabloane noi: `navy`, `sand`, `violet`, `slate` (config `page_header` = antet colorat doar pe prima pagină, `page_band.color` = culoare fixă pentru bara laterală). Fotografia rămâne rotundă în toate (dompdf nu desenează hexagoane).

### Faza 5 – Pagina publică + confidențialitate ✅ (livrată 2026-12-14)
```
Implementează /{locale}/cv/{slug} și /{locale}/cv/{slug}/pdf conform docs/PLAN.md §6:
moduri public/link_only/private, câmpuri ascunse eliminate complet din HTML și PDF,
formular „Contactează” care trimite mesaj fără a expune emailul, previzualizare
„cum mă vede un vizitator” pentru proprietar, noindex pentru link_only, hreflang între limbi.
Teste Pest care verifică explicit că email/telefon/adresă NU apar în răspuns când sunt ascunse.
```

**Livrat în Faza 5 (2026-12-14):**
- **Rute publice** (`PublicResumeController`): `GET /{locale}/cv/{slug}` (pagina), `GET /{locale}/cv/{slug}/pdf` (PDF public, `?download=1` pentru descărcare, limită `CV_PUBLIC_PDF_PER_MINUTE`=20/min pe IP), `GET /cv/{slug}/photo` (fotografia, doar dacă `show_photo`), `POST /{locale}/cv/{slug}/contact` (formularul „Contactează”), `GET /cv/{slug}` (redirect la limba principală). Limba din URL e și limba interfeței; o limbă neactivată în CV face redirect la limba principală.
- **Moduri** (§6): `public` și `link_only` se deschid de oricine are linkul, `private` dă 404 (inclusiv PDF și fotografie). CV-urile șterse și cele ale conturilor suspendate dau 404. Proprietarul (și adminul, pentru moderare) văd orice mod, cu o bară care spune ce văd vizitatorii.
- **Date ascunse**: pagina și PDF-ul folosesc `ResumeRenderer::viewModel(..., privacy: $resume->privacySettings())`, deci câmpurile ascunse nu ajung în HTML/PDF. Proprietarul vede implicit varianta pentru vizitatori și, cu `?full=1` (doar el), varianta completă; vizitatorii care adaugă `?full=1` primesc tot varianta filtrată.
- **SEO**: `noindex, nofollow` (meta + antet `X-Robots-Tag`) pentru `link_only`, pentru `public` cu `hide_in_search=true` (implicit) și pentru varianta completă a proprietarului. `hreflang` pentru fiecare limbă activată + `x-default` (limba principală), `canonical`, Open Graph fără fotografie. `Cache-Control: private, no-store` (date personale).
- **„Contactează”**: apare când emailul e ascuns. Formular fără JS (nume, email, mesaj 10–3000 caractere, câmp capcană pentru roboți), limită 5 mesaje/oră pe CV și 20/zi pe IP (`CV_CONTACT_PER_HOUR`, `CV_CONTACT_PER_DAY`). Notificarea `ResumeContactMessage` pleacă la emailul contului, în limba persoanei, cu `Reply-To` = vizitatorul; textul e escapat, fără Markdown (nu se pot injecta linkuri). Vizitatorul nu vede nicio adresă a persoanei.
- **Setări** `/resumes/{id}/privacy` (`pages::resumes.privacy`): modul (3 opțiuni), comutatoare pentru email, telefon, adresă, data nașterii, fotografie, numele complet, „ascunde de motoarele de căutare”; previzualizare live „cum mă vede un vizitator” cu setările nesalvate, în orice limbă a CV-ului; linkurile publice per limbă (cu copiere). În editor: insigna modului, butoanele „Vezi ca vizitator” și „Confidențialitate”; în lista de CV-uri: insigna modului și linkurile.
- **Model**: `Resume::privacySettings()`, `mode()`, `shows()`, `isIndexable()`, `isVisibleToVisitors()`, `publicLocale()`; `is_published`/`published_at` se sincronizează automat cu modul (evenimentul `saving`). Un CV duplicat pornește privat (păstrează comutatoarele). Factory: `->published($mode, $privacy)`. CV-ul demo din seeder e public (contactele ascunse), ca pagina publică să poată fi văzută imediat: `/ro/cv/{slug}`.
- **Teste** (253 în total): `tests/Feature/Resumes/PublicResumeTest.php` (moduri, 404-uri, redirect limbă, email/telefon/adresă/data nașterii absente din HTML și din textul PDF, nume cu inițială, fotografie, hreflang, cache, contact: trimitere, escaping, validare, capcană, limită, limba emailului) și `ResumePrivacyTest.php` (setări, acces, previzualizare, linkuri, duplicare, insigne). E2E Playwright desktop + mobil: `qa/e2e-faza5.js` în fișierele proiectului (77 de pași: moduri, câmpuri absente din HTML, limbi, PDF, contact cu email verificat în log, variantă completă, 404 la privat).

**Decizii și abateri în Faza 5:**
- `hide_in_search` înseamnă deocamdată „fără indexare în motoarele de căutare” (noindex); când va exista căutarea internă de candidați, aceeași setare îi va exclude și de acolo.
- Contorizarea vizualizărilor (`resume_views`) rămâne în Faza 7, conform planului; `PublicResumeController::show()` este locul unde se înregistrează vizita.
- Butonul „Contactează” apare când emailul e ascuns (dacă emailul e vizibil, vizitatorul scrie direct).

**De știut pentru fazele următoare:**
- **Faza 6**: selectorul de limbă de pe pagina publică arată deja doar limbile activate, iar o limbă dezactivată face redirect la limba principală.
- **Faza 7**: înregistrează vizita în `show()` doar când `! $canManage` (excluderea proprietarului) și pe răspunsul 200; PDF-ul public poate număra separat.
- **Faza 8**: „include datele de contact” per trimitere = link semnat temporar către pagina publică; în controller se poate trata ca `$full` când semnătura e validă.

### Faza 6 – Traduceri CV ✅ (livrată 2026-12-14)
```
Construiește editorul de traduceri din docs/PLAN.md §7: setare enabled_locales și
default_locale per CV, vizualizare alăturată limbă sursă / limbă țintă pe fiecare câmp,
procent de completare per limbă, fallback configurabil (limba implicită sau ascundere).
Selectorul de limbă de pe pagina publică arată doar limbile activate. Teste pentru fallback
și pentru limbile dezactivate (404 sau redirect la limba implicită).
```

**Livrat în Faza 6 (2026-12-14):**
- **Editorul de traduceri** `/resumes/{id}/translate` (`pages::resumes.translate`, doar proprietarul): toate câmpurile traductibile ale CV-ului (titlul profesional, titlurile secțiunilor, titlu/subtitlu/localitate/descriere ale elementelor), grupate pe secțiuni, cu textul din limba sursă în stânga și câmpul din limba țintă în dreapta (stivuite pe mobil). Fiecare câmp se salvează la ieșirea din el (`wire:model.live.blur`), fără HTML, cu aceleași lungimi maxime ca editorul; câmpurile obligatorii nu se pot goli în limba principală. Butoane: „Copiază originalul”, inversarea limbilor, filtrul „Doar netraduse”. `?lang=en` deschide direct limba țintă.
- **Procent de completare** (`App\Resumes\ResumeTranslations::completion()`): câmpurile cu text în limba principală care au text și în limba țintă; limba principală e mereu 100%, rotunjire în jos (100% doar când chiar totul e tradus). Apare pe pagina de traduceri (bare de progres), în antetul editorului și pe cardurile din lista de CV-uri (componenta `<x-resume-completion>`, ex. „EN 80%”, cu link la traducere).
- **Fallback configurabil**: coloană nouă `resumes.translation_fallback` (`default` | `hide`, migrarea `2026_12_14_300000`), setată din pagina de traduceri sau din „Setări”. `default` = câmpul netradus afișează textul din limba principală (ca până acum); `hide` = câmpul lipsește din varianta în altă limbă, iar elementele al căror câmp principal (titlul, sau textul la „Despre mine”) nu e tradus dispar cu totul. Se aplică în `ResumeViewModel`, deci în previzualizare, pagina publică și PDF.
- Limbile activate și limba principală se setează în continuare din „Setări” (editor); selectorul de pe pagina publică și `hreflang` arată doar limbile activate, iar o limbă dezactivată face redirect la limba principală (pagină și PDF).
- **Teste**: `tests/Feature/Resumes/ResumeTranslationsTest.php` (procente, salvare per limbă, golire, câmpuri obligatorii, lungimi, HTML, câmpuri străine, copiere, inversare, filtru, fallback implicit și „hide” în HTML/pagina publică/PDF, setarea din ambele locuri, limbi dezactivate, insigne în listă și editor, duplicare). E2E Playwright desktop + mobil: `qa/e2e-faza6.js` în fișierele proiectului.

**Decizii în Faza 6:**
- Titlurile secțiunilor standard sunt traduse automat (eticheta tipului); intră în procent doar dacă persoana le-a personalizat în limba principală. Titlul unei secțiuni personalizate netraduse cade mereu pe limba principală, și în modul `hide` (altfel secțiunea ar apărea cu eticheta generică).
- Butonul „sugerează traducere” (serviciu extern) rămâne opțional pentru o fază ulterioară, cum spune §7.

### Faza 7 – Tracking vizualizări + dashboard ✅ (livrată 2026-12-14)
```
Implementează resume_views și dashboard-ul din docs/PLAN.md §9: înregistrare view la fiecare
deschidere a CV-ului public (utm_source/medium/campaign/content, referrer host, locale,
visitor_hash zilnic cu salt, fără IP brut), excludere proprietar și boți, dedupe 30 minute.
Dashboard Livewire: carduri, grafic pe zile (7/30/90), top utm_source, referreri, filtru pe CV.
Job programat de agregare zilnică (resume_view_daily) și de ștergere a datelor brute vechi.
Teste pentru înregistrare, dedupe și excluderi.
```

**Livrat în Faza 7 (2026-12-14):**
- **Înregistrarea vizitelor** (`App\Stats\ViewRecorder`, apelat din `PublicResumeController::show()` și `pdf()` doar când `! $canManage`): tabelul `resume_views` (migrarea `2026_12_14_400000`) cu `kind` (`page` | `pdf`), `viewed_at`/`viewed_on`, limba, `utm_source/medium/campaign/content` (curățate, max. 100 caractere; sursa și canalul în minuscule), `referrer_host` (doar domeniul, fără `www.`; navigarea internă nu se salvează), `visitor_hash`, `country` (opțional), `send_id` (nullable, cheia străină vine în Faza 8).
- **Fără IP brut și fără cookie-uri**: `visitor_hash` = sha256(ip | user-agent | zi | salt), cu salt aleator nou în fiecare zi ținut doar în cache (expiră după 2 zile). Vizitatorii unici se numără pe zi.
- **Excluderi**: proprietarul și adminul, boții/crawlerele/previzualizările de link/uneltele automate (după user-agent, inclusiv `HeadlessChrome`), cererile fără user-agent și prefetch/prerender. **Dedupe** 30 de minute pe (CV, tip, vizitator) — `CV_STATS_DEDUPE_MINUTES`. O eroare la înregistrare se raportează și nu strică pagina.
- Redirecturile `/cv/{slug}` și limba dezactivată păstrează parametrii `utm_*`.
- **Țara** doar dintr-un header pus de proxy/CDN (`CV_STATS_COUNTRY_HEADER`, ex. `CF-IPCountry`); fără bază GeoIP.
- **Agregare zilnică**: `resume_view_daily` (per CV, zi, limbă: vizualizări, PDF, vizitatori), jobul `AggregateResumeViews` programat zilnic la 00:20 (prin coadă) și comanda `php artisan resume-views:aggregate`. Agregarea e idempotentă (recalculează de la ultima zi agregată); apoi se șterg rândurile brute mai vechi de 13 luni (`CV_STATS_RAW_RETENTION_DAYS=395`), agregatul rămâne.
- **Pagina de statistici** `/stats` (`pages::stats.index`, doar persoane; link în meniul lateral, în lista de CV-uri pe fiecare CV și pe dashboard): filtre pe CV, limbă și perioadă (7/30/90 zile, în URL: `?cv=&lang=&range=`), carduri (vizualizări, vizitatori unici, descărcări PDF, total de la început + 7/30 zile), grafic pe zile (bare cu tooltip + tabel), surse utm (sursă, canal/campanie), referreri, limbi, vizualizări pe CV și țări (dacă există). Dashboard-ul persoanei arată totalul pe 30 de zile.
- **Teste**: `tests/Feature/Stats/ResumeViewTrackingTest.php` (înregistrare, utm, referrer, fără IP, dedupe, hash zilnic, excluderi proprietar/admin/boți/prefetch, PDF separat, țară, redirecturi, eroare la înregistrare) și `StatsDashboardTest.php` (agregare, idempotență, retenție, programare, combinarea agregat + brut, filtre, acces, stări goale). E2E Playwright desktop + mobil: `qa/e2e-faza7.js` în fișierele proiectului.

**Decizii în Faza 7:**
- Statisticile au pagina lor (`/stats`); `/dashboard` rămâne pagina de bun venit, cu un card de rezumat.
- Vizitele boților nu se salvează deloc (în loc de coloana `is_bot` din schița §3), ca tabelul să rămână mic.
- Trimiterile pe email și rata de deschidere (cardurile din §9) se adaugă în Faza 8, odată cu `resume_sends`; `send_id` există deja în `resume_views`.

**De știut pentru Faza 8:** `/t/{token}` redirecționează la `/{locale}/cv/{slug}?utm_...`; pentru a lega vizita de trimitere, dă `send_id` către `ViewRecorder::record()` (de ex. din sesiune sau din `utm_content`) și adaugă cheia străină pe `resume_views.send_id`.

### Faza 8 – Trimitere CV pe email ✅ (livrată 2026-12-14)
```
Implementează fluxul din docs/PLAN.md §8: formular (emailuri, subiect, mesaj, limbă, atașare PDF),
rând resume_sends per destinatar cu tracking_token, job în coadă care trimite un Mailable,
rută /t/{token} care redirecționează la CV cu utm-uri și leagă view-ul de trimitere.
Configurare CV_UTM_SOURCE_MODE=domain|token|email (implicit domain). Limite: verificare email
obligatorie, 20 trimiteri/zi, fără duplicat în 24h, listă de dezabonare pentru destinatari.
Istoric trimiteri în dashboard. Teste cu Mail::fake() și Queue::fake().
```

**Livrat în Faza 8 (2026-12-14):**
- **Formular** `/resumes/{id}/send` (`pages::resumes.send`, doar proprietarul; link „Trimite pe email” în lista de CV-uri): adrese separate prin virgulă, punct și virgulă sau rând nou (până la 10 deodată), subiect, mesaj opțional, limba CV-ului (dintre cele activate), „atașează PDF”. Istoricul trimiterilor acestui CV e pe aceeași pagină: destinatar, dată, status, prima deschidere, număr de deschideri.
- **Model**: `resume_sends` (un rând per destinatar, `tracking_token` de 64 de caractere, `status` queued|sent|failed|suppressed) și `email_suppressions`. `resume_views.send_id` are acum cheie străină (`nullOnDelete`).
- **Job** `SendResumeEmail` (coadă, 2 încercări): reverifică dezabonarea și vizibilitatea CV-ului înainte de trimitere. Mailable `ResumeSendMail`: `From` = adresa platformei, `Reply-To` = emailul persoanei, `List-Unsubscribe` semnat, PDF-ul doar cu datele vizibile vizitatorilor, textul în limba CV-ului.
- **Tracking** `GET /t/{token}`: redirect la `/{locale}/cv/{slug}` cu `utm_source` (după `CV_UTM_SOURCE_MODE`: `domain` implicit, `token` sau `email`), `utm_medium=email`, `utm_campaign=cv_send`, `utm_content=token`. `PublicResumeController` leagă vizita de trimitere prin `utm_content` (`ResumeSend::idForToken`), deci fără token vizita rămâne nelegată.
- **Limite**: verificarea emailului persoanei (middleware-ul `verified`), `CV_SEND_DAILY_LIMIT` (implicit 20 de adrese în 24 de ore), o adresă nu primește de la aceeași persoană un CV în 24 de ore (rând în coadă sau trimis), CV-urile private nu se trimit (linkul ar da 404).
- **Dezabonare**: `GET /unsubscribe/{token}` semnat, confirmare prin `POST` (scanerele de email nu dezabonează singure). Adresa intră în `email_suppressions` și nu mai primește CV-uri de la nimeni pe platformă; trimiterile încă în coadă către ea devin „suppressed”.
- **Teste**: `tests/Feature/Resumes/ResumeSendTest.php` (20 de teste: trimitere și joburi, email și PDF, validare, limite, duplicate, dezabonare, tracking și atribuirea vizitei). E2E Playwright desktop + mobil: `qa/e2e-faza8.js` (36 de pași, rulat local pe `php artisan serve` cu `MAIL_MAILER=log` și `QUEUE_CONNECTION=sync`).

**Decizii și abateri în Faza 8:**
- Istoricul trimiterilor e pe pagina CV-ului („Trimite pe email”), nu pe dashboard-ul de statistici; de acolo se ajunge la el din meniul CV-ului.
- Dedupe-ul de 24 de ore e pe persoană și adresă (indiferent de CV), ca o companie să nu primească două CV-uri în aceeași zi.
- Lotul e refuzat în întregime dacă o adresă e blocată, ca persoana să vadă exact ce a fost exclus.
- Nu există pixel de deschidere: „deschiderea” înseamnă vizita paginii CV-ului prin linkul din email.

### Faza 9 – Anunțuri companii (UI) ✅ (livrată 2026-12-14)
```
Implementează job_posts din docs/PLAN.md §3 și §10: CRUD în panoul companiei cu câmpuri
traductibile, statusuri draft/published/closed, expirare automată prin scheduler, listă
publică /{locale}/jobs cu filtre (locație, remote, tip). Moderare de către admin.
Teste pentru policies și pentru expirare.
```

**Livrat în Faza 9 (2026-12-14):**
- **Tabelul `job_posts`** (migrarea `2026_12_14_600000_create_job_posts_table.php`): `title` și `description` traductibile (`{ro, ru, en}`), `remote` (`onsite|hybrid|remote`), `employment_type`, salariu (min/max + monedă din `config/jobs.php`), `apply_url`/`apply_email`, `status` (`draft|published|closed|rejected`), `moderation_note`, `published_at`, `expires_at`, soft delete. `source` și `external_id` există deja (unic pe companie), pentru upsert-ul din Faza 10.
- **Panoul companiei** `/company/jobs`: listă cu filtru de status, creare/editare la `/company/jobs/create` și `/company/jobs/{id}/edit` (tab-uri RO/RU/EN; româna e obligatorie), acțiuni Publică/Prelungește, Închide, Șterge, link la pagina publică. Salvarea ciornei nu publică nimic.
- **Expirare**: publicarea setează `expires_at = acum + JOBS_EXPIRY_DAYS` (implicit 30). Comanda `jobs:expire` (programată orar în `routes/console.php`, prin cron pe shared hosting) trece anunțurile expirate în „închis”. Până atunci, listarea publică exclude deja anunțurile expirate.
- **Moderare** `/admin/jobs`: filtru pe status, respingere cu motiv obligatoriu (compania îl vede în panou), restabilire ca ciornă, închidere. Un anunț respins nu poate fi republicat de companie până nu îl restabilește moderatorul.
- **Pagini publice** `/{locale}/jobs` (filtre: locație, mod de lucru, tip de angajare, paginare) și `/{locale}/jobs/{id}` (descriere, cum candidezi, `hreflang`, JSON-LD `JobPosting`). Fără limba cerută, anunțul cade pe română, apoi pe orice traducere, cu o notă pe pagină.
- **Home**: secțiunea „Ultimele anunțuri de angajare” (ultimele 6 publicate) și link în meniu. Link-uri „Anunțuri” în bara laterală (pentru companii și admin, plus pentru toți utilizatorii).
- **Seeder demo**: două anunțuri publicate și o ciornă pentru „Demo Company” (`DemoJobPostSeeder`).
- **Teste Pest**: `tests/Unit/JobPostPolicyTest.php`, `tests/Feature/Jobs/*` (CRUD și publicare din panou, pagini publice și filtre, expirare și programare, moderare).

**Decizii și abateri în Faza 9:**
- **Statusuri**: `draft`, `published`, `closed`, `rejected`, ca în plan. Nu există stare „în așteptare moderare”: anunțul publicat apare imediat, iar moderatorul îl poate respinge. Motivul: fără coadă de aprobare, companiile nu așteaptă o zi până apare un anunț.
- **Cine gestionează anunțurile**: orice membru al companiei creează, editează, publică și închide. Ștergerea e doar pentru proprietari. Admin-ul moderează (respinge, restabilește, închide), dar nu editează anunțurile companiilor.
- **Verificarea companiei nu blochează publicarea**; doar afișează badge-ul „Verificată” pe anunț.
- **Ruta publică fără prefix** (`/jobs`, `/jobs/{id}`) redirecționează spre limba vizitatorului, ca la CV-uri.
- **Filtrul de locație** e o căutare „conține” (fără coordonate sau distanță), suficientă pentru faza UI.
- **Inputurile de salariu** cer moneda; intervalul trebuie să fie corect. Validarea e în `JobPostForm`, nu în `FormRequest`, pentru că formularul e Livewire.


### Faza 10 – API pentru companii + OpenAPI
```
Adaugă API v1 din docs/PLAN.md §4 cu Laravel Sanctum: pagină /company/api-tokens (creare cu
abilități jobs:read/jobs:write, token afișat o singură dată, revocare), endpoint-uri CRUD +
upsert după external_id, endpoint public fără token, API Resources, rate limit 60/min per
token, log de cereri. Documentație automată cu dedoc/scramble la /docs/api și export
public/openapi.json; în CI verifică că fișierul e la zi. Scrie docs/api.md cu exemple curl.
Teste Pest pentru autentificare, abilități, upsert idempotent și erori 401/403/422/429.
```

### Faza 11 – Deploy IIS și shared hosting
```
Adaugă suportul de deploy din docs/PLAN.md §11.2 și §11.3: public/web.config pentru IIS
(URL Rewrite + FastCGI), ghid docs/deploy/iis.md; pentru shared hosting: ghid
docs/deploy/shared-hosting.md (varianta public_html, cron unic, queue:work --stop-when-empty
din scheduler), suport APP_BASE_PATH în index.php, și un workflow GitHub Actions de release
care produce o arhivă zip cu vendor/ și public/build/ incluse. Verifică că aplicația rulează
cu SQLite fără Node instalat (într-un container php:8.6-apache simplu, ca simulare de hosting).
```

**Livrat în Faza 11 (2026-12-14):**
- **IIS**: `public/web.config` (URL Rewrite spre `index.php`, `Authorization` transmis mai departe, index.php ca document implicit). Ghid pas cu pas: `docs/deploy/iis.md` (FastCGI, permisiuni `icacls` pe `storage`, `bootstrap/cache`, `secrets`, `.env`, junction pentru `storage`, Task Scheduler).
- **Shared hosting**: ghid `docs/deploy/shared-hosting.md` cu două layout-uri. **A** (recomandat): aplicația în `~/resume`, `public/` în `public_html` cu `SetEnv APP_BASE_PATH` în `.htaccess`. **B**: totul în `public_html`, cu `deploy/shared-hosting/root.htaccess` (devine `.htaccess` în arhivă) care trimite cererile în `public/`.
- **`public/index.php`**: `APP_BASE_PATH` (env sau `SetEnv`) indică folderul aplicației; când e setat, `usePublicPath(__DIR__)` face ca `public/build` să se caute în `public_html`.
- **Coadă fără worker permanent**: `QUEUE_RUN_VIA_SCHEDULER=true` activează `queue:work --stop-when-empty --max-time=50` în fiecare minut din scheduler (`config/queue.php`, `routes/console.php`). În Docker rămâne `false`, worker-ul e serviciul `queue`.
- **Arhivă de release**: `.github/workflows/release.yml` construiește la tag `v*` (sau manual) `resume-shared-hosting-<versiune>.zip` cu `vendor/` de producție și `public/build/`, fără Node, teste, Docker sau `.env`. Verifică arhiva, pornește aplicația cu `php -S` pe SQLite și atașează arhiva și `SHA256SUMS` la GitHub Release.
- **Teste** (`tests/Feature/Deploy/DeployFilesTest.php`): web.config valid și cu regula front controller, root `.htaccess` servește doar `public/`, `index.php` cu `APP_BASE_PATH`, coada programată doar cu flag-ul. Pest 450/450, Pint, Larastan verzi; E2E UI (`qa/e2e-ui-all.js`) 64/64 pe local.

**Verificat în Faza 11 (fără Windows și fără hosting real):**
- Arhiva de release (stage construit ca în workflow) rulează fără Node în PATH: `/`, `/up`, `/login` dau pagina reală.
- Apache 2.4 (`php:8.3-apache`, fără apt): layout A cu `SetEnv APP_BASE_PATH` și layout B cu `.htaccess` din rădăcină; ambele randează login-ul și API-ul răspunde 401 JSON fără token valid.
- **Netestat**: IIS (nu avem Windows aici) și un hosting partajat real. `web.config` e validat structural și prin test, nu rulat în IIS.

**De știut pentru fazele următoare:**
- **Faza 12**: `docs/deploy/docker.md` (din planul §13) și `CONTRIBUTING.md` nu există încă; README-ul trimite la `docs/deploy/` pentru IIS și shared hosting.
- Arhiva are `vendor/` cu dependențele de producție (~750 MB decompresat). Dacă devine o problemă la upload, se poate reduce cu `composer install --classmap-authoritative` și curățarea pachetelor care nu sunt necesare la runtime.
- Capcană locală: fără `storage/` și `bootstrap/cache/` scriibile pentru utilizatorul web, Laravel dă 500 fără niciun mesaj în log, pentru că nu poate scrie logul. Verificarea de la pasul de instalare o acoperă.

**Adăugiri cerute în afara planului inițial (livrate cu administrarea):**
- `/admin/notification-job`: jurnalul tuturor notificărilor și emailurilor expediate, cu tot conținutul (HTML în iframe sandbox), conținut criptat în baza de date, retenție `NOTIFICATION_LOG_RETENTION_DAYS` (implicit 90 de zile).
- `/admin/settings`: variabilele platformei gestionate din UI. Fișierul este `./secrets/resume.env` (`SECRETS_ENV_FILE`). Valorile deja existente (mediu, `.env`, fișier) sunt blocate și mascate; din UI se completează doar cele lipsă sau goale, care apoi se scriu în fișier. Cheile de infrastructură (DB, APP_KEY, ADMIN_*) nu pot fi adăugate din UI.

### Faza 12 – GDPR, securitate, finisare open-source
```
Implementează din docs/PLAN.md §12: export date utilizator (JSON + PDF), ștergere cont cu
purge programat, retenție statistici, headere de securitate (CSP, HSTS), pagini politică
de confidențialitate și termeni (șabloane editabile), SECURITY.md, CONTRIBUTING.md (cu ghid
„cum adaugi un șablon CV”), CODE_OF_CONDUCT.md, seeder demo (un CV complet în 3 limbi,
o companie cu 3 anunțuri). Rulează un audit de securitate pe tot proiectul și corectează.
```

---

### Îmbunătățiri editor CV ✅ (livrate 2026-12-14, după Faza 12)
Cerute după livrarea fazelor: editor formatat pentru descrieri, poziții grupate pe angajator,
permis cu bife, competențe adăugate rapid, limbi ca în Europass, social media și „Despre mine”.

**Livrat:**
- **Editor WYSIWYG** (Trix 2, încărcat leneș doar pe paginile care îl folosesc; componenta `<x-rich-text wire:model=…>`): descrierile elementelor de CV, editorul de traduceri (ținta) și descrierile anunțurilor de job. Bara: bold, italic, tăiat, link, titlu, citat, cod, liste, indentare. Fișierele/imaginile sunt blocate.
- **HTML curățat pe server** cu `App\Support\RichText` (DOMDocument, listă albă `p div br strong b em i u s del ul ol li a blockquote h1-h3 pre`, fără atribute; linkuri doar `http(s)`/`mailto`, cu `rel="noopener nofollow"`). Textul simplu (vechi, din import, API) rămâne text și se afișează cu `nl2br`. Limita de 3000 de caractere se numără pe textul vizibil (`RichText::plain`).
- **Poziții grupate**: în Experiență, Educație și Voluntariat, elementele consecutive cu același angajator/instituție (fără diferență de majuscule) formează un grup (`App\Resumes\ItemGroups`). În editor: „Adaugă funcție / studii” la aceeași organizație (angajatorul, localitatea și traducerile lor se completează singure, poziția nouă intră prima în grup), redenumirea organizației pentru tot grupul, drag & drop pe grupuri și în interiorul grupului, listă de organizații existente la completare. În CV (toate cele 5 șabloane și PDF): un antet cu organizația și pozițiile dedesubt.
- **Permis de conducere** cu bife pe categoriile UE (`DrivingLicenceCategory`: AM, A1, A2, A, B1, B, BE, C1, C1E, C, CE, D1, D1E, D, DE, Tr), salvate în `meta.categories`; titlul elementului devine lista categoriilor în toate limbile. Importul parsează textul („B, C1”) în categorii.
- **Competențe adăugate rapid**: la Competențe și Competențe digitale, un câmp „PHP, Laravel, Docker” (separate prin virgulă, punct și virgulă sau rând nou) creează câte un element; dublurile (inclusiv cele deja existente) se ignoră.
- **Limbi în format Europass**: rândul „Limba maternă: …” separat, apoi „Alte limbi” într-un tabel cu antet pe două rânduri (Înțelegere: Ascultare, Citire; Vorbire: Discurs oral, Participare la conversație; Scriere) și nota cu scala CEFR. Ordinea competențelor din `LanguageLevel::skills()` s-a schimbat în ordinea Europass.
- **Date personale pe file**: Date de contact, Despre mine (mai multe naționalități, până la 4; regim de lucru: la birou / hibrid / remote; disponibilitate de relocare: nu / pe o perioadă / pe termen lung / deschis), Social media (rețea + adresă; pentru rețelele cunoscute ajunge numele de utilizator, ex. GitHub `vadikonline1` → `https://github.com/vadikonline1`; până la 10 linkuri). La o eroare de validare se deschide singură fila cu greșeala.
- **Migrare** `2026_12_15_100000_add_work_preferences_to_resume_personal_table.php`: `work_modes` (json), `relocation` (string), `nationality` lărgit la 255 (naționalitățile se țin separate prin virgulă).
- **Teste**: `tests/Feature/Resumes/ResumeEditorExtrasTest.php`, `tests/Unit/Support/RichTextTest.php`, plus anunțuri de job cu HTML curățat; 497 de teste. E2E: `qa/e2e-editor-extras.js` (32 de pași, desktop + mobil); `qa/e2e-faza3.js` și `qa/e2e-faza9.js` actualizate pentru editorul nou.

**De știut:**
- `resume_items.description`, `job_posts.description` pot conține HTML curățat. Afișare: `{!! RichText::toHtml($text) !!}`; text simplu (meta description, rezumate, căutare): `RichText::plain($text)`. API-ul întoarce valoarea așa cum e salvată (HTML curățat sau text simplu).
- Linkurile din `resume_personal.links` au acum cheia `network` (`SocialNetwork`); eticheta e goală pentru rețelele cunoscute și se afișează numele rețelei.
- Pentru permis, sursa de adevăr e `meta.categories`; elementele vechi fără ea sunt parsate din titlu.

## 15. Întrebări deschise (de decis la review)

1. ~~Un utilizator poate avea mai multe CV-uri?~~ Implementat în Faza 3: da, mai multe (implicit max 10, `CV_MAX_PER_USER`).
2. `utm_source` în link: **domeniul** companiei (recomandat), token, sau emailul complet?
3. ~~Candidații pot aplica direct cu CV-ul din platformă?~~ Da, implementat (candidaturi, §14A).
4. ~~Companiile pot căuta în CV-uri?~~ Da, doar companiile verificate și doar CV-urile cu acord explicit (`resumes.visible_to_companies`, §14A).
5. Licența: MIT sau AGPL-3.0 (obligă pe cei care o rulează ca serviciu să publice modificările)?
6. Numele proiectului și domeniul.
7. ~~Extractor AI la import?~~ Decis: da, cu fallback automat pe parserul PDF propriu. Rămâne de ales furnizorul implicit în exemplele din `.env` (Anthropic, OpenAI sau Ollama local).

---

## 16. Pluginuri Claude Code (în afara repo-ului)

Pluginurile de mai jos se instalează în **Claude Code-ul tău local**, nu fac parte din proiect și nu se adaugă în repo. Rulează comenzile direct în Claude Code:

```
/plugin marketplace add DietrichGebert/ponytail
/plugin install ponytail@ponytail
/plugin marketplace add heydamir/unslop
/plugin install unslop@heydamir
/plugin marketplace add google/elephant-goldfish-model
/plugin install egm@egm
/plugin marketplace add jarrodwatts/claude-hud
/plugin install claude-hud@claude-hud
```
Plus pluginul **openseo** din categoria open-source/community (din `/plugin` -> Discover).

Recomandat pentru acest proiect (dacă nu le ai deja): pluginul de bune practici Laravel și Laravel Boost (MCP), utile în fazele de implementare.

## Rol recrutor și insigne pe rol (2026-12-17)

- **Rolul `recruiter`** (`UserRole::Recruiter`): îl atribuie doar administratorul din „Utilizatori” (nu apare la înregistrare, ca insigna să nu poată fi revendicată).
- **Insigne pe rol** (`<x-role-badge>`, `UserRole::badgeLabel/badgeColor/badgeIcon`): Candidat (zinc), Companie (albastru), Recrutor (verde, ecuson), Administrator (roșu). Apar lângă nume pe CV-ul public (proprietarul), pe pagina recrutorului, pe anunțul companiei, în tabelul de utilizatori din admin și în dashboard.
- **Pagina publică a recrutorului** `/{locale}/recruiters/{slug}`: nume din cont, titlu, descriere, canale de contact (`RecruiterContactChannel`: email, Telegram, WhatsApp, LinkedIn, site, altă platformă). Linkurile se construiesc doar pentru formate sigure (`mailto:`, `https://t.me/`, `https://wa.me/`, `https://`); restul se afișează ca text.
- **Mesaj direct**: formular cu câmpul capcană `website`, captcha (`config/captcha.php`, grupul `recruiter-message`) și limită „resume-contact”. Mesajul se salvează în `recruiter_messages` și recrutorul primește email (Reply-To = expeditorul). Adresa expeditorului nu apare pe pagina publică.
- **Zona recrutorului** (`role:recruiter`): `/recruiter/profile` (slug, titlu, descriere, contacte, afișare on/off) și `/recruiter/messages` (inbox: citit, toate citite, ștergere). Meniu „Recruiter” în bara laterală, cu numărul de mesaje necitite.
- **Tabele**: `recruiter_profiles` (user_id unic, slug unic, contacts JSON, is_active) și `recruiter_messages` (recruiter_id, sender_name, sender_email, body, read_at).
- **Teste**: `tests/Feature/Recruiters/RecruiterTest.php` (17 teste: rol, admin, canale și validare, acces, editare, pagina publică, mesaje, honeypot, inbox izolat, badge pe CV).
- **Nu intră în această fază** (fire separate): cronologia aplicărilor (utm_company, accepta/refuza/în așteptare, expirare la 3 luni) și publicarea joburilor/CV-urilor în Telegram cu topicuri.

## Cronologia aplicărilor (după Faza 12)

- **Două tipuri de aplicare**: candidatura pe platformă (`job_applications`, status `pending | accepted | rejected`, schimbat de companie din `/company/jobs/{job}/applications`) și CV-ul trimis pe email (`resume_sends.response`: `null` până la răspuns, apoi `pending | accepted | rejected` din emailul companiei, sau `no_response`).
- **Jurnal** (`application_events`): `applied`, `sent`, `opened`, `response`, `no_response`, scris de `App\Applications\ApplicationTimeline` în momentul pasului. Cronologia apare pe dashboard („Anunțurile la care ai aplicat”) și în istoricul trimiterilor.
- **Deschideri atribuite**: linkul CV-ului dat companiei are `utm_company` (slug-ul firmei) și `utm_content` (token-ul candidaturii, `job_applications.tracking_token`). La email, `utm_content` rămâne token-ul trimiterii. Deschiderile numărate (fără boți, fără dublări de 30 de minute) se scriu în cronologie.
- **Emailul companiei** are trei butoane semnate: acceptă, lasă în așteptare, refuză. GET arată o pagină de confirmare; POST salvează răspunsul.
- **Fără răspuns**: `php artisan applications:expire-no-response` (zilnic, 03:30) trece pe „fără răspuns” trimiterile fără răspuns sau în așteptare după `CV_SEND_NO_RESPONSE_MONTHS` luni (implicit 3). Data din cronologie este ziua expirării. Candidaturile de pe platformă nu au expirare automată.
- **Teste**: `tests/Feature/Applications/ApplicationTimelineTest.php`.

## 13A. Agent AI per utilizator și evaluarea candidaturilor (2026-12-17)

**Interpretarea cererii** (cererea era ambiguă; s-a pornit pe această lectură): (1) fiecare utilizator își conectează propriul agent AI (Anthropic sau OpenAI, cu cheia lui) sau folosește agentul platformei, contra cost; (2) prima aplicare: AI-ul evaluează candidaturile la un anunț (verdict, motiv, criteriile companiei) în pagina de candidaturi.

**Livrat (Faza 13)**
- **Setări AI** (`/settings/ai`, meniul Setări → „Agent AI”): alegi agentul platformei (fără cheie, cu limită lunară) sau propria cheie (Anthropic sau OpenAI, model la alegere). Cheia e criptată (`ai_settings.api_key`, cast `encrypted`), nu se mai afișează, iar „Testează conexiunea” face un apel mic, contorizat ca test.
- **Consimțământ obligatoriu**: fără bifa de consimțământ nu pleacă nimic la furnizor. Se trimit descrierea anunțului, textul CV-ului și mesajul candidatului; datele de contact nu.
- **Plafon la agentul platformei**: `AI_PLATFORM_MONTHLY_LIMIT` (implicit 50) evaluări per utilizator și lună, numărate în `ai_usages`. Nu există procesator de plată: plafonul este singurul control de cost.
- **Evaluare candidaturi** (`/company/jobs/{job}/applications`): panou „Evaluare AI” cu criteriile anunțului (ani minimi de experiență, limbi, oraș, program, alte cerințe), butoanele „Evaluează candidații noi” și „Reevaluează tot”. Fiecare candidatură primește verdictul **Potrivit / De verificat / Nepotrivit**, scor 0–100, motiv scurt și verificarea pe criteriu (îndeplinit / neîndeplinit / necunoscut). Dacă criteriile s-au schimbat după evaluare, apare insigna „Criterii schimbate de atunci”.
- **Minimizarea datelor**: nu se trimit nume, email, telefon, adresă, data nașterii, naționalitate, linkuri sau fotografie. Se trimit titlul profesional, localitatea (oraș și țară), secțiunile CV-ului și mesajul candidatului. Textul CV-ului e tăiat la `AI_MAX_CV_CHARS`.
- **Recomandare, nu decizie**: AI-ul nu mută, nu respinge și nu angajează. Evaluarea rulează în coadă (`EvaluateJobApplication`), iar pagina se reîmprospătează câteva minute.
- **Refolosire**: convențiile de apel (Anthropic cu `anthropic-version` și `output_config`, OpenAI cu `response_format`) sunt cele din importul CV (Faza 3A), dar apelul e în `App\Ai\AiClient`. `AiExtractor` nu e mutat încă pe acest client (de făcut în pasul următor, ca să nu atingem importul în același PR).
- **Securitate**: adresele furnizorilor sunt fixe (`AiProvider::defaultBaseUrl`). Utilizatorul nu poate scrie un URL, ca serverul să nu trimită cheia altundeva (SSRF). Agentul platformei poate avea o adresă de bază doar din `.env` (`AI_PLATFORM_BASE_URL`).
- **Teste**: `tests/Feature/Ai/` (setări, cheie criptată, test de conexiune, consimțământ, plafon, OpenAI, răspuns invalid, eroare de furnizor, coadă, pagina de candidaturi, acces). Niciun apel real: `Http::preventStrayRequests()` + `Http::fake()`.

**Backlog (pași următori, nelivrați în această fază)**
- **Căutare AI în baza de CV-uri** („vânzător cu experiență, vorbește rusa”): doar pentru CV-urile publice sau cu consimțământ explicit, cu indexare separată.
- **Pâlnia de selecție kanban** pe etape (Noi, Contactați, Interviu, Ofertă…), cu etape proprii ale companiei.
- **Cereri de personal** (managerul cere, HR aprobă, deschidere automată a anunțului).
- **Interviuri în calendar** (Google Calendar, Outlook) cu invitații automate.
- **Rapoarte de recrutare** (candidați, angajați, durata până la angajare, surse), cu export PDF.
- **Onboarding și perioada de probă** (plan de integrare, sarcini, alerte).
- **Extinderea agentului**: endpoint compatibil OpenAI propriu (cu protecție SSRF), facturare reală, mutarea `AiExtractor` pe `AiClient`.
- **GDPR**: candidatul să vadă și să șteargă evaluările AI despre el (export și ștergere), iar exportul de date să includă evaluările.

## 14A. Contact companie–candidat și urmărirea candidaturilor (2026-12-31)

- **CV-ul primit la candidatură** (`/company/applications/{id}/cv`, PDF și fotografie): compania îl deschide chiar dacă CV-ul e privat pe web, fiindcă persoana i l-a trimis. Se văd numele complet, emailul și telefonul (formularul de aplicare spune asta); adresa și data nașterii rămân după setările persoanei (`Resume::applicationPrivacy`). Accesul se închide la retragere, la ștergerea anunțului și la suspendarea contului. Deschiderea intră în cronologie, cu sursa pusă de server.
- **Etape**: `pending`, `interview`, `accepted`, `rejected` (alese de companie, `ApplicationStatus::platformStages`) și `withdrawn` (candidatul). Răspunsurile din emailul companiei rămân cele trei vechi. După retragere se poate aplica din nou, cu istoricul păstrat.
- **Candidaturile mele** (`/applications`): candidaturi și CV-uri trimise pe email, filtru pe status, cronologie, retragere. Anunțurile închise sau șterse rămân în istoric.
- **Conversații** (`conversations`, `conversation_messages`, `App\Messaging\Messenger`): una singură per companie și candidat, văzută de toți membrii companiei. Compania poate începe doar cu cine a candidat la ea sau, dacă e verificată, cu cine a acceptat să fie găsit. Candidatul răspunde și poate bloca. Emailurile nu apar în conversație.
- **Căutare de candidați** (`/company/candidates`): doar companii verificate; doar CV-uri publicate, cu `visible_to_companies` (implicit fals, pagina de confidențialitate) și cont activ. Cardul arată doar ce vede un vizitator.
- **Căutare text** (`App\Support\TextSearch`): la fel pe PostgreSQL, MySQL și SQLite, fără diferență de litere mari sau diacritice. Folosită la anunțuri (cuvinte cheie, locație) și la candidați.
- **Notificări pe email** (în coadă): candidatură nouă (proprietarii și autorul anunțului), status schimbat, mesaj nou.
- **Export GDPR**: include candidaturile, cronologia, evaluarea AI și conversațiile.
- **Teste**: `tests/Feature/Applications/ApplicationResumeTest.php`, `tests/Feature/Messaging/MessagingTest.php`, `tests/Feature/Company/CandidateSearchTest.php`.
