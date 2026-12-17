<?php

namespace App\Models;

use App\Enums\AiProvider;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Setările AI ale unui utilizator. Fără cheie = agentul platformei. Cheia e criptată (APP_KEY).
 *
 * @property int $id
 * @property int $user_id
 * @property AiProvider|null $provider
 * @property string|null $model
 * @property string|null $api_key
 * @property CarbonImmutable|null $consent_at
 * @property CarbonImmutable|null $last_tested_at
 * @property bool|null $last_test_ok
 */
#[Fillable(['user_id', 'provider', 'model', 'api_key', 'consent_at', 'last_tested_at', 'last_test_ok'])]
#[Hidden(['api_key'])]
class AiSetting extends Model
{
    protected function casts(): array
    {
        return [
            'provider' => AiProvider::class,
            'api_key' => 'encrypted',
            'consent_at' => 'datetime',
            'last_tested_at' => 'datetime',
            'last_test_ok' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function hasOwnKey(): bool
    {
        return $this->provider !== null && filled($this->api_key);
    }
}
