<?php

use App\Enums\JobRemote;
use App\Enums\JobStatus;
use App\Models\Company;
use App\Models\JobPost;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->owner = User::factory()->company()->create();
    $this->company = Company::factory()->withOwner($this->owner)->create(['name' => 'Acme']);
    $this->member = User::factory()->company()->create();
    $this->company->members()->attach($this->member, ['role' => 'member']);
});

test('a company creates a draft with translations and the draft is not public', function () {
    $component = Livewire::actingAs($this->owner)
        ->test('pages::company.jobs.form')
        ->set('form.title.ro', 'Dezvoltator PHP')
        ->set('form.title.en', 'PHP Developer')
        ->set('form.description.ro', 'Descriere în română.')
        ->set('form.location', 'Chișinău')
        ->set('form.remote', 'hybrid')
        ->set('form.employment_type', 'full_time')
        ->set('form.salary_min', '2000')
        ->set('form.salary_max', '3000')
        ->set('form.currency', 'EUR')
        ->set('form.apply_email', 'jobs@acme.test')
        ->call('save');

    $job = JobPost::query()->where('company_id', $this->company->id)->firstOrFail();

    expect($job->status)->toBe(JobStatus::Draft)
        ->and($job->created_by)->toBe($this->owner->id)
        ->and($job->getTranslation('title', 'en'))->toBe('PHP Developer')
        ->and($job->getTranslation('title', 'ru', false))->toBe('')
        ->and($job->salary_min)->toBe(2000)
        ->and($job->remote)->toBe(JobRemote::Hybrid)
        ->and($job->isListed())->toBeFalse();

    $component->assertRedirect(route('company.jobs.edit', $job));
    $this->get(route('jobs.show', ['locale' => 'ro', 'job' => $job->id]))->assertNotFound();
});

test('publishing sets the expiry window and returns to the list', function () {
    config(['jobs.expiry_days' => 14]);

    Livewire::actingAs($this->owner)
        ->test('pages::company.jobs.form')
        ->set('form.title.ro', 'Designer')
        ->set('form.description.ro', 'Descriere.')
        ->call('publish')
        ->assertRedirect(route('company.jobs'));

    $job = JobPost::query()->where('company_id', $this->company->id)->firstOrFail();

    expect($job->status)->toBe(JobStatus::Published)
        ->and($job->published_at)->not->toBeNull()
        ->and($job->expires_at->between(now()->addDays(14)->subMinute(), now()->addDays(14)->addMinute()))->toBeTrue()
        ->and($job->isListed())->toBeTrue();
});

test('the romanian title and description are required', function () {
    Livewire::actingAs($this->owner)
        ->test('pages::company.jobs.form')
        ->set('form.title.ro', '')
        ->set('form.description.ro', '')
        ->call('save')
        ->assertHasErrors(['form.title.ro', 'form.description.ro']);

    expect(JobPost::count())->toBe(0);
});

test('salary needs a currency and the minimum cannot exceed the maximum', function () {
    Livewire::actingAs($this->owner)
        ->test('pages::company.jobs.form')
        ->set('form.title.ro', 'Analist')
        ->set('form.description.ro', 'Descriere.')
        ->set('form.salary_min', '3000')
        ->call('save')
        ->assertHasErrors(['form.salary_min']);

    Livewire::actingAs($this->owner)
        ->test('pages::company.jobs.form')
        ->set('form.title.ro', 'Analist')
        ->set('form.description.ro', 'Descriere.')
        ->set('form.salary_min', '3000')
        ->set('form.salary_max', '2000')
        ->set('form.currency', 'EUR')
        ->call('save')
        ->assertHasErrors(['form.salary_max']);

    expect(JobPost::count())->toBe(0);
});

test('members can edit and publish, but not delete', function () {
    $job = JobPost::factory()->for($this->company)->draft()->create();

    Livewire::actingAs($this->member)
        ->test('pages::company.jobs.form', ['job' => $job])
        ->set('form.location', 'Bălți')
        ->call('publish');

    expect($job->fresh()->location)->toBe('Bălți')
        ->and($job->fresh()->status)->toBe(JobStatus::Published);

    // Acțiunile neautorizate din Livewire răspund cu 403 (nu aruncă excepție în test), deci verificăm starea.
    Livewire::actingAs($this->member)
        ->test('pages::company.jobs.index')
        ->call('delete', $job->id);

    expect($job->fresh()->trashed())->toBeFalse();
});

test('the owner can delete a posting and it disappears from the list', function () {
    $job = JobPost::factory()->for($this->company)->create(['title' => ['ro' => 'Șters']]);

    Livewire::actingAs($this->owner)
        ->test('pages::company.jobs.index')
        ->call('delete', $job->id);

    expect($job->fresh()->trashed())->toBeTrue();
});

test('the list shows only the postings of the own company', function () {
    JobPost::factory()->for($this->company)->create(['title' => ['ro' => 'Anunț Acme']]);
    JobPost::factory()->for(Company::factory()->create(['name' => 'Other']))->create(['title' => ['ro' => 'Anunț Altă firmă']]);

    $this->actingAs($this->owner)
        ->get(route('company.jobs'))
        ->assertOk()
        ->assertSee('Anunț Acme')
        ->assertDontSee('Anunț Altă firmă');
});

test('users outside the company cannot open or edit a posting', function () {
    $job = JobPost::factory()->for($this->company)->create();
    $outsider = User::factory()->company()->create();
    Company::factory()->withOwner($outsider)->create();

    $this->actingAs($outsider)->get(route('company.jobs.edit', $job))->assertForbidden();
    $this->actingAs($this->owner)->get(route('company.jobs.edit', $job))->assertOk();
    $this->actingAs(User::factory()->create())->get(route('company.jobs'))->assertForbidden();
});

test('the closing action closes a published posting', function () {
    $job = JobPost::factory()->for($this->company)->create();

    Livewire::actingAs($this->owner)
        ->test('pages::company.jobs.index')
        ->call('close', $job->id);

    expect($job->fresh()->status)->toBe(JobStatus::Closed);
});

test('job descriptions keep only safe formatting', function () {
    Livewire::actingAs($this->owner)
        ->test('pages::company.jobs.form')
        ->set('form.title.ro', 'Designer')
        ->set('form.description.ro', '<div>Cerințe:</div><ul><li>Figma</li></ul><script>alert(1)</script><a href="javascript:x()">rău</a>')
        ->call('save')
        ->assertHasNoErrors();

    expect(JobPost::query()->where('company_id', $this->company->id)->firstOrFail()->getTranslation('description', 'ro'))
        ->toBe('<div>Cerințe:</div><ul><li>Figma</li></ul>rău');
});
