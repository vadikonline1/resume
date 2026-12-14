<?php

use App\Http\Middleware\SecurityHeaders;
use Illuminate\Support\Facades\Route;

test('web responses carry the security headers', function () {
    $response = $this->get('/');

    $response->assertOk();
    $response->assertHeader('X-Content-Type-Options', 'nosniff');
    $response->assertHeader('X-Frame-Options', 'DENY');
    $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    $response->assertHeader('Content-Security-Policy', SecurityHeaders::CONTENT_SECURITY_POLICY);
    $response->assertHeader('Cross-Origin-Opener-Policy', 'same-origin');
    expect($response->headers->get('Permissions-Policy'))->toContain('camera=()');
});

test('the content security policy forbids framing and foreign objects', function () {
    $csp = SecurityHeaders::CONTENT_SECURITY_POLICY;

    expect($csp)
        ->toContain("default-src 'self'")
        ->toContain("frame-ancestors 'none'")
        ->toContain("object-src 'none'")
        ->toContain("base-uri 'self'");
});

test('HSTS is sent only over HTTPS', function () {
    $this->get('/')->assertHeaderMissing('Strict-Transport-Security');

    $this->withServerVariables(['HTTPS' => 'on'])
        ->get('/')
        ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
});

test('headers can be switched off by configuration', function () {
    config(['security.csp' => false]);

    $this->get('/')->assertHeaderMissing('Content-Security-Policy');
});

test('a header already set by the controller is not overwritten', function () {
    Route::get('/test-antet-propriu', fn () => response('ok')->header('X-Frame-Options', 'SAMEORIGIN'));

    $this->get('/test-antet-propriu')->assertHeader('X-Frame-Options', 'SAMEORIGIN');
});
