{{-- Widgetul anti-robot (Turnstile sau reCAPTCHA). Nu apare dacă protecția nu e configurată.
     bag: grupul de erori al formularului („default” sau „contact”). Randarea o face resources/js/captcha.js. --}}
@props(['bag' => 'default'])

@php
    $widget = \App\Support\Captcha::widget();
    $captchaErrors = $errors->getBag($bag);
@endphp

@if ($widget)
    <div class="flex flex-col gap-2" data-test="captcha">
        <div
            data-captcha
            data-captcha-provider="{{ $widget['provider'] }}"
            data-captcha-sitekey="{{ $widget['sitekey'] }}"
            data-captcha-script="{{ $widget['script'] }}"
            class="min-h-[65px]"
        ></div>
        @if ($captchaErrors->has('captcha'))
            <flux:error :message="$captchaErrors->first('captcha')" data-test="captcha-error" />
        @endif
    </div>
@endif
