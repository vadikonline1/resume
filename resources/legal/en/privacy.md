# Privacy policy

This policy explains which personal data {app} processes, why, and what rights you have. It is a template: the operator of this installation ({operator}) must check it against their own situation before use.

**Controller:** {operator} · **Contact:** {contact}

## 1. What data we process

- **Account:** name, email address, password (stored as a hash only), role, language, optional two-factor and passkey data.
- **CV content you enter:** personal details (name, contact details, address, date of birth if you add them), headline, sections (experience, education, skills, languages and similar), translations and the photo if you upload one.
- **Company data:** company profile, job postings and members of a company account, and the API tokens you create.
- **Statistics for your CVs:** page and PDF views per day, the language viewed, referrer domain, UTM parameters and a daily visitor count. Visitors are identified only by a salted hash, never by their IP address or name.
- **Applications:** the posting, the CV you chose, your message, the status set by the company and the timeline of steps.
- **Messages:** your conversations with companies on the platform and when they were read.
- **Emails you send with your CV:** recipient address, subject, sending status and the tracking link.
- **Technical records:** login attempts (rate limiting), API request logs and notifications sent to you (the notification log is visible to administrators only).

## 2. Why we process it and on what basis

- Providing your account and CVs: Performance of a contract (6(1)(b))
- Sending CVs by email, at your request: Your instruction (6(1)(b))
- Sending an application and messages with companies: Your instruction (6(1)(b))
- Appearing in the candidate search of companies: Your consent, given on the privacy page of the CV; you can withdraw it at any time (6(1)(a))
- Statistics for your own CVs: Legitimate interest in showing you how your CV is used (6(1)(f))
- Security, abuse prevention, rate limiting: Legitimate interest (6(1)(f))
- Optional AI import of a CV: Your explicit consent, given per import (6(1)(a))

## 3. Processors and third parties

- **Companies you apply to** receive the CV you chose, with your full name, email and phone, even if the CV is private on the web. If you withdraw the application they can no longer open it on the platform, but they may have a PDF copy downloaded earlier.
- **Verified companies** can find your CV only if you turn on “Companies can find my CV”. They see only what visitors see and can write to you on the platform without seeing your email. You can block any company.
- We do not use third-party advertising or analytics scripts. Fonts are served from this installation.
- Email is delivered through the mail provider configured by the operator.
- If the operator enables an AI provider for CV import, the text you choose to send is passed to that provider. The import form asks for your consent each time. A local model (Ollama) keeps everything on the operator's server.

## 4. How long we keep data

- **Imported CV files** are deleted right after processing; import drafts expire after 24 hours.
- **Account deletion:** your CVs become invisible immediately. All data is permanently deleted after {days} days (see section 6).
- **Raw CV view records:** 13 months, then only daily totals are kept.
- **Notification log:** 90 days by default. **API request log:** 30 days by default.

## 5. Cookies

The application uses only the cookies it needs: a session cookie, a security (CSRF) token and the language choice. Nothing is set for advertising or tracking.

## 6. Your rights

You can, at any time:

- **Access and portability:** download all your data from *Settings → Privacy and data* (a ZIP with JSON data and a PDF of every CV).
- **Rectification:** edit your data in the application.
- **Erasure:** delete your account in *Settings → Profile*. The data is removed for good after the waiting period.
- **Objection and restriction:** contact us at {contact}.
- **Complaint:** you may lodge a complaint with your national data protection authority.

## 7. Security

Passwords are hashed, personal fields such as phone and address are encrypted in the database, photos are re-encoded without metadata (EXIF and GPS are removed), and the site sends security headers (Content-Security-Policy, HSTS over HTTPS, anti-clickjacking).

## 8. Changes

We update this policy when the processing changes. The date at the bottom of the page shows the latest version.
