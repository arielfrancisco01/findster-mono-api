<?php

namespace App\Console\Commands;

use App\Exceptions\OcrException;
use App\Models\DocumentType;
use App\Services\Ocr\DocumentReader;
use App\Services\Ocr\OcrServiceInterface;
use Illuminate\Console\Command;

class OcrTestCommand extends Command
{
    protected $signature = 'ocr:test {image : Caminho de uma imagem (use apenas documentos fictícios ou de teste)} {--type= : Tipo escolhido (slug), como se o utilizador o tivesse seleccionado} {--text : Mostra também o texto lido}';

    protected $description = 'Testa o motor OCR configurado (OCR_DRIVER) com uma imagem local';

    public function handle(OcrServiceInterface $ocr, DocumentReader $reader): int
    {
        $path = (string) $this->argument('image');

        if (! is_file($path)) {
            $this->error('Ficheiro não encontrado: '.$path);

            return self::FAILURE;
        }

        $this->info('Motor: '.$ocr->name());

        $selected = $this->option('type') ? DocumentType::where('slug', $this->option('type'))->first() : null;

        try {
            $read = $reader->read($path, $selected);
        } catch (OcrException $e) {
            $this->error($e->getMessage());
            $this->line('Veja o detalhe técnico em storage/logs/laravel.log');

            return self::FAILURE;
        }

        $this->line(sprintf(
            'Tempo: %d ms | palavras: %d | confiança média: %.1f%%',
            $read->result->durationMs,
            count($read->result->words),
            $read->result->averageConfidence() * 100
        ));

        if ($this->option('text')) {
            $this->newLine();
            $this->line($read->result->text !== '' ? $read->result->text : '(nenhum texto reconhecido)');
        }

        $this->newLine();
        $this->info('1.º andar — tipo');
        $this->line('  Estado: '.$read->resolution->status.' | rotação: '.$read->rotation.'° | no documento: '.$read->detection->status);
        $this->line('  Pontuações: '.json_encode($read->detection->scores));
        $this->line('  Tipo para extrair: '.($read->resolution->type?->name ?? '(nenhum: não se extrai)'));

        if ($read->resolution->canExtract()) {
            $this->info('2.º andar — dados');

            foreach ($read->suggestions as $suggestion) {
                $this->line(sprintf('  %-24s %s  (%.0f%%)', $suggestion['label'], $suggestion['value'], $suggestion['confidence'] * 100));
            }

            if ($read->suggestions === []) {
                $this->line('  (nenhum campo extraído)');
            }
        }

        return self::SUCCESS;
    }
}
