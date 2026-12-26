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

        // Fotografias pequenas: texto pequeno (ou colorido) perde-se; uma leitura da cópia ampliada recupera palavras.
        if ($extra = $this->upscaledPass($absolutePath, $cfg)) {
            $results[] = $extra;
        }

        $words = WordMerger::merge($results, (float) config('ocr.min_word_confidence'));

        return OcrResult::fromWords($this->name(), $words, (int) ((hrtime(true) - $start) / 1_000_000));
    }

    /**
     * Leitura extra de uma cópia ampliada em tons de cinzento, só para fotografias pequenas.
     * Devolve as palavras já na escala da imagem original (ou null se não se aplica ou falhar).
     *
     * @return array<int, array>|null
     */
    private function upscaledPass(string $path, array $cfg): ?array
    {
        $factor = (int) ($cfg['upscale_factor'] ?? 2);

        if (! ($cfg['upscale'] ?? false) || $factor < 2 || ! function_exists('imagescale') || ! function_exists('imagefilter')) {
            return null;
        }

        $size = @getimagesize($path);

        if ($size === false || $size[0] >= (int) ($cfg['upscale_below'] ?? 1400)) {
            return null;
        }

        $copy = null;

        try {
            $copy = $this->upscaledCopy($path, $factor);

            return $copy === null ? null : self::scaleBoxes($this->runPass($copy, $cfg, []), $factor);
        } catch (Throwable) {
            Log::info('ocr.tesseract_extra_pass_skipped');

            return null;
        } finally {
            if ($copy !== null) {
                @unlink($copy);
            }
        }
    }

    /** Cópia ampliada e em tons de cinzento, numa pasta temporária privada (apagada a seguir). */
    private function upscaledCopy(string $path, int $factor): ?string
    {
        $data = @file_get_contents($path);
        $image = $data === false ? false : @imagecreatefromstring($data);

        if ($image === false) {
            return null;
        }

        $scaled = imagescale($image, imagesx($image) * $factor, -1, IMG_BICUBIC);

        if ($scaled === false) {
            return null;
        }

        imagefilter($scaled, IMG_FILTER_GRAYSCALE);

        $dir = storage_path('app/private/ocr-tmp');

        if (! is_dir($dir)) {
            mkdir($dir, 0700, true);
        }

        $target = $dir.'/up'.$factor.'-'.bin2hex(random_bytes(8)).'.png';

        return imagepng($scaled, $target) ? $target : null;
    }

    /**
     * Volta a pôr na escala da imagem original as caixas lidas numa cópia ampliada.
     *
     * @param  array<int, array>  $words
     * @return array<int, array>
     */
    public static function scaleBoxes(array $words, int $factor): array
    {
        return array_map(function (array $word) use ($factor) {
            $word['box'] = array_map(fn ($v) => (int) round($v / $factor), $word['box']);

            return $word;
        }, $words);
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
