<?php

namespace App\Enums;

enum DocumentKind: string
{
    case Lost = 'lost';
    case Found = 'found';

    public function codePrefix(): string
    {
        return $this === self::Lost ? 'P' : 'A';
    }
}
