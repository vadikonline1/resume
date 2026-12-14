# Cum contribui

Mulțumim că vrei să ajuți. Proiectul e scris în Laravel 13 cu Livewire 4 și Flux, iar interfața e în română, rusă și engleză.

## Pornire

Varianta cea mai rapidă este Docker (vezi [docs/deploy/docker.md](docs/deploy/docker.md)):

```bash
docker compose up -d --build
make test
```

Fără Docker: PHP 8.3+ (recomandat 8.6) cu `intl`, `gd`, `zip`, `bcmath` și una dintre bazele `pdo_pgsql`, `pdo_sqlite` sau `pdo_mysql`, plus Composer 2 și Node 22.

```bash
composer setup    # install, .env, cheie, migrări pe SQLite, npm install și build
composer dev      # server, Vite, coadă și loguri
composer test     # Pint, Larastan și Pest
```

## Fluxul de lucru

1. Deschide un issue sau comentează unul existent, ca să ne aliniem înainte de un change mare.
2. Fă schimbarea pe o ramură proprie, cu commit-uri clare (în română sau engleză).
3. Adaugă teste pentru comportamentul nou sau corectat. Pest este obligatoriu pentru funcționalitate.
4. Rulează `composer test` înainte de a deschide un pull request. CI rulează aceleași verificări pe PHP 8.3 și 8.6, cu SQLite, PostgreSQL și MySQL.
5. Dacă schimbi API-ul companiilor, regenerează specificația: `php artisan scramble:export` (fișierul `public/openapi.json` trebuie să fie la zi, CI îl verifică).

## Stil

- Pint pentru formatare (`vendor/bin/pint`), Larastan la nivelul din `phpstan.neon`.
- Textele vizibile utilizatorilor se scriu cu `__('…')` și apar în `lang/{ro,ru,en}.json`. Dacă adaugi un text nou, adaugă-l și în cele trei limbi.
- Nu pune date personale reale în fixtures, seeder-e sau screenshot-uri. Folosește datele demo.

## Cum adaugi un șablon de CV

Șabloanele sunt foldere independente în `resources/views/templates/{cheie}/`, iar configurarea lor e în `config/resume_templates.php` (comentariile de acolo descriu fiecare câmp). Pentru un șablon nou:

1. **Creează folderul** `resources/views/templates/{cheie}/` cu două fișiere:
   - `show.blade.php`: fragmentul HTML pentru editor și pagina publică. Primește `$cv` (un `App\Resumes\ResumeViewModel`).
   - `pdf.blade.php`: documentul complet pentru PDF (dompdf). De regulă include `templates._partials.pdf-document`, ca să moștenească paginarea, fonturile și fotografia. Fragmentele comune sunt în `templates/_partials/`.
2. **Adaugă miniatura** în `public/images/templates/{cheie}.svg`, folosită în selectorul de șabloane.
3. **Înregistrează șablonul** în `config/resume_templates.php`, în `templates`: `name`, `description`, `preview` (calea miniaturii), `colors` (culorile de accent permise, prima e implicită; listă goală = fără culoare) și, opțional, `page_band` pentru o bandă colorată pe fiecare pagină a PDF-ului.
4. **Verifică textele fixe** (titluri de secțiuni, „prezent”, „limba maternă” etc.). Ele se traduc din `lang/` în limba CV-ului, nu în limba interfeței.
5. **Respectă fonturile**: trebuie să afișeze diacriticele românești și chirilicele. În PDF se folosesc fonturile DejaVu incluse în dompdf.
6. **Adaugă teste** în `tests/Feature/Resumes`, pe modelul celor existente: randarea HTML și PDF-ul. Verifică și că datele ascunse prin confidențialitate nu apar în pagina publică.
7. **Previzualizează** în editor, pe desktop și pe mobil, și exportă un PDF cu chirilice (RU) și diacritice (RO) înainte de a deschide un pull request.

## Cum adaugi o limbă

Adaugă codul în `App\Enums\Locale`, traducerile în `lang/{cod}.json`, și textele legale în `resources/legal/{cod}/` (`privacy.md`, `terms.md`). Dacă lipsesc, se folosește engleza.

## Raportarea problemelor de securitate

Nu deschide un issue public. Vezi [SECURITY.md](SECURITY.md).

## Cod de conduită

Participarea la proiect înseamnă că respecți [Codul de conduită](CODE_OF_CONDUCT.md).
