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
