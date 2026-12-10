<?php

namespace App\Services;

use App\Models\Document;
use App\Models\DocumentImage;
use App\Models\OcrProcess;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Gera a imagem pública de um achado. É um ficheiro DERIVADO, criado no servidor:
 *
 *   1. toda a imagem é pixelada em blocos grandes (cara, brasão, holograma, assinatura, fundo...);
 *   2. cada palavra detectada pelo OCR é coberta por uma barra preta;
 *   3. só o cabeçalho impresso ("REPÚBLICA DE ANGOLA", "BILHETE DE IDENTIDADE"...) volta a ficar nítido.
 *
 * Nada disto é CSS nem blur no frontend: os pixels originais não existem no ficheiro público.
 * Se não for possível garantir a ocultação, devolve null e o registo fica em verificação.
 */
class PublicImageService
{
    /** Palavras de cabeçalho que podem ficar visíveis (sem acentos, minúsculas). */
    private const HEADER_WORDS = [
        'republica', 'de', 'angola', 'bilhete', 'identidade', 'cidadao', 'nacional',
        'passaporte', 'passport', 'carta', 'conducao', 'cartao', 'eleitor', 'profissional', 'identificacao',
    ];

    private const MIN_HEADER_WORDS = 2;      // palavras de cabeçalho distintas (sem contar "de")
    private const HEADER_ZONE = 0.5;         // só conta o cabeçalho na metade de cima da imagem
    private const HEADER_MIN_CONFIDENCE = 0.8;
    private const MIN_WORDS = 8;             // leitura mínima para confiar na detecção do texto
    private const MIN_AVERAGE_CONFIDENCE = 0.5;
    private const MAX_PIXELS = 16_000_000;   // evita esgotar a memória do GD (16 megapixéis)
    private const MAX_SIDE = 1000;

    public function generate(Document $document): ?DocumentImage
    {
        $original = $document->originalImage;

        if (! $original) {
            return null;
        }

        $words = $this->readWords($document, $original->sha256);

        if ($words === null) {
            return null;
        }

        $disk = config('findster.private_disk');

        try {
            $binary = $this->render(Storage::disk($disk)->path($original->path), $words);
        } catch (Throwable) {
            $binary = null;
        }

        if ($binary === null) {
            return null;
        }

        $previous = $document->images()->where('variant', 'public')->first();
        $path = "documents/{$document->id}/public/".Str::uuid()->toString().'.jpg';

        Storage::disk($disk)->put($path, $binary);

        $image = $document->images()->updateOrCreate(['variant' => 'public'], [
            'disk' => $disk,
            'path' => $path,
            'mime' => 'image/jpeg',
            'size_bytes' => strlen($binary),
            'sha256' => hash('sha256', $binary),
        ]);

        if ($previous && $previous->path !== $path) {
            Storage::disk($previous->disk)->delete($previous->path);
        }

        ActivityLogger::log('document.public_image_generated', $document, ['size_bytes' => strlen($binary)]);

        return $image;
    }

    /** Remove a versão pública (ex.: quando a fotografia original é substituída). */
    public function discard(Document $document): void
    {
        $image = $document->images()->where('variant', 'public')->first();

        if ($image) {
            Storage::disk($image->disk)->delete($image->path);
            $image->delete();
        }
    }

    /**
     * Devolve o JPEG público, ou null se não for seguro gerá-lo.
     *
     * @param  array<int, array{text: string, confidence: float, box: array{0:int,1:int,2:int,3:int}}>  $words
     */
    public function render(string $path, array $words): ?string
    {
        if (! function_exists('imagecreatetruecolor') || ! function_exists('imagefilter')) {
            return null; // extensão GD não disponível
        }

        $info = @getimagesize($path);

        if (! $info || $info[0] * $info[1] > self::MAX_PIXELS) {
            return null;
        }

        [$width, $height] = $info;

        // As caixas do OCR estão em coordenadas desta imagem. Separa cabeçalho e restante texto.
        $header = [];
        $others = [];

        foreach ($words as $word) {
            if ($this->isHeaderWord($word, $height)) {
                $header[] = $word;
            } else {
                $others[] = $word;
            }
        }

        $distinct = array_unique(array_filter(
            array_map(fn ($w) => $this->normalize($w['text']), $header),
            fn ($t) => $t !== 'de'
        ));

        if (count($distinct) < self::MIN_HEADER_WORDS) {
            return null; // não reconhecemos o cabeçalho de um documento: ocultação não garantida
        }

        $source = match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
            default => false,
        };

