import './captcha.js';

// Validare live pentru formularele cu parolă nouă (înregistrare, resetare parolă):
// bifează cerințele parolei pe măsură ce scrii și ține butonul blocat până când
// formularul e valid. Serverul validează oricum la trimitere.
document.addEventListener('alpine:init', () => {
    window.Alpine.data('passwordForm', (rules = []) => ({
        rules,
        password: '',
        password_confirmation: '',
        formValid: false,

        passes(rule) {
            if (rule.min) {
                return [...this.password].length >= rule.min;
            }

            return new RegExp(rule.pattern, 'u').test(this.password);
        },

        get passwordValid() {
            return this.password !== '' && this.rules.every((rule) => this.passes(rule));
        },

        get confirmed() {
            return this.password_confirmation !== '' && this.password === this.password_confirmation;
        },

        get canSubmit() {
            return this.formValid && this.passwordValid && this.confirmed;
        },

        check() {
            this.$nextTick(() => {
                this.formValid = this.$root.checkValidity();
            });
        },

        init() {
            this.check();
        },
    }));
});

// Editorul WYSIWYG (Trix) pentru descrieri: biblioteca se încarcă doar pe paginile care îl folosesc.
// Valoarea ajunge în proprietatea Livewire; serverul păstrează doar HTML-ul permis.
const trixLabels = {
    ro: { bold: 'Îngroșat', italic: 'Cursiv', strike: 'Tăiat', link: 'Link', heading1: 'Titlu', quote: 'Citat', code: 'Cod', bullets: 'Listă cu puncte', numbers: 'Listă numerotată', outdent: 'Micșorează indentarea', indent: 'Mărește indentarea', undo: 'Anulează', redo: 'Refă', urlPlaceholder: 'Introdu adresa (https://...)', link_: 'Link', unlink: 'Elimină linkul' },
    ru: { bold: 'Жирный', italic: 'Курсив', strike: 'Зачёркнутый', link: 'Ссылка', heading1: 'Заголовок', quote: 'Цитата', code: 'Код', bullets: 'Маркированный список', numbers: 'Нумерованный список', outdent: 'Уменьшить отступ', indent: 'Увеличить отступ', undo: 'Отменить', redo: 'Повторить', urlPlaceholder: 'Введите адрес (https://...)', link_: 'Ссылка', unlink: 'Убрать ссылку' },
};

let trixLoading = null;
function loadTrix() {
    trixLoading ??= import('trix').then(({ default: Trix }) => {
        const labels = trixLabels[document.documentElement.lang];
        if (labels) {
            Object.assign(Trix.config.lang, labels, { link: labels.link_ });
        }
        Trix.config.attachments.preview.caption = { name: false, size: false };
        return Trix;
    });

    return trixLoading;
}

document.addEventListener('trix-file-accept', (event) => event.preventDefault());

document.addEventListener('alpine:init', () => {
    window.Alpine.data('richText', (model, live = false) => ({
        html: '',

        async init() {
            await loadTrix();
            const editor = this.$refs.editor;
            await customElements.whenDefined('trix-editor');
            if (!editor.editor) {
                await new Promise((resolve) => editor.addEventListener('trix-initialize', resolve, { once: true }));
            }

            this.load(this.$wire.get(model));

            editor.addEventListener('trix-change', () => {
                this.html = editor.value;
                this.$wire.set(model, this.html, false);
            });

            if (live) {
                editor.addEventListener('trix-blur', () => this.$wire.set(model, editor.value));
            }

            // Când serverul schimbă valoarea (alt element deschis în același formular), editorul o preia.
            this.$wire.$watch(model, (value) => {
                if ((value ?? '') !== this.html) {
                    this.load(value);
                }
            });
        },

        load(value) {
            this.html = value ?? '';
            this.$refs.editor.editor.loadHTML(this.html);
        },
    }));
});
