<?php

namespace Tests\Feature;

use App\Exceptions\OcrException;
use App\Services\Ocr\GoogleVisionOcrService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GoogleVisionTest extends TestCase
{
    private string $image;

    private ?string $credentials = null;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->image = tempnam(sys_get_temp_dir(), 'img');
        file_put_contents($this->image, 'conteudo-qualquer');

        config(['ocr.driver' => 'google', 'ocr.drivers.google.credentials' => null, 'ocr.drivers.google.key' => null]);
    }

    protected function tearDown(): void
    {
        @unlink($this->image);
        if ($this->credentials) {
            @unlink($this->credentials);
        }

        parent::tearDown();
    }

    private function word(string $text, int $x, int $y): array
    {
        return [
            'confidence' => 0.97,
            'boundingBox' => ['vertices' => [['x' => $x, 'y' => $y], ['x' => $x + 100, 'y' => $y], ['x' => $x + 100, 'y' => $y + 30], ['x' => $x, 'y' => $y + 30]]],
            'symbols' => array_map(fn ($c) => ['text' => $c], mb_str_split($text)),
        ];
    }

    private function visionResponse(): array
    {
        return ['responses' => [['fullTextAnnotation' => ['pages' => [['blocks' => [['paragraphs' => [['words' => [
            $this->word('NOME', 20, 20),
            $this->word('ANA', 20, 80),
        ]]]]]]]]]]];
    }

    private function credentialsFile(): string
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);

        if ($key === false) {
            $this->markTestSkipped('O OpenSSL deste PHP não consegue gerar chaves de teste.');
        }

        openssl_pkey_export($key, $pem);
        $this->credentials = tempnam(sys_get_temp_dir(), 'cred');
        file_put_contents($this->credentials, json_encode(['client_email' => 'teste@findster.iam.gserviceaccount.com', 'private_key' => $pem]));

        return $this->credentials;
    }

    public function test_conta_de_servico_obtem_token_e_reutiliza_em_cache(): void
    {
        config(['ocr.drivers.google.credentials' => $this->credentialsFile()]);

        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'tok-123', 'expires_in' => 3600]),
            'vision.googleapis.com/*' => Http::response($this->visionResponse()),
        ]);

        $service = new GoogleVisionOcrService;
        $first = $service->recognize($this->image);
        $service->recognize($this->image);

        $this->assertSame("NOME\nANA", $first->text);
        $this->assertSame('google', $first->engine);

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'vision.googleapis.com')
            && $r->hasHeader('Authorization', 'Bearer tok-123')
            && $r['requests'][0]['features'][0]['type'] === 'DOCUMENT_TEXT_DETECTION');

        // 1 pedido de token (em cache na 2.ª vez) + 2 pedidos ao Vision.
        Http::assertSentCount(3);
    }

    public function test_chave_de_api_e_enviada_em_cabecalho(): void
    {
        config(['ocr.drivers.google.key' => 'chave-abc']);
        Http::fake(['vision.googleapis.com/*' => Http::response($this->visionResponse())]);

        (new GoogleVisionOcrService)->recognize($this->image);

        Http::assertSent(fn (Request $r) => $r->hasHeader('X-Goog-Api-Key', 'chave-abc') && ! str_contains($r->url(), 'chave-abc'));
    }

    public function test_sem_credenciais_gera_excepcao(): void
    {
        Http::fake();

        $this->expectException(OcrException::class);

        (new GoogleVisionOcrService)->recognize($this->image);
    }

    public function test_credenciais_recusadas_geram_excepcao(): void
    {
        config(['ocr.drivers.google.credentials' => $this->credentialsFile()]);
        Http::fake(['oauth2.googleapis.com/*' => Http::response(['error' => 'invalid_grant'], 400)]);

        $this->expectException(OcrException::class);

        (new GoogleVisionOcrService)->recognize($this->image);
    }

    public function test_falha_do_servico_gera_excepcao(): void
    {
        config(['ocr.drivers.google.key' => 'chave-abc']);
        Http::fake(['vision.googleapis.com/*' => Http::response(['error' => ['code' => 403]], 403)]);

        $this->expectException(OcrException::class);

        (new GoogleVisionOcrService)->recognize($this->image);
    }
}
