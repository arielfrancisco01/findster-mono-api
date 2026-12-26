<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\DocumentType;
use App\Models\User;
use App\Services\Ocr\FakeOcrService;
use App\Services\Ocr\NullOcrService;
use App\Services\Ocr\OcrServiceInterface;
use Database\Seeders\DocumentTypeSeeder;
use Database\Seeders\MunicipalitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OcrTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();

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

    private function login(): User
    {
        Sanctum::actingAs($user = User::factory()->create());

        return $user;
    }

    /** Achado com fotografia, sem tipo definido (como no ecrã "Registar achado"). */
    private function foundWithImage(): string
    {
        $code = $this->postJson('/api/v1/documents', ['kind' => 'found'])->assertCreated()->json('data.document.code');

        $this->post("/api/v1/documents/{$code}/image", [
            'image' => UploadedFile::fake()->createWithContent('bi.png', base64_decode(self::PNG)),
        ], ['Accept' => 'application/json'])->assertCreated();

        return $code;
    }

    public function test_exige_consentimento_e_fotografia(): void
    {
        $this->login();
        $code = $this->postJson('/api/v1/documents', ['kind' => 'found'])->json('data.document.code');

        $this->postJson("/api/v1/documents/{$code}/ocr", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('consent');

        $this->postJson("/api/v1/documents/{$code}/ocr", ['consent' => true])
            ->assertStatus(409)
            ->assertJsonPath('message', 'Carregue a fotografia do documento antes de iniciar o reconhecimento.');
    }

    public function test_reconhecimento_sugere_tipo_e_campos_sem_os_confirmar(): void
    {
        $this->login();
        $code = $this->foundWithImage();

        $this->postJson("/api/v1/documents/{$code}/ocr", ['consent' => true])
            ->assertOk()
            ->assertJsonPath('data.process.status', 'aguarda_revisao')
            ->assertJsonPath('data.process.engine', 'fake')
            ->assertJsonPath('data.process.suggested_type.slug', 'bilhete_identidade')
            // Só os dados comuns à frente de todos os documentos: nome e número (a leitura tem mais, mas não interessa).
            ->assertJsonCount(2, 'data.process.suggestions')
            ->assertJsonPath('data.process.suggestions.0.key', 'nome')
            ->assertJsonPath('data.process.suggestions.0.value', 'Teresa Domingas Mukuaxi')
            ->assertJsonPath('data.process.suggestions.1.key', 'numero')
            ->assertJsonPath('data.process.suggestions.1.value', '004872913LA042');

        // A leitura automática não grava campos nem altera o estado do documento.
        $this->assertDatabaseCount('document_fields', 0);
        $this->assertSame('pendente', Document::where('public_code', $code)->first()->status->value);
        $this->assertDatabaseHas('activity_logs', ['action' => 'document.ocr_run']);
    }

    public function test_texto_lido_fica_cifrado_na_base_de_dados(): void
    {
        $this->login();
        $code = $this->foundWithImage();
        $this->postJson("/api/v1/documents/{$code}/ocr", ['consent' => true])->assertOk();

        $raw = DB::table('ocr_processes')->value('result');

        $this->assertStringNotContainsString('Mukuaxi', $raw);
        $this->assertStringNotContainsString('MUKUAXI', $raw);
    }

    public function test_utilizador_confirma_e_corrige_campos_com_a_origem_registada(): void
    {
        $this->login();
        $code = $this->foundWithImage();
        $typeId = DocumentType::where('slug', 'bilhete_identidade')->value('id');
        $this->postJson("/api/v1/documents/{$code}/ocr", ['consent' => true])->assertOk();

        $this->postJson("/api/v1/documents/{$code}/ocr/accept", [
            'document_type_id' => $typeId,
            'fields' => [
                'nome' => 'Teresa D. Mukuaxi',          // corrigido pelo utilizador
                'numero' => '004872913LA042',           // igual à leitura
            ],
        ])->assertOk()->assertJsonPath('data.document.type.slug', 'bilhete_identidade');

        $this->assertSame('manual', DB::table('document_fields')->where('key', 'nome')->value('source'));
        $this->assertSame('ocr', DB::table('document_fields')->where('key', 'numero')->value('source'));
        $this->assertEquals(0.95, DB::table('document_fields')->where('key', 'numero')->value('confidence'));
        $this->assertSame('concluido', DB::table('ocr_processes')->value('status'));

        // Uma segunda confirmação do mesmo resultado já não é possível.
        $this->postJson("/api/v1/documents/{$code}/ocr/accept", ['fields' => ['nome' => 'X Y']])->assertStatus(409);
    }

    public function test_confirmacao_valida_os_campos(): void
    {
        $this->login();
        $code = $this->foundWithImage();
        $typeId = DocumentType::where('slug', 'bilhete_identidade')->value('id');
        $this->postJson("/api/v1/documents/{$code}/ocr", ['consent' => true])->assertOk();

        // Campo que o tipo não tem.
        $this->postJson("/api/v1/documents/{$code}/ocr/accept", [
            'document_type_id' => $typeId,
            'fields' => ['inexistente' => 'x'],
        ])->assertUnprocessable()->assertJsonValidationErrors('fields.inexistente');

        // Número fora do formato do tipo.
        $this->postJson("/api/v1/documents/{$code}/ocr/accept", [
            'document_type_id' => $typeId,
            'fields' => ['nome' => 'Ana Bengui', 'numero' => '123'],
        ])->assertUnprocessable()->assertJsonValidationErrors('fields.numero');
    }

    public function test_resultado_de_fotografia_substituida_nao_pode_ser_confirmado(): void
    {
        $this->login();
        $code = $this->foundWithImage();
        $this->postJson("/api/v1/documents/{$code}/ocr", ['consent' => true])->assertOk();

        DB::table('document_images')->update(['sha256' => str_repeat('a', 64)]);

        $this->postJson("/api/v1/documents/{$code}/ocr/accept", [
            'document_type_id' => DocumentType::where('slug', 'bilhete_identidade')->value('id'),
            'fields' => ['nome' => 'Ana Bengui'],
        ])
            ->assertStatus(409)
            ->assertJsonPath('message', 'A fotografia foi alterada. Execute novamente o reconhecimento.');
    }

    public function test_sem_motor_configurado_o_registo_manual_continua_possivel(): void
    {
        $this->app->bind(OcrServiceInterface::class, fn () => new NullOcrService);
        $this->login();
        $code = $this->foundWithImage();

        $this->postJson("/api/v1/documents/{$code}/ocr", ['consent' => true])
            ->assertOk()
            ->assertJsonPath('data.process.status', 'falhado')
            ->assertJsonPath('data.process.suggestions', []);

        $this->patchJson("/api/v1/documents/{$code}", [
            'document_type_id' => DocumentType::where('slug', 'bilhete_identidade')->value('id'),
            'fields' => ['nome' => 'Ana Bengui'],
        ])->assertOk();
    }

    public function test_consultar_resultado_e_404_antes_de_existir(): void
    {
        $this->login();
        $code = $this->foundWithImage();

        $this->getJson("/api/v1/documents/{$code}/ocr")->assertNotFound();

        $this->postJson("/api/v1/documents/{$code}/ocr", ['consent' => true])->assertOk();
        $this->getJson("/api/v1/documents/{$code}/ocr")->assertOk()->assertJsonPath('data.process.status', 'aguarda_revisao');
    }

    public function test_outro_cidadao_nao_acede_ao_ocr(): void
    {
        $this->login();
        $code = $this->foundWithImage();
        $this->postJson("/api/v1/documents/{$code}/ocr", ['consent' => true])->assertOk();

        $this->login();

        $this->postJson("/api/v1/documents/{$code}/ocr", ['consent' => true])->assertForbidden();
        $this->getJson("/api/v1/documents/{$code}/ocr")->assertForbidden();
        $this->postJson("/api/v1/documents/{$code}/ocr/accept", ['fields' => ['nome' => 'X Y']])->assertForbidden();
    }

    public function test_registo_submetido_nao_pode_voltar_a_ser_lido(): void
    {
        $this->login();
        $code = $this->foundWithImage();
        Document::where('public_code', $code)->update(['status' => 'em_verificacao']);

        $this->postJson("/api/v1/documents/{$code}/ocr", ['consent' => true])->assertStatus(409);
    }
}
