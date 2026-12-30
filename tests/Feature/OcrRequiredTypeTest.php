<?php

namespace Tests\Feature;

use App\Models\DocumentType;
use App\Models\Municipality;
use App\Models\User;
use App\Services\Ocr\FakeOcrService;
use App\Services\Ocr\OcrServiceInterface;
use Database\Seeders\DocumentTypeSeeder;
use Database\Seeders\MunicipalitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Um achado só se submete se o tipo tiver sido reconhecido na fotografia; nome e número podem ser manuais. */
class OcrRequiredTypeTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    private const BI = ['REPÚBLICA DE ANGOLA', 'BILHETE DE IDENTIDADE', 'BILHETE DE IDENTIDADE N.º'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MunicipalitySeeder::class);
        $this->seed(DocumentTypeSeeder::class);
        Storage::fake('local');
        config(['ocr.require_type' => true]);
    }

    private function typeId(string $slug): int
    {
        return DocumentType::where('slug', $slug)->value('id');
    }

    /** Rascunho completo, com nome e número escritos à mão. */
    private function draft(array $lines, ?array $read = ['consent' => true], string $slug = 'bilhete_identidade'): string
    {
        $this->app->bind(OcrServiceInterface::class, fn () => new FakeOcrService($lines));
        Sanctum::actingAs(User::factory()->create());

        $code = $this->postJson('/api/v1/documents', ['kind' => 'found'])->assertCreated()->json('data.document.code');
        $this->post("/api/v1/documents/{$code}/image", [
            'image' => UploadedFile::fake()->createWithContent('doc.png', base64_decode(self::PNG)),
        ], ['Accept' => 'application/json'])->assertCreated();

        if ($read !== null) {
            $this->postJson("/api/v1/documents/{$code}/ocr", $read)->assertOk();
        }

        $this->patchJson("/api/v1/documents/{$code}", [
            'document_type_id' => $this->typeId($slug),
            'event_date' => now()->toDateString(),
            'municipality_id' => Municipality::value('id'),
            'neighbourhood' => 'Maianga',
        ])->assertOk();
        $this->patchJson("/api/v1/documents/{$code}", [
            'fields' => ['nome' => 'Maria Ana Souza', 'numero' => $slug === 'bilhete_identidade' ? '123456789LA012' : 'N1234567'],
        ])->assertOk();

        return $code;
    }

    private function submit(string $code)
    {
        return $this->postJson("/api/v1/documents/{$code}/submit", ['truthful' => true]);
    }

    public function test_tipo_reconhecido_aceita_nome_e_numero_manuais(): void
    {
        $this->submit($this->draft(self::BI))->assertOk();
    }

    public function test_sem_leitura_nao_submete(): void
    {
        $this->submit($this->draft(self::BI, null))->assertUnprocessable()->assertJsonValidationErrors('document_type_id');
    }

    public function test_tipo_nao_reconhecido_nao_submete(): void
    {
        $this->submit($this->draft(['uma fotografia qualquer']))->assertUnprocessable()->assertJsonValidationErrors('document_type_id');
    }

    public function test_tipo_diferente_do_reconhecido_nao_submete(): void
    {
        $this->submit($this->draft(self::BI, slug: 'passaporte'))->assertUnprocessable()->assertJsonValidationErrors('document_type_id');
    }

    public function test_trocar_a_fotografia_obriga_a_nova_leitura(): void
    {
        $code = $this->draft(self::BI);
        $this->post("/api/v1/documents/{$code}/image", [
            'image' => UploadedFile::fake()->image('outra.jpg', 40, 40),
        ], ['Accept' => 'application/json'])->assertSuccessful();

        $this->submit($code)->assertUnprocessable()->assertJsonValidationErrors('document_type_id');
    }

    public function test_a_regra_pode_ser_desligada(): void
    {
        config(['ocr.require_type' => false]);

        $this->submit($this->draft(['nada'], null))->assertOk();
    }

    public function test_a_interface_sabe_que_a_regra_esta_activa(): void
    {
        $this->getJson('/api/v1/meta/document-types')->assertOk()->assertJsonPath('data.require_recognised_type', true);
    }

    public function test_um_perdido_nao_precisa_de_leitura(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/lost-alerts', [
            'document_type_id' => $this->typeId('bilhete_identidade'),
            'number' => '123456789LA012',
            'name' => 'Maria Ana Souza',
            'truthful' => true,
        ])->assertSuccessful();
    }
}
