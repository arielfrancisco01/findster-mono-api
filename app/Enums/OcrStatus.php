<?php

namespace App\Enums;

/**
 * Estado do processamento OCR. É independente do estado do documento:
 * um resultado OCR nunca publica nem aprova um registo.
 */
enum OcrStatus: string
{
    case Pendente = 'pendente';
    case EmProcessamento = 'em_processamento';
    case AguardaRevisao = 'aguarda_revisao';       // leitura feita; o utilizador ainda não reviu
    case Concluido = 'concluido';                  // o utilizador reviu e confirmou
    case ConcluidoComAvisos = 'concluido_com_avisos'; // texto lido, mas nenhum campo reconhecido
    case Falhado = 'falhado';
}
