<?php

namespace App\Console\Commands;

use App\Exceptions\OcrException;
use App\Models\DocumentType;
use App\Services\Ocr\FieldExtractor;
use App\Services\Ocr\OcrServiceInterface;
use Illuminate\Console\Command;

class OcrTestCommand extends Command
{
    protected $signature = 'ocr:test {image : Caminho de uma imagem (use apenas documentos fictícios ou de teste)}';

    protected $description = 'Testa o motor OCR configurado (OCR_DRIVER) com uma imagem local';

    public function handle(OcrServiceInterface $ocr, FieldExtractor $extractor): int
    {
        $path = (string) $this->argument('image');

        if (! is_file($path)) {
            $this->error('Ficheiro não encontrado: '.$path);

            return self::FAILURE;
        }

        $this->info('Motor: '.$ocr->name());

        try {
            $result = $ocr->recognize($path);
        } catch (OcrException $e) {
            $this->error($e->getMessage());
            $this->line('Veja o detalhe técnico em storage/logs/laravel.log');

            return self::FAILURE;
        }

        $this->line(sprintf(
            'Tempo: %d ms | palavras: %d | confiança média: %.1f%%',
            $result->durationMs,
            count($result->words),
            $result->averageConfidence() * 100
        ));

        $this->newLine();
        $this->line($result->text !== '' ? $result->text : '(nenhum texto reconhecido)');

        $types = DocumentType::query()->where('is_active', true)->with('fields')->get();
        $type = $extractor->detectType($result, $types);

        $this->newLine();
        $this->info('Tipo sugerido: '.($type?->name ?? '(nenhum)'));

        if ($type) {
            foreach ($extractor->extract($result, $type->fields) as $suggestion) {
                $this->line(sprintf('  %-24s %s  (%.0f%%)', $suggestion['label'], $suggestion['value'], $suggestion['confidence'] * 100));
            }
        }

        return self::SUCCESS;
    }
}
