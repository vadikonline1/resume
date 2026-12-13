<?php

use App\Enums\Locale;
use App\Models\User;

test('the default interface language is Romanian', function () {
    // Cererile de test trimit implicit „Accept-Language: en-us”; simulăm un browser fără preferință.
    $this->withHeader('Accept-Language', '')
        ->get(route('home'))
        ->assertOk()
        ->assertSee('<html lang="ro"', false);
});

test('the locale prefix sets the language of public pages', function (string $locale) {
    $this->get(route('home.localized', $locale))
        ->assertOk()
        ->assertSee('<html lang="'.$locale.'"', false)
        ->assertSee('hreflang="ru"', false)
        ->assertSee('hreflang="x-default"', false);
})->with(Locale::values());

test('unsupported locale prefixes are not found', function () {
    $this->get('/de')->assertNotFound();
});

test('the browser language is used when nothing else is set', function () {
    $this->withHeader('Accept-Language', 'ru-RU,ru;q=0.9,en;q=0.8')
        ->get(route('home'))
        ->assertSee('<html lang="ru"', false);

    $this->withHeader('Accept-Language', 'de-DE')
        ->get(route('home'))
        ->assertSee('<html lang="ro"', false);
});

test('guests can switch the language and it is remembered', function () {
    $this->from(route('home'))
        ->get(route('locale.switch', 'en'))
        ->assertRedirect('/');

    $this->get(route('home'))->assertSee('<html lang="en"', false);
});

test('switching on a prefixed page goes to the same page in the new language', function () {
    $this->from('/ro')
        ->get(route('locale.switch', 'ru'))
        ->assertRedirect('/ru');
});

test('the switch stores the preference on the account', function () {
    $user = User::factory()->create(['locale' => 'ro']);

    $this->actingAs($user)
        ->from(route('dashboard'))
        ->get(route('locale.switch', 'en'))
        ->assertRedirect(route('dashboard'));

    expect($user->fresh()->locale)->toBe('en');

    $this->actingAs($user->fresh())
        ->get(route('dashboard'))
        ->assertSee('<html lang="en"', false)
        ->assertSee('Dashboard');
});

test('the account language wins over the browser language', function () {
    $user = User::factory()->create(['locale' => 'ru']);

    $this->actingAs($user)
        ->withHeader('Accept-Language', 'en')
        ->get(route('dashboard'))
        ->assertSee('<html lang="ru"', false)
        ->assertSee('Панель управления');
});

test('unknown languages cannot be chosen', function () {
    $this->get('/locale/de')->assertNotFound();
});

test('translation files have the same keys in every language', function () {
    $keys = collect(Locale::values())->mapWithKeys(function (string $locale) {
        $data = json_decode((string) file_get_contents(lang_path("{$locale}.json")), true, flags: JSON_THROW_ON_ERROR);

        return [$locale => array_keys($data)];
    });

    foreach (Locale::values() as $locale) {
        expect(array_diff($keys['ro'], $keys[$locale]))->toBe([], "Chei lipsă în {$locale}.json")
            ->and(array_diff($keys[$locale], $keys['ro']))->toBe([], "Chei în plus în {$locale}.json");
    }
});

test('every UI string used in the views is translated', function () {
    $ro = json_decode((string) file_get_contents(lang_path('ro.json')), true, flags: JSON_THROW_ON_ERROR);
    $files = collect([
        ...File::allFiles(resource_path('views')),
        ...File::allFiles(app_path()),
    ])->filter(fn (SplFileInfo $file) => str_ends_with($file->getFilename(), '.php'));

    $missing = [];

    foreach ($files as $file) {
        preg_match_all("/(?:__|trans_choice)\\(\\s*'((?:[^'\\\\]|\\\\.)+)'/", (string) file_get_contents($file->getPathname()), $matches);

        foreach ($matches[1] as $key) {
            $key = stripslashes($key);

            if (! str_contains($key, '::') && ! preg_match('/^[a-z_]+\.[a-z_.]+$/', $key) && ! array_key_exists($key, $ro)) {
                $missing[] = $key;
            }
        }
    }

    expect(array_values(array_unique($missing)))->toBe([]);
});

test('validation messages are translated', function () {
    app()->setLocale('ro');
    expect(__('validation.required', ['attribute' => 'nume']))->not->toBe('validation.required');

    app()->setLocale('ru');
    expect(__('validation.required', ['attribute' => 'имя']))->not->toBe('validation.required');
});
