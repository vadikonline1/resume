<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Mesajul unei persoane către recrutor, trimis prin pagina publică a recrutorului.
 *
 * @property int $id
 * @property int $recruiter_id
 * @property string $sender_name
 * @property string $sender_email
 * @property string $body
 * @property Carbon|null $read_at
 */
#[Fillable(['recruiter_id', 'sender_name', 'sender_email', 'body'])]
class RecruiterMessage extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recruiter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recruiter_id');
    }
}
