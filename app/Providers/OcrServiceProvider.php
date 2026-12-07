<?php

namespace App\Providers;

use App\Services\Ocr\FakeOcrService;
use App\Services\Ocr\GoogleVisionOcrService;
use App\Services\Ocr\NullOcrService;
use App\Services\Ocr\OcrServiceInterface;
use App\Services\Ocr\TesseractOcrService;
use Illuminate\Support\ServiceProvider;

/**
 * Liga a interface OcrServiceInterface ao motor escolhido em OCR_DRIVER.
 * Trocar de motor = mudar uma linha do .env; o resto da aplicação não muda.
 */
class OcrServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(OcrServiceInterface::class, function () {
            return match (config('ocr.driver')) {
                'tesseract' => new TesseractOcrService,
                'google' => new GoogleVisionOcrService,
                'fake' => new FakeOcrService(config('ocr.drivers.fake.lines')),
                default => new NullOcrService,
            };
        });
    }
}
