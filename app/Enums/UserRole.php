<?php

namespace App\Enums;

enum UserRole: string
{
    case Cidadao = 'cidadao';
    case Operador = 'operador';
    case Administrador = 'administrador';

    public function isStaff(): bool
    {
        return $this !== self::Cidadao;
    }
}
