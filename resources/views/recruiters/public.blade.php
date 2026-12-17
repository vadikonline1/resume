{{--
    Pagina publică a recrutorului. Insigna „Recrutor” stă lângă nume; contactele sunt cele alese de recrutor.
    Formularul trimite un mesaj direct în inbox-ul recrutorului (fără să-i arate adresa expeditorului).
--}}
@php
    $locale = app()->getLocale();
    $url = route('recruiters.public', ['locale' => $locale, 'slug' => $profile->slug]);
    $messageErrors = $errors->getBag('recruiter-message');
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}">
    <head>
        @include('partials.head', ['title' => $recruiter->name])
        <meta name="description" content="{{ \Illuminate\Support\Str::limit(trim($recruiter->name.' – '.__('Recruiter').' '.($profile->headline ?? '')), 160) }}" />
        <link rel="canonical" href="{{ $url }}" />
    </head>
    <body class="min-h-screen bg-zinc-100 text-zinc-800 antialiased dark:bg-zinc-900 dark:text-zinc-100">
        <header class="border-b border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
            <div class="mx-auto flex max-w-3xl items-center justify-between gap-3 px-4 py-3 sm:px-6">
                <x-app-logo href="{{ route('home') }}" />
            </div>
        </header>

        <main class="mx-auto max-w-3xl px-4 py-8 sm:px-6">
            <section class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-zinc-200 dark:bg-zinc-800 dark:ring-zinc-700" data-test="recruiter-page">
                <div class="flex items-center gap-4">
                    <div class="flex size-16 shrink-0 items-center justify-center rounded-full bg-emerald-100 text-xl font-semibold text-emerald-800 dark:bg-emerald-900 dark:text-emerald-100" aria-hidden="true">{{ $recruiter->initials() }}</div>
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <h1 class="text-xl font-semibold" data-test="recruiter-name">{{ $recruiter->name }}</h1>
                            <x-role-badge :role="$recruiter->role" />
                        </div>
                        @if ($profile->headline)
                            <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-300" data-test="recruiter-headline">{{ $profile->headline }}</p>
                        @endif
                    </div>
                </div>

                @if ($profile->bio)
                    <p class="mt-5 whitespace-pre-line text-sm leading-6" data-test="recruiter-bio">{{ $profile->bio }}</p>
                @endif

                @if ($links !== [])
                    <ul class="mt-5 flex flex-col gap-2" data-test="recruiter-contacts">
                        @foreach ($links as $link)
                            <li class="flex flex-wrap items-center gap-2 text-sm">
                                <span class="text-zinc-500 dark:text-zinc-400">{{ $link['channel']->label() }}:</span>
                                @if ($link['href'])
                                    <a href="{{ $link['href'] }}" rel="nofollow noopener" target="_blank" class="break-all font-medium text-emerald-700 underline dark:text-emerald-300">{{ $link['value'] }}</a>
                                @else
                                    <span class="break-all">{{ $link['value'] }}</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section id="message" class="mt-6 scroll-mt-6 rounded-xl bg-white p-6 shadow-sm ring-1 ring-zinc-200 dark:bg-zinc-800 dark:ring-zinc-700" aria-labelledby="message-heading" data-test="recruiter-message-section">
                <h2 id="message-heading" class="text-lg font-semibold">{{ __('Write to :name', ['name' => $recruiter->name]) }}</h2>
                <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-300">{{ __('Your message goes to this recruiter’s inbox. Your email address is shown only to them, so they can reply to you.') }}</p>

                @if (session('recruiter-message-sent'))
                    <div class="mt-4 rounded-lg bg-emerald-50 p-4 text-sm text-emerald-800 dark:bg-emerald-950 dark:text-emerald-100" data-test="recruiter-message-sent">
                        {{ __('Thank you! Your message was sent.') }}
                    </div>
                @else
                    <form method="POST" action="{{ route('recruiters.message', ['locale' => $locale, 'slug' => $profile->slug]) }}" class="mt-5 flex flex-col gap-4" data-test="recruiter-message-form">
                        @csrf
                        <div class="grid gap-4 sm:grid-cols-2">
                            <label class="flex flex-col gap-1 text-sm">
                                <span class="font-medium">{{ __('Your name') }}</span>
                                <input name="name" value="{{ old('name') }}" required maxlength="100" autocomplete="name" class="rounded-lg border border-zinc-300 bg-white px-3 py-2 dark:border-zinc-600 dark:bg-zinc-900" data-test="recruiter-name-input" />
                                @if ($messageErrors->has('name'))<span class="text-red-600">{{ $messageErrors->first('name') }}</span>@endif
                            </label>
                            <label class="flex flex-col gap-1 text-sm">
                                <span class="font-medium">{{ __('Your email') }}</span>
                                <input name="email" type="email" value="{{ old('email') }}" required maxlength="190" autocomplete="email" class="rounded-lg border border-zinc-300 bg-white px-3 py-2 dark:border-zinc-600 dark:bg-zinc-900" data-test="recruiter-email-input" />
                                @if ($messageErrors->has('email'))<span class="text-red-600">{{ $messageErrors->first('email') }}</span>@endif
                            </label>
                        </div>
                        <label class="flex flex-col gap-1 text-sm">
                            <span class="font-medium">{{ __('Message') }}</span>
                            <textarea name="body" rows="5" required minlength="10" maxlength="3000" class="rounded-lg border border-zinc-300 bg-white px-3 py-2 dark:border-zinc-600 dark:bg-zinc-900" data-test="recruiter-body-input">{{ old('body') }}</textarea>
                            @if ($messageErrors->has('body'))<span class="text-red-600">{{ $messageErrors->first('body') }}</span>@endif
                        </label>
                        {{-- Capcană pentru roboți: oamenii nu văd câmpul. --}}
                        <div class="absolute -left-[9999px] h-px w-px overflow-hidden" aria-hidden="true">
                            <label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
                        </div>
                        <x-captcha bag="recruiter-message" />
                        <div>
                            <flux:button type="submit" variant="primary" icon="paper-airplane" data-test="recruiter-message-submit">{{ __('Send message') }}</flux:button>
                        </div>
                    </form>
                @endif
            </section>
        </main>
    </body>
</html>
