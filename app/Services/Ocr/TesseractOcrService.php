<?php

namespace App\Services\Ocr;

use App\Exceptions\OcrException;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Tesseract executado como programa externo (sem shell: argumentos separados, sem injecção de comandos).
 * Requer o Tesseract instalado e o idioma português (por.traineddata).
 *
 * Faz duas leituras da mesma imagem e junta-as (ver WordMerger):
 *   1. normal;
 *   2. com binarização adaptativa Sauvola, que lê bem texto sobre fundos com gradientes, brilho e
 *      padrões de segurança (típico dos BI). Se a versão do Tesseract não a suportar, é ignorada.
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

        $passes = [[]];
        if ($cfg['multi_pass']) {
            $passes[] = ['-c', 'thresholding_method=2', '--dpi', '300'];
        }

        $results = [];

        foreach ($passes as $index => $extra) {
            try {
                $results[] = $this->runPass($absolutePath, $cfg, $extra);
            } catch (OcrException $e) {
                if ($index === 0) {
                    throw $e; // a leitura principal é obrigatória
                }

                Log::info('ocr.tesseract_extra_pass_skipped');
            }
        }

        $words = WordMerger::merge($results, (float) config('ocr.min_word_confidence'));

        return OcrResult::fromWords($this->name(), $words, (int) ((hrtime(true) - $start) / 1_000_000));
    }

    private function runPass(string $path, array $cfg, array $extra): array
    {
        // tessedit_create_tsv=1 devolve o TSV sem depender do ficheiro de configuração "tsv" da instalação.
        $command = array_merge(
            [$cfg['binary'], $path, 'stdout', '-l', $cfg['lang'], '--oem', '1', '--psm', (string) $cfg['psm'], '-c', 'tessedit_create_tsv=1'],
            $extra
        );

        $process = new Process(
            $command,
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

        $output = $process->getOutput();

        if (! self::hasTsvHeader($output)) {
            Log::warning('ocr.tesseract_unexpected_output', ['stderr' => mb_substr($process->getErrorOutput(), 0, 200)]);
            throw new OcrException('O motor de reconhecimento devolveu um formato inesperado.');
        }

        return self::parseTsv($output);
    }

    public static function hasTsvHeader(string $output): bool
    {
        return str_starts_with(ltrim($output, "\xEF\xBB\xBF \r\n"), "level\t");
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
