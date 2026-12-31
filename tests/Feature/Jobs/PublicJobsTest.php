<?php

use App\Models\Company;
use App\Models\JobPost;

beforeEach(function () {
    $this->company = Company::factory()->verified()->create(['name' => 'Acme Labs']);
});

test('the public list shows only published postings that have not expired', function () {
    JobPost::factory()->for($this->company)->create(['title' => ['ro' => 'Publicat Vizibil']]);
    JobPost::factory()->for($this->company)->draft()->create(['title' => ['ro' => 'Ciorna Ascunsa']]);
    JobPost::factory()->for($this->company)->closed()->create(['title' => ['ro' => 'Inchis Ascuns']]);
    JobPost::factory()->for($this->company)->rejected()->create(['title' => ['ro' => 'Respins Ascuns']]);
    JobPost::factory()->for($this->company)->expired()->create(['title' => ['ro' => 'Expirat Ascuns']]);

    $this->withHeader('Accept-Language', '')
        ->get(route('jobs.index', 'ro'))
        ->assertOk()
        ->assertSee('Publicat Vizibil')
        ->assertDontSee('Ciorna Ascunsa')
        ->assertDontSee('Inchis Ascuns')
        ->assertDontSee('Respins Ascuns')
        ->assertDontSee('Expirat Ascuns');
});

test('a draft, closed or rejected posting has no public page', function (string $state) {
    $job = JobPost::factory()->for($this->company)->{$state}()->create();

    $this->get(route('jobs.show', ['locale' => 'ro', 'job' => $job->id]))->assertNotFound();
})->with(['draft', 'closed', 'rejected']);

test('a published posting page shows the company, the salary and how to apply', function () {
    $job = JobPost::factory()->for($this->company)->withSalary(1500, 2500, 'EUR')->create([
        'title' => ['ro' => 'Inginer QA', 'en' => 'QA Engineer'],
        'description' => ['ro' => 'Testăm produsul.', 'en' => 'We test the product.'],
        'apply_url' => 'https://acme.test/jobs/qa',
        'apply_email' => 'hr@acme.test',
        'location' => 'Chișinău',
    ]);

    $this->get(route('jobs.show', ['locale' => 'en', 'job' => $job->id]))
        ->assertOk()
        ->assertSee('QA Engineer')
        ->assertSee('Acme Labs')
        ->assertSee('1 500 – 2 500 EUR')
        ->assertSee('We test the product.')
        ->assertSee('https://acme.test/jobs/qa', false)
        ->assertSee('mailto:hr@acme.test', false)
        ->assertSee('application/ld+json', false)
        ->assertSee('JobPosting');
});

test('the posting falls back to Romanian when the interface language is missing', function () {
    $job = JobPost::factory()->for($this->company)->create([
        'title' => ['ro' => 'Contabil șef'],
        'description' => ['ro' => 'Descriere doar în română.'],
    ]);

    $this->get(route('jobs.show', ['locale' => 'ru', 'job' => $job->id]))
        ->assertOk()
        ->assertSee('Contabil șef')
        ->assertSee('data-test="job-public-fallback"', false);
});

test('filters narrow the list by location, work mode and employment type', function () {
    JobPost::factory()->for($this->company)->create(['title' => ['ro' => 'Remote Dev'], 'location' => 'Chișinău', 'remote' => 'remote', 'employment_type' => 'full_time']);
    JobPost::factory()->for($this->company)->create(['title' => ['ro' => 'Onsite Dev'], 'location' => 'Bălți', 'remote' => 'onsite', 'employment_type' => 'internship']);

    $this->get(route('jobs.index', ['locale' => 'ro', 'remote' => 'remote']))
        ->assertSee('Remote Dev')->assertDontSee('Onsite Dev');

    $this->get(route('jobs.index', ['locale' => 'ro', 'location' => 'Bălți']))
        ->assertSee('Onsite Dev')->assertDontSee('Remote Dev');

    $this->get(route('jobs.index', ['locale' => 'ro', 'employment_type' => 'internship']))
        ->assertSee('Onsite Dev')->assertDontSee('Remote Dev');

    $this->get(route('jobs.index', ['locale' => 'ro', 'remote' => 'flying']))
        ->assertSessionHasErrors('remote');
});

test('the unprefixed job URLs redirect to the language of the visitor', function () {
    $job = JobPost::factory()->for($this->company)->create();

    $this->withHeader('Accept-Language', '')->get('/jobs')->assertRedirect(route('jobs.index', 'ro'));
    $this->withHeader('Accept-Language', '')->get('/jobs/'.$job->id)
        ->assertRedirect(route('jobs.show', ['locale' => 'ro', 'job' => $job->id]));
});

test('the home page shows the latest published postings', function () {
    JobPost::factory()->for($this->company)->create(['title' => ['ro' => 'Anunt Pe Home']]);
    JobPost::factory()->for($this->company)->draft()->create(['title' => ['ro' => 'Anunt Ciorna Home']]);

    $this->withHeader('Accept-Language', '')
        ->get(route('home'))
        ->assertOk()
        ->assertSee('Anunt Pe Home')
        ->assertDontSee('Anunt Ciorna Home');
});

test('unknown or unpublished job ids return 404 under every locale', function () {
    $this->get('/ro/jobs/999999')->assertNotFound();
    $this->get('/ru/jobs/999999')->assertNotFound();
});

test('the list is searched by keywords and category, without case or diacritics', function () {
    $company = Company::factory()->create(['name' => 'Brutăria Veche']);
    JobPost::factory()->for($company)->create(['title' => ['ro' => 'Brutar'], 'description' => ['ro' => 'Facem pâine.'], 'category' => 'hospitality', 'location' => 'Chișinău']);
    JobPost::factory()->create(['title' => ['ro' => 'Șofer'], 'description' => ['ro' => 'Livrări.'], 'category' => 'operations', 'location' => 'Bălți']);

    foreach (['q=BRUTAR', 'q=paine', 'q=brutaria', 'category=hospitality', 'location=chisinau'] as $query) {
        $this->get('/ro/jobs?'.$query)->assertOk()->assertSee('Brutar')->assertDontSee('Șofer');
    }

    $this->get('/ro/jobs?category=nope')->assertSessionHasErrors('category');
});
