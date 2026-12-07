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
}
