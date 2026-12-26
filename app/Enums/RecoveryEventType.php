<?php

namespace App\Enums;

/** Tipos de entrada no histórico de um pedido de recuperação. */
enum RecoveryEventType: string
{
    case Criado = 'criado';
    case AnaliseIniciada = 'analise_iniciada';
    case InformacaoPedida = 'informacao_pedida';
    case InformacaoEnviada = 'informacao_enviada';
    case Aprovado = 'aprovado';
    case Rejeitado = 'rejeitado';
    case Cancelado = 'cancelado';
    case Expirado = 'expirado';
    case Concluido = 'concluido';
}
