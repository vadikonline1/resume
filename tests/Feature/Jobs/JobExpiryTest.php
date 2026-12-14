<?php

use App\Enums\JobStatus;
use App\Models\Company;
use App\Models\JobPost;
use Illuminate\Console\Scheduling\Schedule;

beforeEach(function () {
    $this->company = Company::factory()->create();
});

test('the expiry command closes only published postings whose time is over', function () {
    $expired = JobPost::factory()->for($this->company)->expired()->create();
    $active = JobPost::factory()->for($this->company)->create();
    $draft = JobPost::factory()->for($this->company)->draft()->create();
    $rejected = JobPost::factory()->for($this->company)->rejected()->create();

    $this->artisan('jobs:expire')->assertSuccessful();

    expect($expired->fresh()->status)->toBe(JobStatus::Closed)
        ->and($active->fresh()->status)->toBe(JobStatus::Published)
        ->and($draft->fresh()->status)->toBe(JobStatus::Draft)
        ->and($rejected->fresh()->status)->toBe(JobStatus::Rejected);
});

test('a posting past its expiry is hidden from the public even before the command runs', function () {
    $job = JobPost::factory()->for($this->company)->expired()->create(['title' => ['ro' => 'Expirat Chiar Acum']]);

    $this->withHeader('Accept-Language', '')->get(route('jobs.index', 'ro'))->assertDontSee('Expirat Chiar Acum');
    $this->get(route('jobs.show', ['locale' => 'ro', 'job' => $job->id]))->assertNotFound();

    expect($job->fresh()->status)->toBe(JobStatus::Published);
});

test('the expiry command runs every hour', function () {
    $events = collect(app(Schedule::class)->events());

    expect($events->contains(fn ($event) => str_contains((string) $event->command, 'jobs:expire')
        && $event->expression === '0 * * * *'))->toBeTrue();
});

test('the expiry window comes from configuration and restarts on republish', function () {
    config(['jobs.expiry_days' => 7]);
    $job = JobPost::factory()->for($this->company)->draft()->create();

    $job->publish();

    expect($job->fresh()->expires_at->between(now()->addDays(7)->subMinute(), now()->addDays(7)->addMinute()))->toBeTrue();

    $job->update(['expires_at' => now()->subDay()]);
    $job->fresh()->publish();

    expect($job->fresh()->expires_at->isFuture())->toBeTrue();
});
