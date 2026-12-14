<?php

test('the privacy policy is shown in Romanian for the ro prefix', function () {
    $this->get('/ro/privacy')
        ->assertOk()
        ->assertSee('Politica de confidențialitate', false)
        ->assertSee('13 luni', false);
});

test('the terms are shown in Russian for the ru prefix', function () {
    $this->get('/ru/terms')
        ->assertOk()
        ->assertSee('Условия использования', false);
});

test('the English version is used when a translation is missing', function () {
    config(['legal.operator' => 'Test Operator']);

    $this->get('/en/privacy')
        ->assertOk()
        ->assertSee('Privacy policy', false)
        ->assertSee('Test Operator', false)
        ->assertSee('Notification log', false)
        ->assertDontSee('{operator}', false)
        ->assertDontSee('{days}', false);
});

test('the legal pages without a prefix redirect to the current locale', function () {
    $this->get('/privacy')->assertRedirect();
    $this->get('/terms')->assertRedirect();
});

test('an unknown locale is not served', function () {
    $this->get('/xx/privacy')->assertNotFound();
});

test('the legal page has no raw HTML from the template', function () {
    config(['legal.contact_email' => '<script>alert(1)</script>@example.com']);

    $response = $this->get('/en/privacy')->assertOk();

    expect($response->getContent())->not->toContain('<script>alert(1)</script>');
});