        if (! $source) {
            return null;
        }

        $scale = min(1.0, self::MAX_SIDE / max($width, $height));
        $w = max(1, (int) round($width * $scale));
        $h = max(1, (int) round($height * $scale));

        $base = imagecreatetruecolor($w, $h);
        imagecopyresampled($base, $source, 0, 0, 0, 0, $w, $h, $width, $height);
        imagedestroy($source);

        $masked = imagecreatetruecolor($w, $h);
        imagecopy($masked, $base, 0, 0, 0, 0, $w, $h);

        // 1) Pixelar tudo em blocos grandes (irreversível).
        if (! imagefilter($masked, IMG_FILTER_PIXELATE, max(20, intdiv(max($w, $h), 22)), true)) {
            imagedestroy($base);
            imagedestroy($masked);

            return null;
        }

        // 2) Barras pretas sobre todo o texto detectado.
        $black = imagecolorallocate($masked, 0, 0, 0);

        foreach ($others as $word) {
            [$x1, $y1, $x2, $y2] = $this->rect($word['box'], $scale, $w, $h, 6);
            imagefilledrectangle($masked, $x1, $y1, $x2, $y2, $black);
        }

        // 3) Só o cabeçalho volta a ficar nítido.
        foreach ($header as $word) {
            [$x1, $y1, $x2, $y2] = $this->rect($word['box'], $scale, $w, $h, 3);
            imagecopy($masked, $base, $x1, $y1, $x1, $y1, $x2 - $x1 + 1, $y2 - $y1 + 1);
        }

        ob_start();
        $ok = imagejpeg($masked, null, 72); // JPEG novo: sem metadados EXIF/GPS da fotografia original
        $binary = (string) ob_get_clean();

        imagedestroy($base);
        imagedestroy($masked);

        return $ok && $binary !== '' ? $binary : null;
    }

    /** Palavras do OCR (com caixas) do reconhecimento que corresponde à fotografia actual. */
    private function readWords(Document $document, string $imageSha): ?array
    {
        $process = OcrProcess::query()
            ->where('document_id', $document->id)
            ->where('image_sha256', $imageSha)
            ->whereIn('status', ['aguarda_revisao', 'concluido', 'concluido_com_avisos'])
            ->latest('id')
            ->first();

        $words = $process?->result['words'] ?? null;

        if (! is_array($words) || count($words) < self::MIN_WORDS) {
            return null;
        }

        if (array_sum(array_column($words, 'confidence')) / count($words) < self::MIN_AVERAGE_CONFIDENCE) {
            return null;
        }

        return $words;
    }

    private function isHeaderWord(array $word, int $imageHeight): bool
    {
        [, $y, , $h] = $word['box'];

        return $word['confidence'] >= self::HEADER_MIN_CONFIDENCE
            && ($y + $h / 2) < self::HEADER_ZONE * $imageHeight
            && in_array($this->normalize($word['text']), self::HEADER_WORDS, true);
    }

    private function normalize(string $text): string
    {
        return Str::lower(Str::ascii(trim($text, " .,:;-")));
    }

    /** Caixa em coordenadas da imagem reduzida, com margem, dentro dos limites. @return array{0:int,1:int,2:int,3:int} */
    private function rect(array $box, float $scale, int $w, int $h, int $padding): array
    {
        return [
            max(0, (int) floor($box[0] * $scale) - $padding),
            max(0, (int) floor($box[1] * $scale) - $padding),
            min($w - 1, (int) ceil(($box[0] + $box[2]) * $scale) + $padding),
            min($h - 1, (int) ceil(($box[1] + $box[3]) * $scale) + $padding),
        ];
    }
}
