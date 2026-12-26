<?php

namespace App\Services\Ocr;

use RuntimeException;

/**
 * Roda uma cópia da fotografia (GD) para testar a orientação quando o tipo não é reconhecido.
 * Fotografias tiradas ao lado ou ao contrário são comuns e o OCR não as lê.
 * A cópia fica numa pasta temporária privada e é apagada logo a seguir.
 */
class ImageRotator
{
    public function available(): bool
    {
        return function_exists('imagerotate') && function_exists('imagecreatefromstring');
    }

    /** Caminho de uma cópia rodada (graus no sentido contrário ao dos ponteiros do relógio). */
    public function rotatedCopy(string $path, int $degrees): string
    {
        $data = @file_get_contents($path);
        $image = $data === false ? false : @imagecreatefromstring($data);

        if ($image === false) {
            throw new RuntimeException('Não foi possível abrir a imagem para a rodar.');
        }

        $rotated = imagerotate($image, $degrees, imagecolorallocate($image, 255, 255, 255));
        $dir = storage_path('app/private/ocr-tmp');

        if (! is_dir($dir)) {
            mkdir($dir, 0700, true);
        }

        $target = $dir.'/rot'.$degrees.'-'.bin2hex(random_bytes(8)).'.png';

        if ($rotated === false || ! imagepng($rotated, $target)) {
            throw new RuntimeException('Não foi possível guardar a imagem rodada.');
        }

        return $target;
    }
}
