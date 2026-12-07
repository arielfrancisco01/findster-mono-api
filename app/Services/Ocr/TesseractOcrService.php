<?php

namespace App\Services\Ocr;

use App\Exceptions\OcrException;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Tesseract executado como programa externo (sem shell: argumentos separados, sem injecção de comandos).
 * Requer o Tesseract instalado na máquina e o idioma português (por.traineddata).
 */
class TesseractOcrService implements OcrServiceInterface
{
    public function name(): string
    {
        return 'tesseract';
    }

    public function recognize(string $absolutePath): OcrResult
    {
        $cfg = config('ocr.drivers.tesseract');
        $start = hrtime(true);

        $process = new Process(
            [$cfg['binary'], $absolutePath, 'stdout', '-l', $cfg['lang'], '--oem', '1', '--psm', (string) $cfg['psm'], 'tsv'],
            null,
            array_filter(['TESSDATA_PREFIX' => $cfg['tessdata'] ?: null]) ?: null,
            null,
            (float) $cfg['timeout']
        );

        try {
            $process->run();
        } catch (Throwable $e) {
            Log::warning('ocr.tesseract_error', ['type' => $e::class]);
            throw new OcrException('O motor de reconhecimento não respondeu. Tente novamente.');
        }

        if (! $process->isSuccessful()) {
            // O stderr do Tesseract não contém dados do documento; guardamos só o início para diagnóstico.
            Log::warning('ocr.tesseract_failed', [
                'exit_code' => $process->getExitCode(),
                'stderr' => mb_substr($process->getErrorOutput(), 0, 200),
            ]);
            throw new OcrException('O motor de reconhecimento não está disponível neste momento.');
        }

        $words = self::parseTsv($process->getOutput());

        return OcrResult::fromWords($this->name(), $words, (int) ((hrtime(true) - $start) / 1_000_000));
    }

    /** Converte a saída TSV do Tesseract em palavras com caixa e confiança (0 a 1). */
    public static function parseTsv(string $tsv): array
    {
        $words = [];

        foreach (preg_split('/\R/', trim($tsv)) as $row) {
            $c = explode("\t", $row);

            // Colunas: level page block par line word left top width height conf text. Nível 5 = palavra.
            if (count($c) < 12 || $c[0] !== '5') {
                continue;
            }

            $confidence = (float) $c[10];
            $text = trim($c[11]);

            if ($confidence < 0 || $text === '') {
                continue;
            }

            $words[] = [
                'text' => $text,
                'confidence' => round($confidence / 100, 3),
                'box' => [(int) $c[6], (int) $c[7], (int) $c[8], (int) $c[9]],
            ];
        }

        return $words;
    }
}
