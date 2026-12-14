<?php

use Illuminate\Console\Scheduling\Schedule;

// Fișierele de deploy pentru IIS și shared hosting (docs/deploy/, docs/PLAN.md §11.2–11.3).

test('web.config for IIS is valid XML and sends requests to the front controller', function () {
    $path = public_path('web.config');
    expect(file_exists($path))->toBeTrue();

    $xml = simplexml_load_file($path);
    expect($xml)->not->toBeFalse();

    $rule = $xml->xpath('//rule[@name="Front controller Laravel"]');
    expect($rule)->toHaveCount(1);

    $action = $rule[0]->xpath('action');
    expect((string) $action[0]['type'])->toBe('Rewrite')
        ->and((string) $action[0]['url'])->toBe('index.php');

    // Tokenurile API (Sanctum) trimit Authorization; IIS trebuie să-l transmită mai departe.
    expect($rule[0]->xpath('serverVariables/set[@name="HTTP_AUTHORIZATION"]'))->not->toBeEmpty();
});

test('web.config makes index.php the default document', function () {
    $xml = simplexml_load_file(public_path('web.config'));

    $defaults = $xml->xpath('//defaultDocument/files/add/@value');
    expect(array_map('strval', $defaults))->toContain('index.php');
});

test('the shared hosting root .htaccess serves only the public folder', function () {
    $contents = file_get_contents(base_path('deploy/shared-hosting/root.htaccess'));

    expect($contents)
        ->toContain('RewriteRule ^(.*)$ public/$1 [L]')
        ->toContain('Options -Indexes')
        ->toContain('DirectoryIndex index.php');
});

test('public index.php supports APP_BASE_PATH for shared hosting layouts', function () {
    $contents = file_get_contents(public_path('index.php'));

    expect($contents)
        ->toContain("getenv('APP_BASE_PATH')")
        ->toContain('usePublicPath(__DIR__)')
        ->toContain("'/vendor/autoload.php'");
});

test('the queue worker is not scheduled unless QUEUE_RUN_VIA_SCHEDULER is enabled', function () {
    expect(config('queue.run_via_scheduler'))->toBeFalse();

    $names = collect(app(Schedule::class)->events())->map(fn ($event) => $event->description);

    expect($names)->not->toContain('queue-worker-via-scheduler');
});
