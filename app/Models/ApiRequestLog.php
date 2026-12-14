<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Jurnalul cererilor la API-ul companiilor (docs/PLAN.md §4, Faza 10).
 *
 * @property int $id
 * @property int|null $company_id
 * @property int|null $personal_access_token_id
 * @property string $method
 * @property string $path
 * @property int $status
 * @property string|null $ip
 * @property string|null $user_agent
 * @property int $duration_ms
 * @property CarbonImmutable $created_at
 * @property-read Company|null $company
 */
class ApiRequestLog extends Model
{
    use Prunable;

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['company_id', 'personal_access_token_id', 'method', 'path', 'status', 'ip', 'user_agent', 'duration_ms', 'created_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => 'integer',
            'duration_ms' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Cererile mai vechi decât API_LOG_RETENTION_DAYS se șterg zilnic (model:prune).
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays(max(1, (int) config('api.log_retention_days'))));
    }
}
