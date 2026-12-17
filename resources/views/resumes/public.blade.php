{{--
    Pagina publică a CV-ului (docs/PLAN.md §6). $cv vine deja filtrat după confidențialitate:
    câmpurile ascunse nu sunt în obiect, deci nici aici. Interfața e în limba CV-ului (din URL).
--}}
@php
    $locales = array_values(array_filter(\App\Enums\Locale::values(), fn (string $code) => in_array($code, $resume->enabled_locales, true)));
    $description = $cv->headline !== '' ? $cv->name.' – '.$cv->headline : $cv->name;
    $mode = $resume->mode();
    $pdfParams = ['locale' => $cv->locale, 'slug' => $resume->slug] + ($full ? ['full' => 1] : []);
    $contactErrors = $errors->getBag('contact');
@endphp
<!DOCTYPE html>
<html lang="{{ $cv->locale }}">
    <head>
        @include('partials.head', ['title' => $cv->name !== '' ? $cv->name : __('CV')])
        <meta name="description" content="{{ \Illuminate\Support\Str::limit($description, 160) }}" />
        <meta name="robots" content="{{ $indexable ? 'index, follow' : 'noindex, nofollow' }}" />
        <meta name="referrer" content="strict-origin-when-cross-origin" />
        <link rel="canonical" href="{{ route('resumes.public', ['locale' => $cv->locale, 'slug' => $resume->slug]) }}" />
        @foreach ($locales as $code)
            <link rel="alternate" hreflang="{{ $code }}" href="{{ route('resumes.public', ['locale' => $code, 'slug' => $resume->slug]) }}" />
        @endforeach
        <link rel="alternate" hreflang="x-default" href="{{ route('resumes.public', ['locale' => $resume->default_locale, 'slug' => $resume->slug]) }}" />
        <meta property="og:type" content="profile" />
        <meta property="og:title" content="{{ $cv->name }}" />
        <meta property="og:description" content="{{ \Illuminate\Support\Str::limit($description, 200) }}" />
        <meta property="og:url" content="{{ route('resumes.public', ['locale' => $cv->locale, 'slug' => $resume->slug]) }}" />
    </head>
    <body class="min-h-screen bg-zinc-100 text-zinc-800 antialiased dark:bg-zinc-900 dark:text-zinc-100">
        <header class="border-b border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
            <div class="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-3 px-4 py-3 sm:px-6">
                <x-app-logo href="{{ route('home') }}" />

                <nav class="flex flex-wrap items-center gap-2" aria-label="{{ __('CV actions') }}">
                    @if (count($locales) > 1)
                        <div class="flex items-center rounded-lg border border-zinc-200 p-0.5 dark:border-zinc-700" role="group" aria-label="{{ __('CV language') }}" data-test="public-locales">
                            @foreach ($locales as $code)
                                <a href="{{ route('resumes.public', ['locale' => $code, 'slug' => $resume->slug] + ($full ? ['full' => 1] : [])) }}"
                                    hreflang="{{ $code }}" lang="{{ $code }}"
                                    title="{{ \App\Enums\Locale::from($code)->nativeName() }}"
                                    @if ($code === $cv->locale) aria-current="page" @endif
                                    @class(['rounded-md px-2.5 py-1 text-xs font-semibold uppercase', 'bg-zinc-900 text-white dark:bg-white dark:text-zinc-900' => $code === $cv->locale, 'text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-800' => $code !== $cv->locale])
                                    data-test="public-locale-{{ $code }}">{{ $code }}</a>
                            @endforeach
                        </div>
                    @endif
                    @if ($contactAvailable && $mode !== 'private')
                        <flux:button size="sm" icon="envelope" href="#contact" data-test="public-contact">{{ __('Contact') }}</flux:button>
                    @endif
                    <flux:button size="sm" variant="primary" icon="arrow-down-tray" :href="route('resumes.public.pdf', $pdfParams + ['download' => 1])" data-test="public-pdf">{{ __('Download PDF') }}</flux:button>
                </nav>
            </div>
        </header>

        @if ($canManage)
            <div class="border-b border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-100" data-test="owner-bar">
                <div class="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm sm:px-6">
                    <p class="min-w-0">
                        @if ($mode === 'private')
                            <strong>{{ __('Only you can see this page.') }}</strong>
                            {{ __('The CV is private: visitors get “page not found”.') }}
                        @elseif ($full)
                            <strong>{{ __('Full version.') }}</strong>
                            {{ __('Only you see all the data. Visitors see the version without hidden fields.') }}
                        @else
                            <strong>{{ __('This is how visitors see your CV.') }}</strong>
                            {{ $mode === 'public' ? __('Visible to anyone with the link.') : __('Visible only to people who have the link.') }}
                        @endif
                    </p>
                    <div class="flex flex-wrap gap-2">
                        @if ($full)
                            <flux:button size="sm" icon="eye" :href="route('resumes.public', ['locale' => $cv->locale, 'slug' => $resume->slug])" data-test="owner-visitor-view">{{ __('Visitor view') }}</flux:button>
                        @else
                            <flux:button size="sm" icon="document-text" :href="route('resumes.public', ['locale' => $cv->locale, 'slug' => $resume->slug, 'full' => 1])" data-test="owner-full-view">{{ __('Full version') }}</flux:button>
                        @endif
                        @if (auth()->user()?->can('update', $resume))
                            <flux:button size="sm" icon="shield-check" :href="route('resumes.privacy', $resume)" data-test="owner-privacy">{{ __('Privacy') }}</flux:button>
                            <flux:button size="sm" icon="pencil-square" :href="route('resumes.edit', $resume)">{{ __('Edit') }}</flux:button>
                        @endif
                    </div>
                </div>
            </div>
        @endif

        @if ($resume->user)
            <div class="mx-auto flex max-w-5xl flex-wrap items-center gap-2 px-4 pt-6 sm:px-6" data-test="public-owner">
                @if ($cv->name !== '')
                    <span class="text-sm font-semibold text-zinc-700 dark:text-zinc-200">{{ $cv->name }}</span>
                @endif
                <x-role-badge :role="$resume->user->role" />
            </div>
        @endif

        <main class="mx-auto max-w-5xl px-2 py-6 sm:px-6 sm:py-10">
            <article class="overflow-hidden rounded-xl bg-white text-zinc-900 shadow-sm ring-1 ring-zinc-200 dark:ring-zinc-700" data-test="public-resume">
                {!! $html !!}
            </article>

            @if ($contactAvailable && $mode !== 'private')
                <section id="contact" class="mx-auto mt-8 max-w-2xl scroll-mt-6 rounded-xl bg-white p-5 shadow-sm ring-1 ring-zinc-200 sm:p-6 dark:bg-zinc-800 dark:ring-zinc-700" aria-labelledby="contact-heading" data-test="contact-section">
                    <flux:heading size="lg" level="2" id="contact-heading">{{ __('Contact :name', ['name' => $cv->name]) }}</flux:heading>
                    <flux:text class="mt-1">{{ __('Your message goes straight to the author of this CV. Their email address is not shown; they will reply to the address you enter.') }}</flux:text>

                    @if (session('contact-sent'))
                        <flux:callout icon="check-circle" color="green" class="mt-4" data-test="contact-sent">
                            <flux:callout.text>{{ __('Thank you! Your message was sent.') }}</flux:callout.text>
                        </flux:callout>
                    @else
                        <form method="POST" action="{{ route('resumes.public.contact', ['locale' => $cv->locale, 'slug' => $resume->slug]) }}" class="mt-5 flex flex-col gap-4" data-test="contact-form">
                            @csrf
                            <div class="grid gap-4 sm:grid-cols-2">
                                <flux:field>
                                    <flux:label>{{ __('Your name') }}</flux:label>
                                    <flux:input name="name" :value="old('name')" required maxlength="100" autocomplete="name" data-test="contact-name" />
                                    @if ($contactErrors->has('name'))<flux:error :message="$contactErrors->first('name')" />@endif
                                </flux:field>
                                <flux:field>
                                    <flux:label>{{ __('Your email') }}</flux:label>
                                    <flux:input name="email" type="email" :value="old('email')" required maxlength="190" autocomplete="email" data-test="contact-email" />
                                    @if ($contactErrors->has('email'))<flux:error :message="$contactErrors->first('email')" />@endif
                                </flux:field>
                            </div>
                            <flux:field>
                                <flux:label>{{ __('Message') }}</flux:label>
                                <flux:textarea name="message" rows="5" required minlength="10" maxlength="3000" data-test="contact-message">{{ old('message') }}</flux:textarea>
                                @if ($contactErrors->has('message'))<flux:error :message="$contactErrors->first('message')" />@endif
                            </flux:field>
                            {{-- Capcană pentru roboți: oamenii nu văd câmpul. --}}
                            <div class="absolute -left-[9999px] h-px w-px overflow-hidden" aria-hidden="true">
                                <label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
                            </div>
                            <x-captcha bag="contact" />

                            <div>
                                <flux:button type="submit" variant="primary" icon="paper-airplane" data-test="contact-submit">{{ __('Send message') }}</flux:button>
                            </div>
                        </form>
                    @endif
                </section>
            @endif
        </main>

        <footer class="py-8 text-center text-xs text-zinc-500 dark:text-zinc-400">
            <a href="{{ route('home') }}" class="hover:text-zinc-900 dark:hover:text-white">{{ __('CV created with :app', ['app' => config('app.name', 'Laravel')]) }}</a>
        </footer>

        @fluxScripts
    </body>
</html>
