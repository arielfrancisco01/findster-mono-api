<?php

namespace App\Policies;

use App\Models\RecoveryRequest;
use App\Models\User;

class RecoveryRequestPolicy
{
    /** O pedido, as respostas e o histórico são do requerente (a equipa usa as rotas /admin). */
    public function manage(User $user, RecoveryRequest $request): bool
    {
        return $request->claimant_id === $user->id;
    }
}
