<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\DocumentImage;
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
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Sem o tipo reconhecido na fotografia, o achado é aceite mas só é publicado depois de validado. */
class OcrUnrecognisedTypeTest extends TestCase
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
        config(['ocr.review_unrecognised_type' => true]);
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

    /** Simula uma imagem pública segura, para isolar a regra do tipo. */
    private function publicImageAlwaysWorks(): void
    {
        $mock = $this->mock(PublicImageService::class);
        $mock->shouldReceive('generate')->andReturn(new DocumentImage);
        $mock->shouldReceive('discard');
    }

    private function statusAfterSubmit(string $code)
    {
        return $this->submit($code)->assertOk()->json('data.document.status');
    }

    public function test_tipo_reconhecido_publica_mesmo_com_nome_e_numero_manuais(): void
    {
        $this->publicImageAlwaysWorks();

        $this->assertSame('publicado', $this->statusAfterSubmit($this->draft(self::BI)));
    }

    public function test_registo_manual_sem_leitura_fica_em_verificacao(): void
    {
        $this->publicImageAlwaysWorks();

        $this->assertSame('em_verificacao', $this->statusAfterSubmit($this->draft(self::BI, null)));
    }

    public function test_tipo_nao_reconhecido_fica_em_verificacao(): void
    {
        $this->publicImageAlwaysWorks();

        $this->assertSame('em_verificacao', $this->statusAfterSubmit($this->draft(['uma fotografia qualquer'])));
    }

    public function test_tipo_diferente_do_reconhecido_fica_em_verificacao(): void
    {
        $this->publicImageAlwaysWorks();

        $this->assertSame('em_verificacao', $this->statusAfterSubmit($this->draft(self::BI, slug: 'passaporte')));
    }

    public function test_trocar_a_fotografia_obriga_a_validacao(): void
    {
        $this->publicImageAlwaysWorks();
        $code = $this->draft(self::BI);
        $this->post("/api/v1/documents/{$code}/image", [
            'image' => UploadedFile::fake()->image('outra.jpg', 40, 40),
        ], ['Accept' => 'application/json'])->assertSuccessful();

        $this->assertSame('em_verificacao', $this->statusAfterSubmit($code));
    }

    public function test_a_regra_pode_ser_desligada(): void
    {
        $this->publicImageAlwaysWorks();
        config(['ocr.review_unrecognised_type' => false]);

        $this->assertSame('publicado', $this->statusAfterSubmit($this->draft(['nada'], null)));
    }

    public function test_a_equipa_ve_que_o_tipo_nao_foi_reconhecido(): void
    {
        $code = $this->draft(['uma fotografia qualquer']);
        $this->submit($code)->assertOk();
        Sanctum::actingAs(User::factory()->create(['role' => UserRole::Administrador]));

        $this->getJson("/api/v1/admin/documents/{$code}")->assertOk()->assertJsonPath('data.type_recognised', false);
    }

    public function test_a_interface_sabe_que_a_regra_esta_activa(): void
    {
        $this->getJson('/api/v1/meta/document-types')->assertOk()->assertJsonPath('data.review_unrecognised_type', true);
    }
}
