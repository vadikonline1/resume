# Politica de securitate

## Versiuni suportate

Securitatea se acoperă pentru ultima versiune publicată pe `main` și pentru ultimul tag `v*`.

## Cum raportezi o vulnerabilitate

**Nu deschide un issue public** pentru probleme de securitate. Folosește raportarea privată a GitHub:

<https://github.com/vadikonline1/resume/security/advisories/new>

Include:

- descrierea problemei și impactul ei (ce date sau ce acțiuni sunt expuse);
- pașii de reproducere, cu versiunea sau commit-ul testat;
- eventualul exploit sau dovada conceptului, dacă o ai (fără a accesa date reale ale altor persoane).

## Ce facem

- Confirmăm primirea raportului în cel mult 5 zile lucrătoare.
- Evaluăm severitatea, pregătim o corecție și te ținem la curent cu progresul.
- Publicăm un advisory după ce corecția e disponibilă, cu creditarea ta dacă dorești.

## Ce nu intră în raport

- Atacurile de tip denial of service sau spam care țin de volumul de trafic.
- Probleme în dependențe fără un impact demonstrat asupra aplicației (raportează-le upstream; Dependabot le urmărește).
- Configurările greșite ale unui server care nu urmează ghidurile din [docs/deploy](docs/deploy/docker.md).

## Repere de securitate în proiect

- Autorizare prin policies pentru fiecare resursă (CV, anunț, companie, import).
- Antete de securitate: CSP, HSTS pe HTTPS, `X-Frame-Options: DENY`, `nosniff`, politică de referrer și de permisiuni.
- Date sensibile criptate în baza de date (telefon, adresă, data nașterii, textul importului).
- Fotografiile se recodează fără metadate (EXIF, GPS) și se păstrează pe disc privat.
- Rate limiting la autentificare, la formularul de contact, la PDF-urile publice și la API.
