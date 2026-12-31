# Politica de confidențialitate

Această politică explică ce date personale prelucrează {app}, de ce și ce drepturi ai. Este un șablon: operatorul acestei instalări ({operator}) trebuie să o verifice pentru situația sa înainte de utilizare.

**Operator:** {operator} · **Contact:** {contact}

## 1. Ce date prelucrăm

- **Cont:** nume, adresă de email, parola (stocată doar sub formă de hash), rol, limbă, date opționale pentru autentificarea în doi pași și chei de acces (passkeys).
- **Conținutul CV-ului introdus de tine:** date de identificare și de contact (adresă, data nașterii dacă o adaugi), titlu, secțiuni (experiență, educație, competențe, limbi și altele), traduceri și fotografia, dacă o încarci.
- **Date de companie:** profilul companiei, anunțurile de angajare, membrii contului de companie și tokenurile API create.
- **Statistici pentru CV-urile tale:** vizualizări ale paginii și ale PDF-ului pe zi, limba vizualizată, domeniul de proveniență, parametrii UTM și numărul zilnic de vizitatori. Vizitatorii sunt identificați doar printr-un hash cu sare, niciodată prin adresa IP sau nume.
- **Candidaturi:** anunțul, CV-ul ales, mesajul tău, statusul dat de companie și cronologia pașilor.
- **Mesaje:** conversațiile cu companiile de pe platformă și momentul citirii lor.
- **Emailuri trimise cu CV-ul:** adresa destinatarului, subiectul, starea trimiterii și linkul de urmărire.
- **Înregistrări tehnice:** încercările de autentificare (limitarea ratei), jurnalul cererilor API și notificările trimise ție (jurnalul notificărilor e vizibil doar administratorilor).

## 2. De ce și pe ce temei

- Furnizarea contului și a CV-urilor: Executarea unui contract (6 alin. 1 lit. b)
- Trimiterea CV-ului pe email, la cererea ta: Instrucțiunea ta (6 alin. 1 lit. b)
- Trimiterea candidaturii și mesajele cu companiile: Instrucțiunea ta (6 alin. 1 lit. b)
- Apariția în căutarea de candidați a companiilor: Consimțământul tău, dat din pagina de confidențialitate a CV-ului; îl poți retrage oricând (6 alin. 1 lit. a)
- Statistici pentru CV-urile tale: Interes legitim de a-ți arăta cum e folosit CV-ul (6 alin. 1 lit. f)
- Securitate, prevenirea abuzurilor, limitarea ratei: Interes legitim (6 alin. 1 lit. f)
- Import opțional al CV-ului cu AI: Consimțământul tău explicit, dat la fiecare import (6 alin. 1 lit. a)

## 3. Persoane împuternicite și terți

- **Companiile la care aplici** primesc CV-ul ales, cu numele complet, emailul și telefonul, chiar dacă CV-ul e privat pe web. Dacă retragi candidatura, nu îl mai pot deschide pe platformă, dar pot avea o copie PDF descărcată înainte.
- **Companiile verificate** îți pot găsi CV-ul doar dacă activezi „Companiile îmi pot găsi CV-ul”. Văd doar ce văd vizitatorii și îți pot scrie pe platformă, fără să-ți vadă emailul. Poți bloca orice companie.
- Nu folosim scripturi publicitare sau de analiză de la terți. Fonturile sunt servite de la această instalare.
- Emailurile sunt livrate prin furnizorul de email configurat de operator.
- Dacă operatorul activează un furnizor AI pentru importul CV-ului, textul pe care îl alegi să-l trimiți ajunge la acel furnizor. Formularul de import îți cere consimțământul de fiecare dată. Un model local (Ollama) păstrează totul pe serverul operatorului.

## 4. Cât timp păstrăm datele

- **Fișierele CV importate** se șterg imediat după procesare; ciornele de import expiră după 24 de ore.
- **Ștergerea contului:** CV-urile devin invizibile imediat. Toate datele se șterg definitiv după {days} de zile (vezi secțiunea 6).
- **Înregistrările brute ale vizualizărilor:** 13 luni, apoi se păstrează doar totalurile zilnice.
- **Jurnalul notificărilor:** 90 de zile implicit. **Jurnalul cererilor API:** 30 de zile implicit.

## 5. Cookie-uri

Aplicația folosește doar cookie-urile necesare: cookie-ul de sesiune, tokenul de securitate (CSRF) și alegerea limbii. Nu se setează nimic pentru publicitate sau urmărire.

## 6. Drepturile tale

Oricând poți:

- **Acces și portabilitate:** descarci toate datele din *Setări → Date personale și confidențialitate* (un ZIP cu date JSON și un PDF pentru fiecare CV).
- **Rectificare:** modifici datele în aplicație.
- **Ștergere:** îți ștergi contul din *Setări → Profil*. Datele se șterg definitiv după perioada de așteptare.
- **Opoziție și restricționare:** ne scrii la {contact}.
- **Plângere:** poți depune o plângere la autoritatea națională pentru protecția datelor.

## 7. Securitate

Parolele sunt stocate sub formă de hash, câmpurile personale precum telefonul și adresa sunt criptate în baza de date, fotografiile sunt recodate fără metadate (EXIF și GPS se elimină), iar site-ul trimite antete de securitate (Content-Security-Policy, HSTS pe HTTPS, protecție împotriva clickjacking-ului).

## 8. Modificări

Actualizăm politica atunci când se schimbă prelucrarea. Data din josul paginii arată ultima versiune.
