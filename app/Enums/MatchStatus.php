<?php

namespace App\Enums;

enum MatchStatus: string
{
    case Ativa = 'ativa';
    case Descartada = 'descartada'; // o dono do perdido indicou que não é o seu documento
}
