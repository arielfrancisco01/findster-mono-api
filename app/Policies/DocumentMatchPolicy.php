<?php

namespace App\Policies;

use App\Models\DocumentMatch;
use App\Models\User;

class DocumentMatchPolicy
{
    /** Só o dono do registo perdido pode ver e descartar a correspondência. */
    public function dismiss(User $user, DocumentMatch $match): bool
    {
        return $match->lostDocument->user_id === $user->id;
    }
}
