# API pentru companii (v1)

API-ul permite companiei să publice și să actualizeze anunțuri de angajare direct din sistemul ei (ATS, site, script). Documentația interactivă se află la `/docs/api`, iar specificația OpenAPI la `/openapi.json` (versionată în `public/openapi.json`).

Bază: `https://<domeniu>/api/v1`. Toate răspunsurile sunt JSON.

## Autentificare

1. Proprietarul companiei creează un token la **API** din panou (`/company/api-tokens`). Alege abilitățile:
   - `jobs:read`: citire (listare, detalii);
   - `jobs:write`: creare, actualizare, închidere, ștergere.
2. Tokenul se afișează **o singură dată**. Dacă îl pierzi, revocă-l și creează altul.
3. Fiecare cerere trimite tokenul în antet:

```
Authorization: Bearer <token>
```

Tokenul funcționează doar pentru anunțurile companiei lui și doar cât timp utilizatorul care l-a creat rămâne membru al companiei. Scoaterea din companie oprește accesul imediat.

## Limite

- **60 de cereri pe minut per token** (`API_RATE_LIMIT_PER_MINUTE`). Peste limită primești `429`.
- **60 de cereri pe minut per IP** pentru endpoint-ul public (`API_PUBLIC_RATE_LIMIT_PER_MINUTE`).

## Coduri de răspuns

| Cod | Când |
|---|---|
| 200 / 201 / 204 | Reușită (201 la creare; 204 la ștergere) |
| 401 | Lipsește tokenul, e greșit sau a fost revocat |
| 403 | Tokenul nu are abilitatea cerută, nu ești membru al companiei, anunțul a fost respins de moderator sau ștergerea cere rol de proprietar |
| 404 | Anunțul nu există sau aparține altei companii |
| 422 | Date invalide; câmpurile greșite apar în `errors` |
| 429 | Ai depășit limita de cereri |

## Anunțul

| Câmp | Tip | Observații |
|---|---|---|
| `external_id` | string, max 100 | ID-ul din sistemul companiei; unic per companie |
| `status` | `draft` \| `published` \| `closed` | Implicit `draft`. `rejected` nu poate fi setat de companie |
| `title` | string sau `{ro, ru, en}` | Un șir e tratat ca română. **Româna e obligatorie** |
| `description` | string sau `{ro, ru, en}` | Ca titlul. **Româna e obligatorie** |
| `location` | string, max 150 | Căutare „conține” pe site |
| `remote` | `onsite` \| `hybrid` \| `remote` | Implicit `onsite` |
| `employment_type` | `full_time` \| `part_time` \| `contract` \| `internship` \| `temporary` | |
| `salary_min`, `salary_max` | întreg ≥ 0 | Cer `currency`; minimul nu poate depăși maximul |
| `currency` | `MDL` \| `RON` \| `EUR` \| `USD` \| `RUB` | |
| `apply_url` | URL http/https | |
| `apply_email` | email | |

Câmpurile de răspuns în plus: `id`, `moderation_note` (motivul moderării, dacă există), `published_at`, `expires_at`, `source` (`api`), `created_at`, `updated_at`.

Publicarea durează `JOBS_EXPIRY_DAYS` zile (implicit 30). După termen, anunțul se închide automat.

### Reguli pentru status

- Publicarea unui anunț deja publicat și activ **nu schimbă termenul**. Un anunț publicat, dar expirat, se republică și primește un termen nou.
- Un anunț respins de moderator nu poate fi publicat sau mutat în ciornă din API. Moderatorul trebuie să-l restabilească.
- Ștergerea (`DELETE`) e un soft delete și e permisă doar proprietarilor companiei.

## Endpoint-uri

| Metodă și cale | Abilitate | Descriere |
|---|---|---|
| `GET /api/v1/jobs` | `jobs:read` | Listă anunțuri ale companiei. Filtre: `status`, `remote`, `employment_type`, `location`, `per_page` (max 100) |
| `POST /api/v1/jobs` | `jobs:write` | Creează un anunț |
| `GET /api/v1/jobs/{id}` | `jobs:read` | Detalii |
| `PUT /api/v1/jobs/{id}` | `jobs:write` | Actualizare parțială: câmpurile lipsă rămân neschimbate |
| `DELETE /api/v1/jobs/{id}` | `jobs:write` (rol proprietar) | Șterge anunțul (soft delete) |
| `PUT /api/v1/jobs/by-external/{externalId}` | `jobs:write` | **Upsert idempotent** după ID-ul din sistemul companiei |
| `GET /api/v1/public/jobs` | fără token | Anunțurile publicate și active, cu filtre `location`, `remote`, `employment_type`, `per_page` |

### Upsert (recomandat pentru sincronizare)

`PUT /api/v1/jobs/by-external/{externalId}` creează anunțul dacă nu există și îl înlocuiește dacă există. Ideal pentru un ATS care trimite periodic toate anunțurile:

- prima cerere returnează `201`, următoarele `200`;
- repetarea cererii nu creează duplicate și nu prelungește termenul;
- aici, câmpurile absente devin goale (`PUT` înseamnă înlocuire completă). Trimite tot ce vrei să rămână;
- `external_id` din corp e ignorat; contează ID-ul din cale;
- dacă anunțul a fost șters din panou sau din API, upsert-ul îl restabilește.

## Exemple curl

Setează tokenul și domeniul:

```bash
export API=https://jobs.exemplu.md/api/v1
export TOKEN="tokenul-tău"
```

Creare (ciornă):

```bash
curl -sS -X POST "$API/jobs" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{
        "external_id": "ATS-1042",
        "title": {"ro": "Dezvoltator Laravel", "en": "Laravel developer"},
        "description": {"ro": "Căutăm un dezvoltator cu experiență în Laravel.", "en": "We are looking for a Laravel developer."},
        "location": "Chișinău",
        "remote": "hybrid",
        "employment_type": "full_time",
        "salary_min": 2000,
        "salary_max": 3000,
        "currency": "EUR",
        "apply_email": "jobs@exemplu.md"
      }'
```

Publicare sincronizată (upsert, idempotent):

```bash
curl -sS -X PUT "$API/jobs/by-external/ATS-1042" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{
        "title": "Dezvoltator Laravel",
        "description": "Căutăm un dezvoltator cu experiență în Laravel.",
        "location": "Chișinău",
        "remote": "hybrid",
        "status": "published"
      }'
```

Listare cu filtru:

```bash
curl -sS "$API/jobs?status=published&per_page=50" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Accept: application/json"
```

Închidere:

```bash
curl -sS -X PUT "$API/jobs/1042" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"status": "closed"}'
```

Listă publică (fără token):

```bash
curl -sS "$API/public/jobs?remote=remote" -H "Accept: application/json"
```

Exemplu de eroare de validare (422):

```json
{
  "message": "The title.ro field is required.",
  "errors": {
    "title.ro": ["The title.ro field is required."]
  }
}
```

## Jurnalul cererilor

Companiei îi apar în panou ultimele 20 de cereri (metodă, cale, cod de răspuns). Jurnalul complet se păstrează `API_LOG_RETENTION_DAYS` zile (implicit 30) și se șterge zilnic prin `model:prune`.

## Documentație și OpenAPI

- `/docs/api`: documentația interactivă (generată cu Scramble), publică.
- `/openapi.json` sau `public/openapi.json` din repo: specificația OpenAPI. Se regenerează cu `php artisan scramble:export` și e verificată în CI.
