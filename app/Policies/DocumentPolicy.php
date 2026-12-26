<?php

namespace App\Policies;

use App\Enums\DocumentKind;
use App\Enums\Permission;
use App\Models\Document;
use App\Models\User;

class DocumentPolicy
{
    private function owns(User $user, Document $document): bool
    {
        return $user->id === $document->user_id;
    }

    public function view(User $user, Document $document): bool
    {
        return $this->owns($user, $document) || $user->role->isStaff();
    }

    public function update(User $user, Document $document): bool
    {
        return $this->owns($user, $document);
    }

    public function delete(User $user, Document $document): bool
    {
        return $this->owns($user, $document);
    }

    /**
     * A fotografia original é dado pessoal: só o dono e quem tem permissão de análise.
     * Quem valida pedidos de recuperação também precisa dela para comparar com as respostas.
     */
    public function viewImage(User $user, Document $document): bool
    {
        return $this->owns($user, $document)
            || $user->hasPermission(Permission::AnalisarDocumentos)
            || $user->hasPermission(Permission::ValidarPedidos);
    }

    /** As correspondências são para o dono do perdido. Quem encontrou o documento não vê quem o perdeu. */
    public function viewMatches(User $user, Document $document): bool
    {
        return $this->owns($user, $document) && $document->kind === DocumentKind::Lost;
    }
}
