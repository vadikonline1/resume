<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Token Sanctum al unei companii (docs/PLAN.md §4). Tokenul aparține unui membru (proprietar la creare),
 * dar acces are doar pentru anunțurile companiei `company_id`, cât timp utilizatorul mai e membru.
 *
 * @property int|null $company_id
 * @property-read Company|null $company
 */
class ApiToken extends PersonalAccessToken
{
    protected $table = 'personal_access_tokens';

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
