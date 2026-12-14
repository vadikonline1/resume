<?php

use App\Enums\JobStatus;
use App\Models\Company;
use App\Models\JobPost;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->owner = User::factory()->company()->create();
    $this->company = Company::factory()->withOwner($this->owner)->create(['name' => 'Moderated Co']);
});

test('an admin rejects a posting with a reason that the company sees', function () {
    $job = JobPost::factory()->for($this->company)->create(['title' => ['ro' => 'Anunț Suspect']]);

    Livewire::actingAs($this->admin)
        ->test('pages::admin.jobs')
        ->call('openReject', $job->id)
        ->set('rejectNote', 'Salariu nerealist pentru poziție.')
        ->call('reject')
        ->assertHasNoErrors();

    expect($job->fresh()->status)->toBe(JobStatus::Rejected)
        ->and($job->fresh()->moderation_note)->toBe('Salariu nerealist pentru poziție.');

    $this->actingAs($this->owner)
        ->get(route('company.jobs'))
        ->assertSee('Salariu nerealist pentru poziție.');
});

test('the rejection reason is required', function () {
    $job = JobPost::factory()->for($this->company)->create();

    Livewire::actingAs($this->admin)
        ->test('pages::admin.jobs')
        ->call('openReject', $job->id)
        ->set('rejectNote', '')
        ->call('reject')
        ->assertHasErrors(['rejectNote']);

    expect($job->fresh()->status)->toBe(JobStatus::Published);
});

test('a rejected posting cannot be published by the company until a moderator restores it', function () {
    $job = JobPost::factory()->for($this->company)->rejected('Nu respectă regulile.')->create();

    Livewire::actingAs($this->owner)
        ->test('pages::company.jobs.index')
        ->call('publish', $job->id);

    expect($job->fresh()->status)->toBe(JobStatus::Rejected);

    Livewire::actingAs($this->admin)
        ->test('pages::admin.jobs')
        ->call('restore', $job->id);

    expect($job->fresh()->status)->toBe(JobStatus::Draft)
        ->and($job->fresh()->moderation_note)->toBeNull();

    Livewire::actingAs($this->owner)
        ->test('pages::company.jobs.index')
        ->call('publish', $job->id);

    expect($job->fresh()->status)->toBe(JobStatus::Published);
});

test('admins close postings and the list filters by status', function () {
    $published = JobPost::factory()->for($this->company)->create(['title' => ['ro' => 'Anunț Publicat Admin']]);
    JobPost::factory()->for($this->company)->draft()->create(['title' => ['ro' => 'Anunț Ciornă Admin']]);

    Livewire::actingAs($this->admin)
        ->test('pages::admin.jobs')
        ->set('status', 'published')
        ->assertSee('Anunț Publicat Admin')
        ->assertDontSee('Anunț Ciornă Admin')
        ->call('close', $published->id);

    expect($published->fresh()->status)->toBe(JobStatus::Closed);
});

test('only admins can open the moderation page', function () {
    $this->actingAs($this->admin)->get(route('admin.jobs'))->assertOk();
    $this->actingAs($this->owner)->get(route('admin.jobs'))->assertForbidden();
    $this->actingAs(User::factory()->create())->get(route('admin.jobs'))->assertForbidden();

});
