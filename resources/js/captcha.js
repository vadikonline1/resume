// Widgetul anti-robot (Cloudflare Turnstile sau reCAPTCHA v2). Scriptul providerului se încarcă
// o singură dată, doar pe paginile care au un element [data-captcha] (vezi components/captcha.blade.php).
// Widgetul se randează și după navigarea Livewire (wire:navigate), când pagina e înlocuită fără reîncărcare.

const scripts = new Map();

function loadScript(src) {
    if (!scripts.has(src)) {
        scripts.set(src, new Promise((resolve, reject) => {
            const script = document.createElement('script');
            script.src = src;
            script.async = true;
            script.onload = resolve;
            script.onerror = () => {
                scripts.delete(src);
                reject(new Error(`Nu pot încărca ${src}`));
            };
            document.head.appendChild(script);
        }));
    }

    return scripts.get(src);
}

function renderWidget(el) {
    if (el.dataset.captchaRendered === '1') {
        return;
    }

    el.dataset.captchaRendered = '1';

    const { captchaProvider: provider, captchaSitekey: sitekey, captchaScript: src } = el.dataset;

    loadScript(src)
        .then(() => {
            if (provider === 'turnstile' && window.turnstile) {
                window.turnstile.render(el, { sitekey });
            } else if (provider === 'recaptcha' && window.grecaptcha) {
                window.grecaptcha.ready(() => window.grecaptcha.render(el, { sitekey }));
            }
        })
        .catch(() => {
            // Fără script, widgetul nu apare și serverul refuză trimiterea; reîncercăm la următoarea randare.
            delete el.dataset.captchaRendered;
        });
}

function renderAll() {
    document.querySelectorAll('[data-captcha]').forEach(renderWidget);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', renderAll);
} else {
    renderAll();
}

window.addEventListener('livewire:navigated', renderAll);
