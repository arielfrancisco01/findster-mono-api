<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\DocumentType;
use App\Models\Municipality;
use App\Models\User;
use App\Services\Ocr\FakeOcrService;
use App\Services\Ocr\OcrServiceInterface;
use App\Services\PublicImageService;
use Database\Seeders\DocumentTypeSeeder;
use Database\Seeders\MunicipalitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PublicImageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (! function_exists('imagecreatetruecolor') || ! function_exists('imagefilter')) {
            $this->markTestSkipped('A extensão GD não está activa no PHP (php.ini: extension=gd).');
        }

        $this->seed(MunicipalitySeeder::class);
        $this->seed(DocumentTypeSeeder::class);
        Storage::fake('local');

        $this->app->bind(OcrServiceInterface::class, fn () => new FakeOcrService([
            'REPÚBLICA DE ANGOLA', 'BILHETE DE IDENTIDADE',
            'NOME', 'TERESA DOMINGAS MUKUAXI',
            'N.º', '004872913LA042',
            'NASCIMENTO', '12/03/1991',
            'FILIAÇÃO', 'ALBERTO MUKUAXI E JOANA NDALA',
        ]));
    }

    /** PNG com riscas verticais de 6 px (alto contraste) para distinguir o que fica nítido do que é pixelado. */
    private function stripedPng(int $w = 700, int $h = 700): string
    {
        $img = imagecreatetruecolor($w, $h);
        $white = imagecolorallocate($img, 255, 255, 255);
        $black = imagecolorallocate($img, 0, 0, 0);
        imagefilledrectangle($img, 0, 0, $w, $h, $white);

        for ($x = 0; $x < $w; $x += 12) {
            imagefilledrectangle($img, $x, 0, $x + 5, $h, $black);
        }

        ob_start();
        imagepng($img);

        return (string) ob_get_clean();
    }

    private function word(string $text, int $x, int $y, int $w = 140, int $h = 30, float $c = 0.95): array
    {
        return ['text' => $text, 'confidence' => $c, 'box' => [$x, $y, $w, $h]];
    }

    private function luminance(string $jpeg, int $x, int $y): int
    {
        $image = imagecreatefromstring($jpeg);
        $rgb = imagecolorat($image, $x, $y);
        imagedestroy($image);

        return (int) ((($rgb >> 16) & 255) * 0.3 + (($rgb >> 8) & 255) * 0.59 + ($rgb & 255) * 0.11);
    }

    private function writeImage(string $png): string
    {
        $path = tempnam(sys_get_temp_dir(), 'img').'.png';
        file_put_contents($path, $png);

        return $path;
    }

    public function test_render_deixa_nitido_so_o_cabecalho_e_tapa_o_resto(): void
    {
        $path = $this->writeImage($this->stripedPng());

        $words = [
            $this->word('REPÚBLICA', 120, 40), $this->word('DE', 270, 40, 40), $this->word('ANGOLA', 320, 40),
            $this->word('BILHETE', 120, 90), $this->word('IDENTIDADE', 270, 90),
            $this->word('NOME', 60, 300), $this->word('TERESA', 60, 340), $this->word('MUKUAXI', 220, 340),
            $this->word('004872913LA042', 60, 420, 300),
        ];

        $jpeg = (new PublicImageService)->render($path, $words);
        @unlink($path);

        $this->assertNotNull($jpeg);

        // Cabeçalho: as riscas originais continuam nítidas (preto e branco alternados a cada 6 px).
        $black = $this->luminance($jpeg, 125, 55);   // dentro de "REPÚBLICA", sobre uma risca preta (x=120..125)
        $white = $this->luminance($jpeg, 131, 55);   // risca branca
        $this->assertGreaterThan(120, abs($white - $black));

        // Nome e número: barra preta.
        $this->assertLessThan(25, $this->luminance($jpeg, 100, 355));
        $this->assertLessThan(25, $this->luminance($jpeg, 200, 435));

        // Zona sem texto: pixelada, ou seja, as riscas desapareceram (valores quase iguais).
        $a = $this->luminance($jpeg, 500, 600);
        $b = $this->luminance($jpeg, 506, 600);
        $this->assertLessThan(40, abs($a - $b));
    }

    public function test_sem_cabecalho_reconhecido_nao_gera_imagem(): void
    {
        $path = $this->writeImage($this->stripedPng());

        $words = [
            $this->word('NOME', 60, 300), $this->word('TERESA', 60, 340), $this->word('MUKUAXI', 220, 340),
            $this->word('REPÚBLICA', 120, 40, 140, 30, 0.4), // confiança baixa: não conta como cabeçalho
        ];

        $this->assertNull((new PublicImageService)->render($path, $words));
        @unlink($path);
    }

    public function test_cabecalho_fora_da_metade_de_cima_nao_conta(): void
    {
        $path = $this->writeImage($this->stripedPng());

        // "ANGOLA" e "REPÚBLICA" na parte de baixo da imagem (por exemplo, no apelido de alguém).
        $words = [$this->word('REPÚBLICA', 120, 600), $this->word('ANGOLA', 320, 600)];

        $this->assertNull((new PublicImageService)->render($path, $words));
        @unlink($path);
    }

    public function test_achado_com_ocr_publica_sozinho_com_imagem_tapada(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $typeId = DocumentType::where('slug', 'bilhete_identidade')->value('id');

        $code = $this->postJson('/api/v1/documents', ['kind' => 'found'])->assertCreated()->json('data.document.code');

        $this->post("/api/v1/documents/{$code}/image", [
            'image' => UploadedFile::fake()->createWithContent('bi.png', $this->stripedPng()),
        ], ['Accept' => 'application/json'])->assertCreated();

        $this->postJson("/api/v1/documents/{$code}/ocr", ['consent' => true])->assertOk();

        $this->postJson("/api/v1/documents/{$code}/ocr/accept", [
            'document_type_id' => $typeId,
            'fields' => ['nome' => 'Teresa Domingas Mukuaxi', 'numero' => '004872913LA042'],
        ])->assertOk();

        $this->patchJson("/api/v1/documents/{$code}", [
            'event_date' => now()->subDay()->toDateString(),
            'municipality_id' => Municipality::where('name', 'Viana')->value('id'),
            'neighbourhood' => 'Zango',
        ])->assertOk();

        $this->postJson("/api/v1/documents/{$code}/submit", ['truthful' => true])
            ->assertOk()
            ->assertJsonPath('data.document.status', 'publicado');

        $this->assertDatabaseHas('document_images', ['variant' => 'public', 'mime' => 'image/jpeg']);
        $this->assertDatabaseHas('document_images', ['variant' => 'original']);

        // Área pública: URL da imagem derivada, sem autenticação.
        $this->app['auth']->forgetGuards();
        $response = $this->getJson('/api/v1/public/found')->assertOk();
        $url = $response->json('data.items.0.public_image_url');

        $this->assertStringEndsWith("/api/v1/public/found/{$code}/image", $url);
        $this->assertStringNotContainsString('Mukuaxi', $response->getContent());
        $this->assertStringNotContainsString('004872913LA042', $response->getContent());

        $this->get("/api/v1/public/found/{$code}/image")->assertOk()->assertHeader('Cache-Control');
    }

    public function test_sem_ocr_o_achado_fica_em_verificacao_sem_imagem_publica(): void
    {
        config(['ocr.review_unrecognised_type' => true]);

        Sanctum::actingAs(User::factory()->create());

        $code = $this->postJson('/api/v1/documents', ['kind' => 'found', 'document_type_id' => DocumentType::where('slug', 'bilhete_identidade')->value('id')])
            ->assertCreated()->json('data.document.code');

        $this->post("/api/v1/documents/{$code}/image", [
            'image' => UploadedFile::fake()->createWithContent('bi.png', $this->stripedPng()),
        ], ['Accept' => 'application/json'])->assertCreated();

        $this->patchJson("/api/v1/documents/{$code}", [
            'event_date' => now()->subDay()->toDateString(),
            'municipality_id' => Municipality::where('name', 'Viana')->value('id'),
            'neighbourhood' => 'Zango',
            'fields' => ['nome' => 'Ana Bengui', 'numero' => '005123456LA041'],
        ])->assertOk();

        $this->postJson("/api/v1/documents/{$code}/submit", ['truthful' => true])
            ->assertOk()
            ->assertJsonPath('data.document.status', 'em_verificacao');

        $this->assertDatabaseMissing('document_images', ['variant' => 'public']);
        $this->assertSame(1, Document::where('public_code', $code)->count());
    }

    public function test_imagem_publica_de_registo_nao_visivel_devolve_404(): void
    {
        $owner = User::factory()->create();
        $document = Document::create(['kind' => 'found', 'user_id' => $owner->id, 'status' => 'em_verificacao', 'public_code' => 'A-9001']);
        DB::table('document_images')->insert([
            'document_id' => $document->id, 'variant' => 'public', 'disk' => 'local', 'path' => 'x.jpg',
            'mime' => 'image/jpeg', 'size_bytes' => 1, 'sha256' => str_repeat('a', 64),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->getJson('/api/v1/public/found/A-9001/image')->assertNotFound();
    }
}
