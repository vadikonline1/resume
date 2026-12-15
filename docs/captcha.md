# Protecție anti-robot (reCAPTCHA sau Cloudflare Turnstile)

Opțională. Fără chei, protecția e dezactivată și toate formularele funcționează ca până acum
(testele și CI-ul rulează așa).

## Variabile

| Variabilă | Rol |
|---|---|
| `TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET` | Cloudflare Turnstile (cheia de site și secretul) |
| `RECAPTCHA_SITE_KEY`, `RECAPTCHA_SECRET` | Google reCAPTCHA v2, tipul „I'm not a robot” |
| `CAPTCHA_PROVIDER` | `turnstile` sau `recaptcha`; contează doar dacă ambii provideri au ambele chei |
| `CAPTCHA_TIMEOUT` | Secunde până la răspunsul serviciului de verificare (implicit 5) |

- Un provider e activ doar dacă are **ambele** chei. Cu o singură cheie, protecția rămâne dezactivată.
- Dacă ambii provideri sunt completi și `CAPTCHA_PROVIDER` e gol, se folosește Turnstile.
- Valorile se pot pune în `.env`, în `docker-compose`, sau din **/admin/settings** (secțiunea „Anti-bot protection”, scrise în `secrets/resume.env`).

## Unde se aplică

- autentificare (`login.store`), înregistrare (`register.store`), cerere de resetare a parolei (`password.email`)
- formularul „Contactează” de pe CV-ul public (`resumes.public.contact`)

Lista e în `config/captcha.php` (`routes`). Pentru o rută nouă, adaugă-i numele acolo.

## Cum funcționează

1. Pagina afișează widgetul providerului activ. Scriptul se încarcă doar pe paginile cu formular protejat.
2. La trimitere, tokenul din formular (`cf-turnstile-response` sau `g-recaptcha-response`) ajunge la server.
3. Serverul îl verifică la Cloudflare sau Google, cu un timeout scurt.
4. Dacă tokenul lipsește, e respins sau serviciul nu răspunde, cererea e refuzată (fail-closed) cu mesajul „Verificarea anti-robot nu a trecut”.

Antetul CSP se adaptează: adaugă doar originile providerului activ (script, cadre, conexiuni).

## Chei de test

Pentru testare locală sau pe mediul de test, providerii oferă chei care trec mereu sau nu trec niciodată:

- Turnstile: documentația Cloudflare are chei de test (site `1x00000000000000000000AA`, secret `1x0000000000000000000000000000000AA`).
- reCAPTCHA: documentația Google are chei de test pentru localhost.

Nu le pune în producție.

## Limitări

- reCAPTCHA v3 (fără widget, cu scor) nu e suportat; doar v2 „I'm not a robot”.
- Testele automate folosesc `Http::fake`, deci nu contactează Cloudflare sau Google.
