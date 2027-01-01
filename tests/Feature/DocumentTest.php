<?php

namespace Tests\Feature;

use App\Enums\DocumentStatus;
use App\Enums\UserRole;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\DocumentTypeField;
use App\Models\Municipality;
use App\Models\User;
use Database\Seeders\DocumentTypeSeeder;
use Database\Seeders\MunicipalitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DocumentTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MunicipalitySeeder::class);
        $this->seed(DocumentTypeSeeder::class);
        Storage::fake('local');
    }

    private function typeId(string $slug = 'bilhete_identidade'): int
    {
        return DocumentType::where('slug', $slug)->value('id');
    }

    private function login(array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        Sanctum::actingAs($user);

        return $user;
    }

    private function png(string $name = 'bi.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, base64_decode(self::PNG));
    }

    private function createDraft(string $kind = 'lost', bool $withType = true): string
    {
        $payload = ['kind' => $kind];
        if ($withType) {
            $payload['document_type_id'] = $this->typeId();
        }

        return $this->postJson('/api/v1/documents', $payload)->assertCreated()->json('data.document.code');
    }

    private function fill(string $code, array $override = []): void
    {
        $this->patchJson("/api/v1/documents/{$code}", array_merge([
            'event_date' => now()->subDays(3)->toDateString(),
            'municipality_id' => Municipality::where('name', 'Viana')->value('id'),
            'neighbourhood' => 'Zango',
            'landmark' => 'Junto ao mercado',
            'description' => 'Perdi ao descer do táxi',
            'fields' => ['nome' => 'Ana Bengui', 'numero' => '005123456LA041'],
        ], $override))->assertOk();
    }

    public function test_meta_devolve_tipos_com_campos_e_municipios(): void
    {
        $this->getJson('/api/v1/meta/document-types')
            ->assertOk()
            ->assertJsonCount(3, 'data.types')
            ->assertJsonPath('data.types.0.slug', 'bilhete_identidade')
            ->assertJsonPath('data.types.0.fields.0.key', 'nome')
            ->assertJsonPath('data.types.0.fields.0.required', true);

        $this->getJson('/api/v1/meta/municipalities')->assertOk()->assertJsonCount(10, 'data.municipalities');
    }

    public function test_criar_registo_exige_autenticacao(): void
    {
        $this->postJson('/api/v1/documents', ['kind' => 'lost'])->assertUnauthorized();
    }

    public function test_perdido_exige_tipo_e_achado_nao(): void
    {
        $this->login();

        $this->postJson('/api/v1/documents', ['kind' => 'lost'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('document_type_id');

        $code = $this->postJson('/api/v1/documents', ['kind' => 'found'])
            ->assertCreated()
            ->assertJsonPath('data.document.status', 'pendente')
            ->json('data.document.code');

        $this->assertMatchesRegularExpression('/^A-\d+$/', $code);
    }

    public function test_campos_sao_validados_e_guardados_cifrados(): void
    {
        $this->login();
        $code = $this->createDraft();

        $this->patchJson("/api/v1/documents/{$code}", ['fields' => ['inexistente' => 'x']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('fields.inexistente');

        // Um número de documento fora do formato do tipo é recusado.
        $this->patchJson("/api/v1/documents/{$code}", ['fields' => ['numero' => '123']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('fields.numero');

        // Os tipos só têm nome e número: dados como a filiação ou a data de nascimento já não existem.
        $this->patchJson("/api/v1/documents/{$code}", ['fields' => ['filiacao' => 'x', 'data_nascimento' => '1990-01-01']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fields.filiacao', 'fields.data_nascimento']);

        $this->patchJson("/api/v1/documents/{$code}", ['event_date' => now()->addDay()->toDateString()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('event_date');

        $this->fill($code);

        $stored = DB::table('document_fields')->where('key', 'nome')->value('value');
        $this->assertNotSame('Ana Bengui', $stored);

        $this->getJson("/api/v1/documents/{$code}")
            ->assertOk()
            ->assertJsonPath('data.document.fields.0.value', 'Ana Bengui')
            ->assertJsonPath('data.document.masked_name', 'A*** Ben***');
    }

    public function test_perdido_completo_e_publicado_sem_expor_dados_pessoais(): void
    {
        $this->login();
        $code = $this->createDraft();
        $this->fill($code);

        $this->postJson("/api/v1/documents/{$code}/submit", ['truthful' => true])
            ->assertOk()
            ->assertJsonPath('data.document.status', 'publicado');

        $response = $this->getJson('/api/v1/public/lost')
            ->assertOk()
            ->assertJsonPath('data.meta.total', 1)
            ->assertJsonPath('data.items.0.masked_name', 'A*** Ben***')
            ->assertJsonPath('data.items.0.neighbourhood', 'Zango');

        $body = $response->getContent();
        $this->assertStringNotContainsString('Bengui', $body);
        $this->assertStringNotContainsString('005123456LA041', $body);
        $response->assertJsonPath('data.items.0.description', 'Perdi ao descer do táxi'); // a descrição é pública

        $this->assertDatabaseHas('activity_logs', ['action' => 'document.submitted']);
    }

    public function test_submissao_exige_declaracao_e_dados_completos(): void
    {
        $this->login();
        $code = $this->createDraft();

        $this->postJson("/api/v1/documents/{$code}/submit", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('truthful');

        // Perdido: só o tipo, o nome e o número são obrigatórios (data e zona podem ser desconhecidas).
        $this->postJson("/api/v1/documents/{$code}/submit", ['truthful' => true])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fields.nome', 'fields.numero'])
            ->assertJsonMissingValidationErrors(['event_date', 'municipality_id', 'neighbourhood']);
    }

    public function test_achado_continua_a_exigir_data_e_zona(): void
    {
        $this->login();
        $code = $this->createDraft('found');

        $this->postJson("/api/v1/documents/{$code}/submit", ['truthful' => true])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['event_date', 'municipality_id', 'neighbourhood', 'fields.nome', 'fields.numero']);
    }

    public function test_achado_exige_fotografia_e_fica_em_verificacao(): void
    {
        config(['ocr.review_unrecognised_type' => true]);

        $this->login();
        $code = $this->createDraft('found');
        $this->fill($code);

        $this->postJson("/api/v1/documents/{$code}/submit", ['truthful' => true])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('image');

        $this->post("/api/v1/documents/{$code}/image", ['image' => $this->png()], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.document.has_image', true);

        $this->postJson("/api/v1/documents/{$code}/submit", ['truthful' => true])
            ->assertOk()
            ->assertJsonPath('data.document.status', 'em_verificacao');

        $this->getJson('/api/v1/public/found')->assertOk()->assertJsonPath('data.meta.total', 0);
    }

    public function test_achado_visivel_mostra_apenas_nome_mascarado(): void
    {
        $this->login();
        $code = $this->createDraft('found');
        $this->fill($code);

        Document::where('public_code', $code)->update(['status' => 'publicado', 'published_at' => now()]);

        $response = $this->getJson('/api/v1/public/found')
            ->assertOk()
            ->assertJsonPath('data.items.0.masked_name', 'A*** Ben***');

        $this->assertStringNotContainsString('005123456LA041', $response->getContent());
        $this->assertStringNotContainsString('Bengui', $response->getContent());

        $this->getJson("/api/v1/public/found/{$code}")
            ->assertOk()
            ->assertJsonPath('data.document.public_image_url', null);

        $this->getJson('/api/v1/public/found?q=zango')->assertJsonPath('data.meta.total', 1);
        $this->getJson('/api/v1/public/found?q=inexistente')->assertJsonPath('data.meta.total', 0);
    }

    public function test_registo_nao_visivel_devolve_404_na_area_publica(): void
    {
        $this->login();
        $code = $this->createDraft('found');

        $this->getJson("/api/v1/public/found/{$code}")->assertNotFound();
    }

    public function test_upload_rejeita_ficheiros_invalidos(): void
    {
        $this->login();
        $code = $this->createDraft('found');
        $headers = ['Accept' => 'application/json'];

        $this->post("/api/v1/documents/{$code}/image", [
            'image' => UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf'),
        ], $headers)->assertUnprocessable()->assertJsonValidationErrors('image');

        $this->post("/api/v1/documents/{$code}/image", [
            'image' => UploadedFile::fake()->create('grande.png', 9000, 'image/png'),
        ], $headers)->assertUnprocessable()->assertJsonValidationErrors('image');

        $this->post("/api/v1/documents/{$code}/image", [], $headers)
            ->assertUnprocessable()->assertJsonValidationErrors('image');
    }

    public function test_imagem_original_fica_em_armazenamento_privado_e_e_substituida(): void
    {
        $this->login();
        $code = $this->createDraft('found');
        $headers = ['Accept' => 'application/json'];

        $this->post("/api/v1/documents/{$code}/image", ['image' => $this->png('foto-original-titular.png')], $headers)->assertCreated();
        $first = DB::table('document_images')->value('path');
        Storage::disk('local')->assertExists($first);
        $this->assertStringNotContainsString('foto-original-titular', $first);

        $this->post("/api/v1/documents/{$code}/image", ['image' => $this->png('segunda-foto.png')], $headers)->assertCreated();
        $second = DB::table('document_images')->value('path');

        $this->assertNotSame($first, $second);
        Storage::disk('local')->assertMissing($first);
        Storage::disk('local')->assertExists($second);
        $this->assertSame(1, DB::table('document_images')->count());
    }

    public function test_dono_descarrega_a_imagem(): void
    {
        $this->login();
        $code = $this->createDraft('found');
        $this->post("/api/v1/documents/{$code}/image", ['image' => $this->png()], ['Accept' => 'application/json'])->assertCreated();

        $this->get("/api/v1/documents/{$code}/image")->assertOk();
    }

    public function test_imagem_sem_autenticacao_e_recusada(): void
    {
        $owner = User::factory()->create();
        $document = Document::create([
            'kind' => 'found', 'user_id' => $owner->id, 'status' => 'pendente', 'public_code' => 'A-9999',
        ]);

        $this->getJson("/api/v1/documents/{$document->public_code}/image")->assertUnauthorized();
    }

    public function test_outro_cidadao_nao_acede_ao_registo(): void
    {
        $this->login();
        $code = $this->createDraft('found');
        $this->post("/api/v1/documents/{$code}/image", ['image' => $this->png()], ['Accept' => 'application/json']);

        $this->login();

        $this->getJson("/api/v1/documents/{$code}")->assertForbidden();
        $this->patchJson("/api/v1/documents/{$code}", ['neighbourhood' => 'X'])->assertForbidden();
        $this->postJson("/api/v1/documents/{$code}/submit", ['truthful' => true])->assertForbidden();
        $this->getJson("/api/v1/documents/{$code}/image")->assertForbidden();
        $this->deleteJson("/api/v1/documents/{$code}")->assertForbidden();
    }

    public function test_equipa_acede_a_imagem_conforme_a_permissao(): void
    {
        $this->login();
        $code = $this->createDraft('found');
        $this->post("/api/v1/documents/{$code}/image", ['image' => $this->png()], ['Accept' => 'application/json']);

        $this->login(['role' => UserRole::Operador, 'permissions' => []]);
        $this->getJson("/api/v1/documents/{$code}/image")->assertForbidden();
        $this->getJson("/api/v1/documents/{$code}")->assertOk();

        $this->login(['role' => UserRole::Operador, 'permissions' => ['analisar_documentos']]);
        $this->get("/api/v1/documents/{$code}/image")->assertOk();

        $this->login(['role' => UserRole::Administrador]);
        $this->get("/api/v1/documents/{$code}/image")->assertOk();

        $this->assertDatabaseHas('activity_logs', ['action' => 'document.image_viewed']);
    }

    public function test_registo_submetido_ja_nao_pode_ser_alterado(): void
    {
        $this->login();
        $code = $this->createDraft();
        $this->fill($code);
        $this->postJson("/api/v1/documents/{$code}/submit", ['truthful' => true])->assertOk();

        $this->patchJson("/api/v1/documents/{$code}", ['neighbourhood' => 'Outro'])
            ->assertStatus(409)
            ->assertJsonPath('message', 'Este registo já foi submetido e não pode ser alterado.');

        $this->deleteJson("/api/v1/documents/{$code}")->assertStatus(409);
        $this->postJson("/api/v1/documents/{$code}/submit", ['truthful' => true])->assertStatus(409);
    }

    public function test_listar_apenas_os_proprios_registos(): void
    {
        $this->login();
        $this->createDraft();
        $this->createDraft('found');

        $this->login();
        $this->createDraft();

        $this->getJson('/api/v1/me/documents')->assertOk()->assertJsonPath('data.meta.total', 1);
        $this->getJson('/api/v1/me/documents?kind=found')->assertJsonPath('data.meta.total', 0);
    }

    public function test_eliminar_rascunho_remove_a_imagem(): void
    {
        $this->login();
        $code = $this->createDraft('found');
        $this->post("/api/v1/documents/{$code}/image", ['image' => $this->png()], ['Accept' => 'application/json']);
        $path = DB::table('document_images')->value('path');

        $this->deleteJson("/api/v1/documents/{$code}")->assertOk();

        $this->assertDatabaseCount('documents', 0);
        $this->assertDatabaseCount('document_images', 0);
        Storage::disk('local')->assertMissing($path);
    }

    public function test_mudar_de_tipo_remove_campos_que_ja_nao_existem(): void
    {
        $this->login();
        $code = $this->createDraft();

        // Campo que só existe no tipo de origem (criado aqui, porque os tipos só têm nome e número).
        DocumentTypeField::forceCreate([
            'document_type_id' => $this->typeId('bilhete_identidade'), 'key' => 'filiacao', 'label' => 'Filiação',
            'kind' => 'text', 'sort_order' => 9,
        ]);
        $this->patchJson("/api/v1/documents/{$code}", ['fields' => ['nome' => 'Ana Bengui', 'filiacao' => 'Pai e Mãe']])->assertOk();

        $this->patchJson("/api/v1/documents/{$code}", ['document_type_id' => $this->typeId('passaporte')])->assertOk();

        $this->assertDatabaseHas('document_fields', ['key' => 'nome']);
        $this->assertDatabaseMissing('document_fields', ['key' => 'filiacao']);
    }

    public function test_descricao_e_publica_quando_nao_tem_dados_pessoais(): void
    {
        $this->login();
        $code = $this->createDraft();
        $this->fill($code, ['description' => 'Documento dentro de uma carteira vermelha']);
        $this->postJson("/api/v1/documents/{$code}/submit", ['truthful' => true])->assertOk();

        $this->getJson('/api/v1/public/lost')
            ->assertOk()
            ->assertJsonPath('data.items.0.description', 'Documento dentro de uma carteira vermelha');
    }

    public function test_descricao_com_dados_pessoais_impede_a_submissao(): void
    {
        $this->login();
        $code = $this->createDraft();

        foreach (['Carteira da Ana Bengui', 'O número é 005123456LA041', 'Ligar para 923 111 222'] as $description) {
            $this->fill($code, ['description' => $description]);

            $this->postJson("/api/v1/documents/{$code}/submit", ['truthful' => true])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('description');
        }

        $this->assertSame(DocumentStatus::Pendente, Document::where('public_code', $code)->value('status'));
    }
}
