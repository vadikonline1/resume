<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Un apel AI contorizat (evaluare sau test de conexiune). Pentru agentul platformei numărăm evaluările pe lună.
 *
 * @property int $id
 * @property int $user_id
 * @property string $source own|platform
 * @property string $purpose evaluation|test
 * @property string $provider
 * @property string $model
 * @property int $input_tokens
 * @property int $output_tokens
 * @property CarbonImmutable $created_at
 */
#[Fillable(['user_id', 'source', 'purpose', 'provider', 'model', 'input_tokens', 'output_tokens'])]
class AiUsage extends Model
{
    public const UPDATED_AT = null;

    public const SOURCE_OWN = 'own';

    public const SOURCE_PLATFORM = 'platform';

    public const PURPOSE_EVALUATION = 'evaluation';

    public const PURPOSE_TEST = 'test';

    protected function casts(): array
    {
        return [
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public static function platformEvaluationsThisMonth(User $user): int
    {
        return static::query()
            ->where('user_id', $user->id)
            ->where('source', self::SOURCE_PLATFORM)
            ->where('purpose', self::PURPOSE_EVALUATION)
            ->where('created_at', '>=', now()->startOfMonth())
            ->count();
    }
}
