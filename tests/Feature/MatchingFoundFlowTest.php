<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\DocumentType;
use App\Models\Municipality;
use App\Models\User;
use App\Services\Ocr\FakeOcrService;
use App\Services\Ocr\OcrServiceInterface;
use Database\Seeders\DocumentTypeSeeder;
use Database\Seeders\MunicipalitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Fluxo completo com a Fase 5C: o achado é submetido com fotografia e OCR, publica sozinho
 * (com imagem pública) e encontra o perdido que já existia.
 */
class MatchingFoundFlowTest extends TestCase
{
    use RefreshDatabase;

    private const NOME = 'Teresa Domingas Mukuaxi';

    private const NUMERO = '004872913LA042';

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

    private function png(): string
    {
        $img = imagecreatetruecolor(700, 700);
        imagefilledrectangle($img, 0, 0, 700, 700, imagecolorallocate($img, 255, 255, 255));
        $black = imagecolorallocate($img, 0, 0, 0);

        for ($x = 0; $x < 700; $x += 12) {
            imagefilledrectangle($img, $x, 0, $x + 5, 700, $black);
        }

        ob_start();
        imagepng($img);

        return (string) ob_get_clean();
    }

    public function test_achado_que_publica_sozinho_encontra_o_perdido_existente(): void
    {
        $typeId = DocumentType::where('slug', 'bilhete_identidade')->value('id');
        $viana = Municipality::where('name', 'Viana')->value('id');

        // 1. Perdido já publicado.
        $owner = User::factory()->create();
        Sanctum::actingAs($owner);
        $lostCode = $this->postJson('/api/v1/documents', ['kind' => 'lost', 'document_type_id' => $typeId])->json('data.document.code');
        $this->patchJson("/api/v1/documents/{$lostCode}", [
            'event_date' => now()->subDays(2)->toDateString(),
            'municipality_id' => $viana,
            'neighbourhood' => 'Zango',
            'fields' => ['nome' => self::NOME, 'numero' => self::NUMERO],
        ])->assertOk();
        $this->postJson("/api/v1/documents/{$lostCode}/submit", ['truthful' => true])->assertOk();

        // 2. Achado com fotografia e OCR, de outra pessoa.
        Sanctum::actingAs(User::factory()->create());
        $foundCode = $this->postJson('/api/v1/documents', ['kind' => 'found'])->json('data.document.code');
        $this->post("/api/v1/documents/{$foundCode}/image", [
            'image' => UploadedFile::fake()->createWithContent('bi.png', $this->png()),
        ], ['Accept' => 'application/json'])->assertCreated();
        $this->postJson("/api/v1/documents/{$foundCode}/ocr", ['consent' => true])->assertOk();
        $this->postJson("/api/v1/documents/{$foundCode}/ocr/accept", [
            'document_type_id' => $typeId,
            'fields' => ['nome' => self::NOME, 'numero' => self::NUMERO],
        ])->assertOk();
        $this->patchJson("/api/v1/documents/{$foundCode}", [
            'event_date' => now()->subDay()->toDateString(),
            'municipality_id' => $viana,
            'neighbourhood' => 'Zango',
        ])->assertOk();

        $this->postJson("/api/v1/documents/{$foundCode}/submit", ['truthful' => true])
            ->assertOk()
            ->assertJsonPath('data.document.status', 'com_correspondencia');

        $this->assertSame('com_correspondencia', Document::where('public_code', $lostCode)->first()->status->value);
        $this->assertSame(1, DB::table('document_matches')->count());

        // 3. O dono do perdido vê o achado pela vista pública, com a imagem já tapada e sem dados pessoais.
        Sanctum::actingAs($owner);
        $response = $this->getJson('/api/v1/me/matches')
            ->assertOk()
            ->assertJsonPath('data.items.0.classification', 'forte')
            ->assertJsonPath('data.items.0.found.code', $foundCode);

        $this->assertStringEndsWith("/api/v1/public/found/{$foundCode}/image", $response->json('data.items.0.found.public_image_url'));
        $this->assertStringNotContainsString('Mukuaxi', $response->getContent());
        $this->assertStringNotContainsString(self::NUMERO, $response->getContent());
    }
}
