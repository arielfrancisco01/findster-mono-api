<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\DocumentType;
use App\Models\DocumentTypeQuestion;
use App\Models\Municipality;
use App\Models\User;
use App\Services\DocumentService;
use App\Support\DocumentNumber;
use Database\Seeders\DocumentTypeSeeder;
use Database\Seeders\MunicipalitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Formato do número por tipo, «Procurar o meu documento» (número exacto) e «avisar-me se aparecer». */
class NumberSearchTest extends TestCase
{
    use RefreshDatabase;

    // Números inventados (nunca de pessoas reais).
    private const BI = '123456789LA012';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MunicipalitySeeder::class);
        $this->seed(DocumentTypeSeeder::class);
    }

    private function type(string $slug = 'bilhete_identidade'): DocumentType
    {
        return DocumentType::with('fields')->where('slug', $slug)->firstOrFail();
    }

    private function user(): User
    {
        return User::factory()->create();
    }

    /** Achado já publicado (a publicação automática depende da imagem pública; aqui força-se o estado). */
    private function publishedFound(User $finder, string $number = self::BI, string $name = 'Ana Bengui', string $slug = 'bilhete_identidade'): string
    {
        Sanctum::actingAs($finder);
        $code = $this->postJson('/api/v1/documents', ['kind' => 'found', 'document_type_id' => $this->type($slug)->id])
            ->assertCreated()->json('data.document.code');

        $this->patchJson("/api/v1/documents/{$code}", [
            'event_date' => now()->subDays(2)->toDateString(),
            'municipality_id' => Municipality::where('name', 'Viana')->value('id'),
            'neighbourhood' => 'Zango',
            'fields' => ['nome' => $name, 'numero' => $number],
        ])->assertOk();

        Document::where('public_code', $code)->update(['status' => 'publicado', 'published_at' => now()]);

        return $code;
    }

    private function search(string $number, string $slug = 'bilhete_identidade')
    {
        return $this->postJson('/api/v1/found/search', ['document_type_id' => $this->type($slug)->id, 'number' => $number]);
    }

    private function alert(array $override = [], string $slug = 'bilhete_identidade')
    {
        return $this->postJson('/api/v1/lost-alerts', array_merge([
            'document_type_id' => $this->type($slug)->id,
            'number' => self::BI,
            'name' => 'Ana Bengui',
            'truthful' => true,
        ], $override));
    }

    // ----- Formato do número por tipo -----

    public static function numerosValidos(): array
    {
        return [
            'BI' => ['bilhete_identidade', '123456789LA012', '123456789LA012'],
            'BI em minúsculas e com espaços' => ['bilhete_identidade', '123456789 la 012', '123456789LA012'],
            'passaporte actual (2 letras)' => ['passaporte', 'AB1234567', 'AB1234567'],
            'passaporte anterior (1 letra)' => ['passaporte', 'a1234567', 'A1234567'],
            'carta com hífen' => ['carta_conducao', 'LD-123143', 'LD-123143'],
            'carta sem hífen (fica com hífen)' => ['carta_conducao', 'ld 123143', 'LD-123143'],
            'carta com 3 letras' => ['carta_conducao', 'LDA-123143', 'LDA-123143'],
            'carta outra série' => ['carta_conducao', 'UE123456', 'UE-123456'],
            'carta com 5 algarismos' => ['carta_conducao', 'BG-12345', 'BG-12345'],
        ];
    }

    #[DataProvider('numerosValidos')]
    public function test_numeros_validos_ficam_na_forma_canonica(string $slug, string $input, string $expected): void
    {
        $this->assertSame($expected, DocumentNumber::canonical($this->type($slug), $input));
    }

    public static function numerosInvalidos(): array
    {
        return [
            'BI curto' => ['bilhete_identidade', '12345678LA012'],
            'BI sem letras' => ['bilhete_identidade', '12345678901234'],
            'BI com letras no sítio errado' => ['bilhete_identidade', 'LA123456789012'],
            'BI com 3 letras' => ['bilhete_identidade', '123456789LAB12'],
            'passaporte com 3 letras' => ['passaporte', 'ABC1234567'],
            'passaporte com 6 algarismos' => ['passaporte', 'AB123456'],
            'passaporte só algarismos' => ['passaporte', '1234567'],
            'carta com 1 letra' => ['carta_conducao', 'L-123456'],
            'carta com 4 letras' => ['carta_conducao', 'LDAB-123456'],
            'carta com 4 algarismos' => ['carta_conducao', 'LD-1234'],
            'carta só algarismos' => ['carta_conducao', '123456'],
            'vazio' => ['bilhete_identidade', '   '],
        ];
    }

    #[DataProvider('numerosInvalidos')]
    public function test_numeros_invalidos_sao_recusados(string $slug, string $input): void
    {
        $this->assertNull(DocumentNumber::canonical($this->type($slug), $input));
    }

    public function test_numero_invalido_ao_gravar_da_erro_com_exemplo_e_valido_fica_canonico(): void
    {
        Sanctum::actingAs($this->user());
        $code = $this->postJson('/api/v1/documents', ['kind' => 'lost', 'document_type_id' => $this->type('carta_conducao')->id])
            ->assertCreated()->json('data.document.code');

        $this->patchJson("/api/v1/documents/{$code}", ['fields' => ['numero' => '123456']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('fields.numero');

        $message = $this->patchJson("/api/v1/documents/{$code}", ['fields' => ['numero' => 'AB']])->json('errors')
            ?? $this->patchJson("/api/v1/documents/{$code}", ['fields' => ['numero' => 'AB']])->json();
        $this->assertStringContainsString('LD-123143', json_encode($message, JSON_UNESCAPED_UNICODE));

        $this->patchJson("/api/v1/documents/{$code}", ['fields' => ['numero' => 'ld 123143']])->assertOk();
        $this->assertSame('LD-123143', Document::where('public_code', $code)->first()->fields->firstWhere('key', 'numero')->value);
    }

    public function test_meta_devolve_o_exemplo_e_o_formato_de_cada_tipo(): void
    {
        $types = collect($this->getJson('/api/v1/meta/document-types')->assertOk()->json('data.types'))->keyBy('slug');

        $this->assertSame(['bilhete_identidade', 'passaporte', 'carta_conducao'], $types->keys()->all());
        $this->assertSame('123456789LA012', $types['bilhete_identidade']['number_format']['example']);
        $this->assertSame('AB1234567', $types['passaporte']['number_format']['example']);
        $this->assertSame('LD-123143', $types['carta_conducao']['number_format']['example']);
        $this->assertTrue($types['carta_conducao']['number_format']['hyphen']);
        $this->assertNotEmpty($types['bilhete_identidade']['number_format']['pattern']);
    }

    public function test_tipos_nao_suportados_ficam_inactivos(): void
    {
        $this->assertSame(
            ['bilhete_identidade', 'carta_conducao', 'passaporte'],
            DocumentType::where('is_active', true)->orderBy('slug')->pluck('slug')->all()
        );

        Sanctum::actingAs($this->user());
        $this->postJson('/api/v1/documents', ['kind' => 'lost', 'document_type_id' => $this->type('cartao_eleitor')->id])
            ->assertUnprocessable();
    }

    // ----- Procurar o meu documento -----

    public function test_pesquisa_exige_autenticacao(): void
    {
        $this->postJson('/api/v1/found/search', ['document_type_id' => 1, 'number' => self::BI])->assertUnauthorized();
    }

    public function test_pesquisa_valida_o_formato_do_numero_pelo_tipo(): void
    {
        Sanctum::actingAs($this->user());

        $this->search('123')->assertUnprocessable()->assertJsonValidationErrors('number');
        $this->search('AB1234567')->assertUnprocessable(); // formato de passaporte num BI
        $this->postJson('/api/v1/found/search', ['number' => self::BI])->assertUnprocessable()->assertJsonValidationErrors('document_type_id');
    }

    public function test_pesquisa_encontra_pelo_numero_exacto_e_so_mostra_a_vista_publica(): void
    {
        $found = $this->publishedFound($this->user());

        Sanctum::actingAs($this->user());
        $response = $this->search('123456789 la-012')
            ->assertOk()
            ->assertJsonPath('data.results.0.code', $found)
            ->assertJsonPath('data.results.0.masked_name', 'A*** Ben***')
            ->assertJsonPath('data.results.0.my_request_code', null)
            ->assertJsonPath('data.alert_code', null);

        $body = $response->getContent();
        $this->assertStringNotContainsString('Bengui', $body);
        $this->assertStringNotContainsString(self::BI, $body);
        $this->assertStringNotContainsString('score', $body);
    }

    public function test_pesquisa_so_aceita_o_numero_exacto(): void
    {
        $this->publishedFound($this->user());

        Sanctum::actingAs($this->user());
        $this->search('123456789LA013')->assertOk()->assertJsonCount(0, 'data.results');
        $this->search('123456788LA012')->assertOk()->assertJsonCount(0, 'data.results');
    }

    public function test_pesquisa_nao_mostra_o_proprio_achado_nem_achados_indisponiveis(): void
    {
        $finder = $this->user();
        $found = $this->publishedFound($finder);

        // Quem achou o documento não o vê nos seus resultados.
        $this->search(self::BI)->assertOk()->assertJsonCount(0, 'data.results');

        Sanctum::actingAs($this->user());
        $this->search(self::BI)->assertOk()->assertJsonCount(1, 'data.results');

        foreach (['em_verificacao', 'em_recuperacao', 'devolvido', 'rejeitado'] as $status) {
            Document::where('public_code', $found)->update(['status' => $status]);
            $this->search(self::BI)->assertOk()->assertJsonCount(0, 'data.results');
        }
    }

    public function test_pesquisa_nao_guarda_o_numero_so_a_contagem(): void
    {
        $this->publishedFound($this->user());

        Sanctum::actingAs($this->user());
        $this->search(self::BI)->assertOk();

        $log = DB::table('activity_logs')->where('action', 'search.number')->first();
        $this->assertNotNull($log);
        $this->assertSame(['results' => 1], json_decode($log->properties, true));
        $this->assertStringNotContainsString(self::BI, json_encode(DB::table('activity_logs')->get()));
    }

    public function test_pesquisa_tem_limite_por_conta(): void
    {
        Sanctum::actingAs($this->user());

        foreach (range(1, 20) as $i) {
            $this->search(self::BI)->assertOk();
        }

        $this->search(self::BI)->assertStatus(429);

        // O limite é por conta: outro utilizador não é afectado.
        Sanctum::actingAs($this->user());
        $this->search(self::BI)->assertOk();
    }

    public function test_pesquisa_indica_pedido_em_curso_e_aviso_existente(): void
    {
        $found = $this->publishedFound($this->user());

        $claimant = $this->user();
        Sanctum::actingAs($claimant);

        $answers = DocumentTypeQuestion::where('document_type_id', $this->type()->id)->where('is_active', true)->pluck('id')
            ->map(fn ($id) => ['question_id' => $id, 'answer' => 'Resposta'])->all();
        $request = $this->postJson('/api/v1/recovery-requests', ['found_code' => $found, 'answers' => $answers])
            ->assertCreated()->json('data.request.code');

        $alert = $this->alert()->assertCreated()->json('data.document.code');

        $this->search(self::BI)->assertOk()
            ->assertJsonPath('data.results.0.my_request_code', $request)
            ->assertJsonPath('data.alert_code', $alert);
    }

    // ----- Avisar-me se aparecer -----

    public function test_aviso_so_com_tipo_numero_e_nome_regista_e_publica(): void
    {
        $owner = $this->user();
        Sanctum::actingAs($owner);

        $response = $this->alert()->assertCreated()
            ->assertJsonPath('data.document.status', 'publicado')
            ->assertJsonPath('data.document.kind', 'lost')
            ->assertJsonPath('data.has_match', false);

        $document = Document::where('public_code', $response->json('data.document.code'))->first();
        $this->assertNull($document->event_date);
        $this->assertNull($document->municipality_id);
        $this->assertSame(self::BI, $document->fields->firstWhere('key', 'numero')->value);
        $this->assertNotNull(DB::table('document_fields')->where('key', 'numero')->value('value_blind_index'));
    }

    public function test_aviso_exige_tipo_numero_nome_e_declaracao(): void
    {
        Sanctum::actingAs($this->user());

        $this->postJson('/api/v1/lost-alerts', [])->assertUnprocessable()
            ->assertJsonValidationErrors(['document_type_id', 'number', 'name', 'truthful']);

        $this->alert(['number' => 'invalido'])->assertUnprocessable()->assertJsonValidationErrors('number');
        $this->alert(['truthful' => false])->assertUnprocessable()->assertJsonValidationErrors('truthful');
        $this->alert(['document_type_id' => $this->type('outro')->id])->assertUnprocessable()->assertJsonValidationErrors('document_type_id');

        $this->assertSame(0, Document::where('kind', 'lost')->count());
    }

    public function test_aviso_aceita_data_e_zona_opcionais(): void
    {
        Sanctum::actingAs($this->user());

        $this->alert([
            'event_date' => now()->subDays(10)->toDateString(),
            'municipality_id' => Municipality::where('name', 'Viana')->value('id'),
            'neighbourhood' => 'Zango',
        ])->assertCreated();

        $this->alert(['number' => '987654321BE001', 'event_date' => now()->addDay()->toDateString()])
            ->assertUnprocessable()->assertJsonValidationErrors('event_date');
    }

    public function test_aviso_duplicado_para_o_mesmo_documento_e_recusado(): void
    {
        Sanctum::actingAs($this->user());

        $this->alert()->assertCreated();
        $this->alert(['number' => '123456789 la 012'])->assertStatus(409);
        $this->assertSame(1, Document::where('kind', 'lost')->count());
    }

    public function test_aviso_com_descricao_com_dados_pessoais_nao_deixa_rascunhos(): void
    {
        Sanctum::actingAs($this->user());

        $this->alert(['description' => 'O número é '.self::BI])
            ->assertUnprocessable()->assertJsonValidationErrors('description');

        $this->assertSame(0, Document::where('kind', 'lost')->count());
    }

    public function test_aviso_corresponde_com_achado_existente_e_com_achado_posterior(): void
    {
        $finder = $this->user();
        $found = $this->publishedFound($finder);

        // 1. Já existe o achado: o aviso encontra-o logo.
        $owner = $this->user();
        Sanctum::actingAs($owner);
        $this->alert()->assertCreated()->assertJsonPath('data.has_match', true)
            ->assertJsonPath('data.document.status', 'com_correspondencia');
        $this->getJson('/api/v1/me/matches')->assertJsonPath('data.items.0.found.code', $found);

        // 2. O achado só aparece depois do aviso.
        $other = $this->user();
        Sanctum::actingAs($other);
        $this->alert(['number' => '555555555HU777'])->assertCreated()->assertJsonPath('data.has_match', false);

        $later = $this->publishedFound($this->user(), '555555555HU777', 'Ana Bengui');
        app(DocumentService::class)->findMatches(Document::where('public_code', $later)->first());

        Sanctum::actingAs($other);
        $this->getJson('/api/v1/me/matches')
            ->assertJsonPath('data.meta.total', 1)
            ->assertJsonPath('data.items.0.found.code', $later);
    }

    public function test_aviso_tem_limite_por_conta(): void
    {
        Sanctum::actingAs($this->user());

        foreach (range(1, 10) as $i) {
            $this->postJson('/api/v1/lost-alerts', [])->assertUnprocessable();
        }

        $this->postJson('/api/v1/lost-alerts', [])->assertStatus(429);
    }
}
