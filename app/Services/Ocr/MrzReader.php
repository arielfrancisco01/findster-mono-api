<?php

namespace App\Services\Ocr;

use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Segunda leitura, dedicada, da zona de leitura óptica (MRZ) de um passaporte.
 *
 * A MRZ vem numa fonte própria (OCR-B) e a leitura geral do Tesseract costuma truncá-la ou trocar caracteres.
 * Aqui recorta-se só a faixa onde a leitura geral viu linhas com «<», amplia-se, e lê-se com uma lista
 * fechada de caracteres (A-Z, 0-9 e «<»). O resultado é validado depois pelos dígitos de controlo (MrzParser):
 * se não conferirem, não é usado.
 *
 * Só funciona com o Tesseract (os outros motores já leem a MRZ no texto geral) e precisa da extensão GD.
 * Qualquer falha devolve uma lista vazia: nunca impede a leitura normal.
 */
class MrzReader
{
    private const WHITELIST = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789<';

    /** Largura máxima do recorte ampliado: chega para o Tesseract e limita a memória usada pelo GD. */
    private const MAX_WIDTH = 3000;

    public function available(): bool
    {
        return config('ocr.driver') === 'tesseract'
            && function_exists('imagecreatefromstring') && function_exists('imagecrop')
            && function_exists('imagescale') && function_exists('imagefilter');
    }

    /** @return list<string> linhas candidatas a MRZ, como o Tesseract as leu */
    public function read(string $imagePath, OcrResult $ocr): array
    {
        $band = $this->band($ocr);

        if ($band === null || ! $this->available()) {
            return [];
        }

        $crop = null;

        try {
            $crop = $this->prepareCrop($imagePath, $band);

            return $crop === null ? [] : $this->recognize($crop);
        } catch (Throwable $e) {
            Log::info('ocr.mrz_read_skipped', ['type' => $e::class]);

            return [];
        } finally {
            if ($crop !== null) {
                @unlink($crop);
            }
        }
    }

    /**
     * Faixa vertical (y inicial, y final, altura de linha) das linhas que parecem MRZ na leitura geral.
     *
     * @return array{0: float, 1: float, 2: float}|null
     */
    private function band(OcrResult $ocr): ?array
    {
        $found = [];

        foreach ($ocr->lines as $line) {
            $text = strtoupper((string) preg_replace('/[^A-Za-z0-9<]/', '', $line['text']));

            if (substr_count($text, '<') >= 3 || preg_match('/^P[A-Z<]{1,2}AGO/', $text) || preg_match('/\d{6}\d[MF<]\d{6}\d/', $text)) {
                $found[] = $line['box'];
            }
        }

        if ($found === []) {
            return null;
        }

        $top = min(array_map(fn ($b) => $b[1], $found));
        $bottom = max(array_map(fn ($b) => $b[1] + $b[3], $found));
        $heights = array_map(fn ($b) => $b[3], $found);
        sort($heights);

        return [(float) $top, (float) $bottom, (float) max(8, $heights[intdiv(count($heights), 2)])];
    }

    /** Guarda um recorte ampliado, em tons de cinzento, com margem branca; devolve o caminho. */
    private function prepareCrop(string $path, array $band): ?string
    {
        $data = @file_get_contents($path);
        $image = $data === false ? false : @imagecreatefromstring($data);

        if ($image === false) {
            return null;
        }

        [$top, $bottom, $lineHeight] = $band;
        $width = imagesx($image);
        $imageHeight = imagesy($image);
        $y = (int) max(0, $top - $lineHeight);
        $height = (int) min($imageHeight - $y, ($bottom - $top) + 2.5 * $lineHeight);

        // A MRZ ocupa o fundo da página. Uma faixa muito alta vem de linhas detectadas por engano:
        // fica-se só com a parte de baixo.
        $maxHeight = (int) ($imageHeight * 0.4);
        if ($height > $maxHeight) {
            $y += $height - $maxHeight;
            $height = $maxHeight;
        }

        // As coordenadas vêm da leitura geral: se não couberem na imagem (outra imagem, ou leitura noutra escala),
        // não se recorta (um recorte fora dos limites pode até fazer o GD falhar).
        if ($y >= $imageHeight || $height < 10 || $width < 50) {
            return null;
        }

        $cropped = imagecrop($image, ['x' => 0, 'y' => $y, 'width' => $width, 'height' => $height]);

        // Liberta a fotografia inteira antes de criar as cópias ampliadas.
        unset($image, $data);

        if ($cropped === false) {
            return null;
        }

        imagefilter($cropped, IMG_FILTER_GRAYSCALE);
        imagefilter($cropped, IMG_FILTER_CONTRAST, -25);

        $scaled = imagescale($cropped, min($width * 2, self::MAX_WIDTH), -1, IMG_BICUBIC);
        unset($cropped);

        if ($scaled === false) {
            return null;
        }

        // Margem branca: o Tesseract perde texto encostado ao limite da imagem.
        $margin = 40;
        $canvas = imagecreatetruecolor(imagesx($scaled) + 2 * $margin, imagesy($scaled) + 2 * $margin);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopy($canvas, $scaled, $margin, $margin, 0, 0, imagesx($scaled), imagesy($scaled));

        unset($scaled);

        $dir = storage_path('app/private/ocr-tmp');

        if (! is_dir($dir)) {
            mkdir($dir, 0700, true);
        }

        $target = $dir.'/mrz-'.bin2hex(random_bytes(8)).'.png';

        return imagepng($canvas, $target) ? $target : null;
    }

    /** @return list<string> */
    private function recognize(string $path): array
    {
        $cfg = config('ocr.drivers.tesseract');

        $process = new Process(
            [$cfg['binary'], $path, 'stdout', '-l', $cfg['lang'], '--oem', '1', '--psm', '6', '-c', 'tessedit_char_whitelist='.self::WHITELIST],
            null,
            array_filter(['TESSDATA_PREFIX' => $cfg['tessdata'] ?: null]) ?: null,
            null,
            (float) $cfg['timeout']
        );

        $process->run();

        if (! $process->isSuccessful()) {
            return [];
        }

        $lines = [];

        foreach (preg_split('/\R/', $process->getOutput()) ?: [] as $line) {
            $line = strtoupper((string) preg_replace('/[^A-Za-z0-9<]/', '', $line));

            // Só linhas com o comprimento de uma MRZ (as duas têm 44 caracteres; aceitam-se truncadas).
            if (strlen($line) >= 25) {
                $lines[] = $line;
            }
        }

        return $lines;
    }
}
