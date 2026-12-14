<?php

use App\Enums\JobRemote;
use App\Models\Company;
use App\Models\JobPost;
use App\Models\User;

beforeEach(function () {
    $owner = User::factory()->company()->create();
    $this->company = Company::factory()->withOwner($owner)->verified()->create(['name' => 'Publică SRL']);
});

test('the public listing needs no token and shows only live published jobs', function () {
    $live = JobPost::factory()->for($this->company)->create(['title' => ['ro' => 'Vizibil', 'en' => 'Visible']]);
    JobPost::factory()->for($this->company)->draft()->create(['title' => ['ro' => 'Ciornă']]);
    JobPost::factory()->for($this->company)->closed()->create(['title' => ['ro' => 'Închis']]);
    JobPost::factory()->for($this->company)->rejected()->create(['title' => ['ro' => 'Respins']]);
    JobPost::factory()->for($this->company)->expired()->create(['title' => ['ro' => 'Expirat']]);

    $response = $this->getJson('/api/v1/public/jobs');

    $response->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $live->id)
        ->assertJsonPath('data.0.title.ro', 'Vizibil')
        ->assertJsonPath('data.0.company.name', 'Publică SRL')
        ->assertJsonPath('data.0.company.verified', true)
        ->assertJsonMissingPath('data.0.external_id')
        ->assertJsonMissingPath('data.0.status')
        ->assertJsonMissingPath('data.0.moderation_note');

    expect($response->json('data.0.url'))->toContain('/ro/jobs/'.$live->id);
});

test('the public listing can be filtered by work mode', function () {
    JobPost::factory()->for($this->company)->create(['remote' => JobRemote::Remote]);
    JobPost::factory()->for($this->company)->create(['remote' => JobRemote::Onsite]);

    $this->getJson('/api/v1/public/jobs?remote=remote')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.remote', 'remote');

    $this->getJson('/api/v1/public/jobs?remote=flying')->assertUnprocessable()->assertJsonValidationErrors(['remote']);
});

test('the public listing is rate limited per IP', function () {
    config(['api.rate_limit.public_per_minute' => 2]);

    $this->getJson('/api/v1/public/jobs')->assertOk();
    $this->getJson('/api/v1/public/jobs')->assertOk();
    $this->getJson('/api/v1/public/jobs')->assertStatus(429)->assertJsonStructure(['message']);
});
