<?php

namespace App\Actions\Account;

use App\Models\Resume;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Ștergerea contului (docs/PLAN.md §12), în două etape:
 *
 * 1. Acum: CV-urile se retrag imediat (soft delete: nu mai apar pe paginile publice, în PDF sau în API),
 *    tokenurile personale se revocă, apartenența la companii se șterge, iar contul se marchează șters
 *    (nu mai poate face login).
 * 2. După ACCOUNT_PURGE_AFTER_DAYS zile: comanda accounts:purge șterge definitiv tot (vezi PurgeDeletedAccounts).
 */
class DeleteAccount
{
    public function __invoke(User $user): void
    {
        DB::transaction(function () use ($user): void {
            Resume::query()->where('user_id', $user->id)->get()->each->delete();

            $user->tokens()->delete();
            $user->companies()->detach();

            $user->delete();
        });
    }
}
