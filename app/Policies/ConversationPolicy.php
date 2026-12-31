<?php

namespace App\Policies;

use App\Models\Conversation;
use App\Models\User;

/**
 * Conversația e văzută doar de candidat și de membrii companiei. Doar candidatul poate bloca firma.
 */
class ConversationPolicy
{
    public function view(User $user, Conversation $conversation): bool
    {
        return $user->isCompany()
            ? $user->belongsToCompany($conversation->company)
            : $user->isPerson() && $conversation->user_id === $user->id;
    }

    public function block(User $user, Conversation $conversation): bool
    {
        return $user->isPerson() && $conversation->user_id === $user->id;
    }
}
