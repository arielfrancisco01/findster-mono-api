<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\Municipality;
use App\Models\User;
use App\Support\BlindIndex;
use Database\Seeders\DocumentTypeSeeder;
use Database\Seeders\MunicipalitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Números duplicados, validação dos campos, datas, mudança de tipo e publicação sem validação. */
class DataRulesTest extends TestCase
{
    use RefreshDatabase;

    private const BI = '123456789LA012';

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

    private function alert(array $override = [], ?User $user = null)
    {
        Sanctum::actingAs($user ?? User::factory()->create());

        return $this->postJson('/api/v1/lost-alerts', $override + [
            'document_type_id' => $this->typeId(),
            'number' => self::BI,
            'name' => "Maria d'Almeida-Sá",
            'truthful' => true,
        ]);
    }

    private function found(string $number = self::BI, ?User $user = null)
    {
        Sanctum::actingAs($user ?? User::factory()->create());
        $code = $this->postJson('/api/v1/documents', ['kind' => 'found', 'document_type_id' => $this->typeId()])
            ->json('data.document.code');
        $this->post("/api/v1/documents/{$code}/image", [
            'image' => UploadedFile::fake()->image('d.jpg', 40, 40),
        ], ['Accept' => 'application/json'])->assertSuccessful();

        $patch = $this->patchJson("/api/v1/documents/{$code}", [
            'event_date' => now()->toDateString(),
            'municipality_id' => Municipality::value('id'),
            'neighbourhood' => 'Maianga',
            'fields' => ['nome' => 'Ana Bengui', 'numero' => $number],
        ]);

        return [$code, $patch];
    }

    public function test_dois_perdidos_nao_podem_ter_o_mesmo_numero(): void
    {
        $this->alert()->assertCreated();

        $this->alert()->assertUnprocessable()->assertJsonValidationErrors('fields.numero');
        $this->assertSame(1, Document::count());
    }

    public function test_dois_achados_nao_podem_ter_o_mesmo_numero(): void
    {
        config(['ocr.review_unrecognised_type' => false]);
        [$code] = $this->found();
        $this->postJson("/api/v1/documents/{$code}/submit", ['truthful' => true])->assertOk();

        [, $second] = $this->found();
        $second->assertUnprocessable()->assertJsonValidationErrors('fields.numero');
    }

    public function test_um_perdido_e_um_achado_de_pessoas_diferentes_continuam_a_corresponder(): void
    {
        config(['ocr.review_unrecognised_type' => false]);
        $this->alert()->assertCreated();
        [$code] = $this->found();

        $this->postJson("/api/v1/documents/{$code}/submit", ['truthful' => true])->assertOk();

        $this->assertDatabaseCount('document_matches', 1);
    }

    public function test_sem_validacao_o_achado_publica_mesmo_sem_imagem_publica(): void
    {
        config(['ocr.review_unrecognised_type' => false]);
        [$code] = $this->found();

        $this->postJson("/api/v1/documents/{$code}/submit", ['truthful' => true])
            ->assertOk()->assertJsonPath('data.document.status', 'publicado');
    }

    #[DataProvider('invalidFields')]
    public function test_campos_sem_significado_sao_recusados(string $field, string $value): void
    {
        $this->alert([$field => $value])->assertUnprocessable();
        $this->assertSame(0, Document::count());
    }

    public static function invalidFields(): array
    {
        return [
            'nome só com símbolos' => ['name', '...+='], 'nome curto' => ['name', 'Jo'], 'nome com números' => ['name', 'Ana 123'],
            'bairro' => ['neighbourhood', '.,'], 'referência' => ['landmark', '+++'], 'descrição' => ['description', '= = ='],
        ];
    }

    public function test_telefone_e_nome_do_perfil(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->patchJson('/api/v1/me', ['name' => '!!!', 'phone' => '12345'])
            ->assertUnprocessable()->assertJsonValidationErrors(['name', 'phone']);
        $this->patchJson('/api/v1/me', ['name' => 'Zé Lú', 'phone' => '+244 923 000 111'])->assertOk();
    }

    public function test_data_do_acontecimento_nao_pode_ser_futura(): void
    {
        $this->alert(['event_date' => now('Africa/Luanda')->addDay()->toDateString()])
            ->assertUnprocessable()->assertJsonValidationErrors('event_date');
        $this->alert(['event_date' => '1890-01-01'])->assertUnprocessable();
        $this->alert(['event_date' => now('Africa/Luanda')->toDateString()])->assertCreated();
    }

    public function test_administrador_altera_o_tipo_com_as_validacoes_do_novo_tipo(): void
    {
        config(['ocr.review_unrecognised_type' => false]);
        [$code] = $this->found();
        $this->postJson("/api/v1/documents/{$code}/submit", ['truthful' => true])->assertOk();
        Sanctum::actingAs(User::factory()->create(['role' => UserRole::Administrador]));
        $url = "/api/v1/admin/documents/{$code}/data";
        $passport = $this->typeId('passaporte');

        // O número do BI não serve para um passaporte.
        $this->patchJson($url, ['document_type_id' => $passport])
            ->assertUnprocessable()->assertJsonValidationErrors('fields.numero');

        $this->patchJson($url, ['document_type_id' => $passport, 'fields' => ['numero' => 'N1234567']])->assertOk();

        $document = Document::where('public_code', $code)->first();
        $this->assertSame($passport, $document->document_type_id);
        $this->assertSame(
            BlindIndex::forIdentifier($document->identifier()),
            $document->fields()->where('key', 'numero')->value('value_blind_index'),
        );
    }
}
