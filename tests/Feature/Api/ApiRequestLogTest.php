<?php

use App\Models\ApiRequestLog;
use App\Models\Company;
use App\Models\User;

beforeEach(function () {
    $this->owner = User::factory()->company()->create();
    $this->company = Company::factory()->withOwner($this->owner)->create();
});

test('every request is logged with the company, the status and the path', function () {
    $plain = companyApiToken($this->owner, $this->company);

    $this->getJson('/api/v1/jobs', apiAuth($plain))->assertOk();
    $this->postJson('/api/v1/jobs', ['title' => 'Fără descriere'], apiAuth($plain))->assertUnprocessable();
    app('auth')->forgetGuards();

    $this->getJson('/api/v1/jobs')->assertUnauthorized();

    $logs = ApiRequestLog::query()->orderBy('id')->get();

    expect($logs)->toHaveCount(3)
        ->and($logs[0]->company_id)->toBe($this->company->id)
        ->and($logs[0]->method)->toBe('GET')
        ->and($logs[0]->path)->toBe('/api/v1/jobs')
        ->and($logs[0]->status)->toBe(200)
        ->and($logs[1]->method)->toBe('POST')
        ->and($logs[1]->status)->toBe(422)
        ->and($logs[2]->company_id)->toBeNull()
        ->and($logs[2]->status)->toBe(401)
        ->and($logs[2]->duration_ms)->toBeInt();
});

test('logs older than the retention period are pruned', function () {
    config(['api.log_retention_days' => 30]);

    ApiRequestLog::query()->create(['method' => 'GET', 'path' => '/api/v1/jobs', 'status' => 200, 'duration_ms' => 3, 'created_at' => now()->subDays(40)]);
    ApiRequestLog::query()->create(['method' => 'GET', 'path' => '/api/v1/jobs', 'status' => 200, 'duration_ms' => 3, 'created_at' => now()->subDays(2)]);

    $this->artisan('model:prune', ['--model' => [ApiRequestLog::class]])->assertSuccessful();

    expect(ApiRequestLog::count())->toBe(1);
});
