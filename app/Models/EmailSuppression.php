<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Adresă care nu mai primește CV-uri de pe platformă (dezabonare din emailul de trimitere, docs/PLAN.md §8).
 *
 * @property int $id
 * @property string $email
 * @property string $reason
 */
class EmailSuppression extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    public static function covers(string $email): bool
    {
        return static::query()->where('email', $email)->exists();
    }
}
