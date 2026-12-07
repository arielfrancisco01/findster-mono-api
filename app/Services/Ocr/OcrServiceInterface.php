<?php

namespace App\Services\Ocr;

/**
 * Contrato que todos os motores OCR cumprem. A lógica do Findster só conhece esta interface;
 * trocar de motor não obriga a reescrever regras de negócio, modelos nem correspondências.
 */
interface OcrServiceInterface
{
    /** Nome curto do motor (guardado em ocr_processes.engine). */
    public function name(): string;

    /**
     * @param  string  $absolutePath  caminho local da imagem
     *
     * @throws \App\Exceptions\OcrException quando o motor não consegue processar a imagem
     */
    public function recognize(string $absolutePath): OcrResult;
}
