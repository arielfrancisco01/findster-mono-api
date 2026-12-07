<?php

namespace App\Services\Ocr;

use App\Exceptions\OcrException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Google Cloud Vision (DOCUMENT_TEXT_DETECTION) por HTTPS. Não precisa de instalar nada no servidor.
 * ATENÇÃO: a imagem é enviada à Google. O utilizador tem de consentir antes (ver RunOcrRequest).
 */
class GoogleVisionOcrService implements OcrServiceInterface
{
    private const ENDPOINT = 'https://vision.googleapis.com/v1/images:annotate';

    public function name(): string
    {
        return 'google';
    }

    public function recognize(string $absolutePath): OcrResult
    {
        $cfg = config('ocr.drivers.google');

        if (blank($cfg['key'])) {
            throw new OcrException('O reconhecimento automático não está configurado.');
        }

        $start = hrtime(true);

        try {
            $response = Http::timeout($cfg['timeout'])
                ->acceptJson()
                ->withHeaders(['X-Goog-Api-Key' => $cfg['key']]) // cabeçalho: a chave não aparece em URLs nem logs
                ->post(self::ENDPOINT, ['requests' => [[
                    'image' => ['content' => base64_encode((string) file_get_contents($absolutePath))],
                    'features' => [['type' => 'DOCUMENT_TEXT_DETECTION']],
                    'imageContext' => ['languageHints' => ['pt']],
                ]]]);
        } catch (Throwable $e) {
            Log::warning('ocr.google_error', ['type' => $e::class]);
            throw new OcrException('Não foi possível contactar o serviço de reconhecimento. Tente novamente.');
        }

        if ($response->failed()) {
            Log::warning('ocr.google_failed', ['status' => $response->status()]);
            throw new OcrException('O serviço de reconhecimento não está disponível neste momento.');
        }

        $words = self::parseResponse($response->json() ?? []);

        return OcrResult::fromWords($this->name(), $words, (int) ((hrtime(true) - $start) / 1_000_000));
    }

    /** Extrai palavras, confiança e caixas da resposta da Google. */
    public static function parseResponse(array $json): array
    {
        $first = $json['responses'][0] ?? [];

        if (isset($first['error'])) {
            Log::warning('ocr.google_response_error', ['code' => $first['error']['code'] ?? null]);
            throw new OcrException('O serviço de reconhecimento recusou a imagem.');
        }

        $words = [];

        foreach ($first['fullTextAnnotation']['pages'] ?? [] as $page) {
            foreach ($page['blocks'] ?? [] as $block) {
                foreach ($block['paragraphs'] ?? [] as $paragraph) {
                    foreach ($paragraph['words'] ?? [] as $word) {
                        $text = implode('', array_map(fn ($s) => $s['text'] ?? '', $word['symbols'] ?? []));
                        $vertices = $word['boundingBox']['vertices'] ?? [];
                        $xs = array_map(fn ($v) => $v['x'] ?? 0, $vertices) ?: [0];
                        $ys = array_map(fn ($v) => $v['y'] ?? 0, $vertices) ?: [0];

                        $words[] = [
                            'text' => $text,
                            'confidence' => round((float) ($word['confidence'] ?? 0), 3),
                            'box' => [min($xs), min($ys), max($xs) - min($xs), max($ys) - min($ys)],
                        ];
                    }
                }
            }
        }

        return $words;
    }
}
