<?php

namespace App\Enums;

/**
 * Permissões configuráveis do perfil Operador.
 * O Administrador possui todas implicitamente.
 */
enum Permission: string
{
    case AnalisarDocumentos = 'analisar_documentos';
    case ValidarPedidos = 'validar_pedidos';
    case ConfirmarEntregas = 'confirmar_entregas';
    case GerirPontosRecolha = 'gerir_pontos_recolha';

    /** Nome para mostrar no painel. */
    public function label(): string
    {
        return match ($this) {
            self::AnalisarDocumentos => 'Analisar documentos (achados em verificação e correspondências)',
            self::ValidarPedidos => 'Validar pedidos de recuperação',
            self::ConfirmarEntregas => 'Confirmar entregas no balcão',
            self::GerirPontosRecolha => 'Gerir pontos de recolha',
        };
    }
}
