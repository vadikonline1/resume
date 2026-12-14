<?php

use App\Models\User;
use App\Support\SecretsEnvironment;
use Livewire\Livewire;

$touched = ['SECRETS_ENV_FILE', 'RESEND_API_KEY', 'POSTMARK_API_KEY', 'MY_SERVICE_TOKEN', 'SETTINGS_TEST_FROM_FILE', 'MAIL_FROM_NAME', 'OLLAMA_URL'];

beforeEach(function () use ($touched) {
    $this->dir = sys_get_temp_dir().'/resume-secrets-'.bin2hex(random_bytes(4));
    $this->file = $this->dir.'/resume.env';

    foreach ($touched as $key) {
        unset($_ENV[$key], $_SERVER[$key]);
        putenv($key);
    }
    $_ENV['SECRETS_ENV_FILE'] = $_SERVER['SECRETS_ENV_FILE'] = $this->file;
    SecretsEnvironment::load();

    $this->admin = User::factory()->admin()->create();
});

afterEach(function () use ($touched) {
    foreach ($touched as $key) {
        unset($_ENV[$key], $_SERVER[$key]);
    }
    @unlink($this->file);
    @rmdir($this->dir);
});

test('admins see the settings page with the secrets file path', function () {
    $this->actingAs($this->admin)
        ->get('/admin/settings')
        ->assertOk()
        ->assertSee($this->file)
        ->assertSee('RESEND_API_KEY');
});

test('values that already exist are locked and masked', function () {
    config(['app.name' => 'Ignored']);
    $_ENV['MAIL_FROM_NAME'] = $_SERVER['MAIL_FROM_NAME'] = 'Valoare-Secreta-Din-Mediu';

    Livewire::actingAs($this->admin)
        ->test('pages::admin.settings')
        ->assertSeeHtml('data-test="setting-MAIL_FROM_NAME-locked"')
        ->assertDontSeeHtml('data-test="setting-MAIL_FROM_NAME-input"')
        ->assertDontSee('Valoare-Secreta-Din-Mediu')
        ->assertSee(SecretsEnvironment::mask());
});

test('empty values can be filled in and are written to the secrets file', function () {
    Livewire::actingAs($this->admin)
        ->test('pages::admin.settings')
        ->set('values.RESEND_API_KEY', 're_abc$123 "quoted" it\'s')
        ->set('values.OLLAMA_URL', 'http://ollama:11434')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSeeHtml('data-test="setting-RESEND_API_KEY-locked"')
        ->assertDontSee('re_abc$123');

    expect(file_exists($this->file))->toBeTrue()
        ->and(SecretsEnvironment::readFile())->toMatchArray([
            'RESEND_API_KEY' => 're_abc$123 "quoted" it\'s',
            'OLLAMA_URL' => 'http://ollama:11434',
        ])
        ->and(env('RESEND_API_KEY'))->toBe('re_abc$123 "quoted" it\'s')
        ->and(SecretsEnvironment::source('RESEND_API_KEY'))->toBe('file')
        ->and(substr(sprintf('%o', fileperms($this->file)), -3))->toBe('600');
});

test('a locked value cannot be overwritten from the interface', function () {
    $_ENV['MAIL_FROM_NAME'] = $_SERVER['MAIL_FROM_NAME'] = 'Din mediu';

    Livewire::actingAs($this->admin)
        ->test('pages::admin.settings')
        ->set('values.MAIL_FROM_NAME', 'Altceva')
        ->call('save')
        ->assertHasErrors('values.MAIL_FROM_NAME');

    expect(file_exists($this->file))->toBeFalse()
        ->and(env('MAIL_FROM_NAME'))->toBe('Din mediu');

    expect(fn () => SecretsEnvironment::write(['MAIL_FROM_NAME' => 'x']))->toThrow(RuntimeException::class);
});

test('values are validated by type', function () {
    Livewire::actingAs($this->admin)
        ->test('pages::admin.settings')
        ->set('values.OLLAMA_URL', 'not a url')
        ->call('save')
        ->assertHasErrors('values.OLLAMA_URL');

    expect(file_exists($this->file))->toBeFalse();
});

test('admins can add another variable that does not exist yet', function () {
    Livewire::actingAs($this->admin)
        ->test('pages::admin.settings')
        ->set('customKey', 'my_service_token')
        ->set('customValue', 'tok-123')
        ->call('addCustom')
        ->assertHasNoErrors()
        ->assertSeeHtml('data-test="setting-MY_SERVICE_TOKEN-locked"');

    expect(SecretsEnvironment::readFile())->toMatchArray(['MY_SERVICE_TOKEN' => 'tok-123']);
});

test('infrastructure variables cannot be added from the interface', function (string $key) {
    Livewire::actingAs($this->admin)
        ->test('pages::admin.settings')
        ->set('customKey', $key)
        ->set('customValue', 'x')
        ->call('addCustom')
        ->assertHasErrors('customKey');

    expect(file_exists($this->file))->toBeFalse();
})->with(['APP_KEY', 'DB_PASSWORD', 'ADMIN_PASSWORD', 'APP_DEBUG', 'bad key!', '1ABC']);

test('the secrets file fills only missing values and never overrides the environment', function () {
    $_ENV['MAIL_FROM_NAME'] = $_SERVER['MAIL_FROM_NAME'] = 'Din mediu';
    mkdir($this->dir, 0700, true);
    file_put_contents($this->file, "MAIL_FROM_NAME='Din fisier'\nSETTINGS_TEST_FROM_FILE=\"valoare din fisier\"\n");

    SecretsEnvironment::load();

    expect(env('MAIL_FROM_NAME'))->toBe('Din mediu')
        ->and(SecretsEnvironment::source('MAIL_FROM_NAME'))->toBe('environment')
        ->and(env('SETTINGS_TEST_FROM_FILE'))->toBe('valoare din fisier')
        ->and(SecretsEnvironment::source('SETTINGS_TEST_FROM_FILE'))->toBe('file');
});

test('manually added keys from the file are listed as locked', function () {
    mkdir($this->dir, 0700, true);
    file_put_contents($this->file, "SETTINGS_TEST_FROM_FILE=secret-value\n");
    SecretsEnvironment::load();

    Livewire::actingAs($this->admin)
        ->test('pages::admin.settings')
        ->assertSeeHtml('data-test="setting-SETTINGS_TEST_FROM_FILE-locked"')
        ->assertDontSee('secret-value');
});

test('only admins can open the settings', function () {
    $this->actingAs(User::factory()->create())->get('/admin/settings')->assertForbidden();
    $this->actingAs(User::factory()->company()->create())->get('/admin/settings')->assertForbidden();
});
