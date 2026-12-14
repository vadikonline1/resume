<?php

use App\Models\Company;
use App\Models\User;

beforeEach(function () {
    $this->owner = User::factory()->company()->create();
    $this->company = Company::factory()->withOwner($this->owner)->create();
});

test('a token is limited per minute and gets a JSON 429 after the limit', function () {
    config(['api.rate_limit.company_per_minute' => 3]);
    $plain = companyApiToken($this->owner, $this->company);

    foreach (range(1, 3) as $_) {
        $this->getJson('/api/v1/jobs', apiAuth($plain))->assertOk();
    }

    $this->getJson('/api/v1/jobs', apiAuth($plain))
        ->assertStatus(429)
        ->assertJsonStructure(['message']);
});

test('the limit belongs to the token, so a second token is not affected', function () {
    config(['api.rate_limit.company_per_minute' => 1]);

    $first = companyApiToken($this->owner, $this->company);
    $second = companyApiToken($this->owner, $this->company);

    $this->getJson('/api/v1/jobs', apiAuth($first))->assertOk();
    $this->getJson('/api/v1/jobs', apiAuth($first))->assertStatus(429);
    $this->getJson('/api/v1/jobs', apiAuth($second))->assertOk();
});
