<?php

namespace Tests\Feature;

use App\Events\DocumentMatched;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\Municipality;
use App\Models\User;
use App\Services\DocumentService;
use App\Services\Matching\MatchingService;
use App\Support\BlindIndex;
use Database\Seeders\DocumentTypeSeeder;
use Database\Seeders\MunicipalitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

class MatchingTest extends TestCase
{
    use RefreshDatabase;

    private const NUMERO = '005123456LA041';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MunicipalitySeeder::class);
        $this->seed(DocumentTypeSeeder::class);
    }

    private function typeId(string $slug): int
    {
        return DocumentType::where('slug', $slug)->value('id');
    }

    private function user(): User
    {
        return User::factory()->create();
    }

    private function createDraft(string $kind, string $slug = 'bilhete_identidade'): string
    {
        return $this->postJson('/api/v1/documents', [
            'kind' => $kind,
            'document_type_id' => $this->typeId($slug),
        ])->assertCreated()->json('data.document.code');
    }

    private function fill(string $code, array $fields = ['nome' => 'Ana Bengui', 'numero' => self::NUMERO], array $override = []): void
    {
        $this->patchJson("/api/v1/documents/{$code}", array_merge([
            'event_date' => now()->subDays(3)->toDateString(),
            'municipality_id' => Municipality::where('name', 'Viana')->value('id'),
            'neighbourhood' => 'Zango',
            'landmark' => 'Junto ao mercado',
            'description' => 'Perdi ao descer do táxi',
            'fields' => $fields,
        ], $override))->assertOk();
    }

    /** Achado já publicado (a publicação do achado chega com a Fase 5C/8; aqui força-se o estado). */
    private function publishedFound(User $finder, array $fields = ['nome' => 'Ana Bengui', 'numero' => self::NUMERO], string $slug = 'bilhete_identidade'): string
    {
        Sanctum::actingAs($finder);
        $code = $this->createDraft('found', $slug);
        $this->fill($code, $fields);
        Document::where('public_code', $code)->update(['status' => 'publicado', 'published_at' => now()]);

        return $code;
    }

    private function submittedLost(User $owner, array $fields = ['nome' => 'Ana Bengui', 'numero' => self::NUMERO], string $slug = 'bilhete_identidade'): string
    {
        Sanctum::actingAs($owner);
        $code = $this->createDraft('lost', $slug);
        $this->fill($code, $fields);
        $this->postJson("/api/v1/documents/{$code}/submit", ['truthful' => true])->assertOk();

        return $code;
    }

    private function statusOf(string $code): string
    {
        return Document::where('public_code', $code)->firstOrFail()->status->value;
    }

    public function test_numero_e_nome_iguais_geram_correspondencia_forte_e_actualizam_estados(): void
    {
        Event::fake([DocumentMatched::class]);

        $finder = $this->user();
        $owner = $this->user();
        $foundCode = $this->publishedFound($finder);
        $lostCode = $this->submittedLost($owner);

        $this->assertSame('com_correspondencia', $this->statusOf($lostCode));
        $this->assertSame('com_correspondencia', $this->statusOf($foundCode));
        Event::assertDispatchedTimes(DocumentMatched::class, 1);

        $response = $this->getJson('/api/v1/me/matches')
            ->assertOk()
            ->assertJsonPath('data.meta.total', 1)
            ->assertJsonPath('data.items.0.classification', 'forte')
            ->assertJsonPath('data.items.0.status', 'ativa')
            ->assertJsonPath('data.items.0.lost_document_code', $lostCode)
            ->assertJsonPath('data.items.0.found.code', $foundCode)
            ->assertJsonPath('data.items.0.found.masked_name', 'A*** Ben***');

        // Nada de dados pessoais, pontuação nem sinais: a resposta não pode servir de oráculo.
        $body = $response->getContent();
        $this->assertStringNotContainsString('Bengui', $body);
        $this->assertStringNotContainsString(self::NUMERO, $body);
        $this->assertStringNotContainsString('score', $body);
        $this->assertStringNotContainsString('breakdown', $body);

        // Quem encontrou o documento não vê quem o perdeu.
        Sanctum::actingAs($finder);
        $this->getJson('/api/v1/me/matches')->assertOk()->assertJsonPath('data.meta.total', 0);
    }

    public function test_indice_cego_guarda_hash_e_nao_o_numero(): void
    {
        Sanctum::actingAs($this->user());
        $code = $this->createDraft('lost');
        $this->fill($code);

        $hash = DB::table('document_fields')->where('key', 'numero')->value('value_blind_index');

        $this->assertSame(BlindIndex::hash(self::NUMERO), $hash);
        $this->assertSame(64, strlen($hash));
        $this->assertStringNotContainsString(self::NUMERO, $hash);
        $this->assertNull(DB::table('document_fields')->where('key', 'nome')->value('value_blind_index'));

        // Formatos diferentes do mesmo número dão o mesmo índice.
        $this->patchJson("/api/v1/documents/{$code}", ['fields' => ['numero' => '005123456 la-041']])->assertOk();
        $this->assertSame($hash, DB::table('document_fields')->where('key', 'numero')->value('value_blind_index'));

        // Outro número, outro índice; sem número, sem índice.
        $this->patchJson("/api/v1/documents/{$code}", ['fields' => ['numero' => '009999999LA001']])->assertOk();
        $this->assertNotSame($hash, DB::table('document_fields')->where('key', 'numero')->value('value_blind_index'));
    }

    public function test_reindex_recalcula_o_indice(): void
    {
        Sanctum::actingAs($this->user());
        $code = $this->createDraft('lost');
        $this->fill($code);

        $expected = DB::table('document_fields')->where('key', 'numero')->value('value_blind_index');
        DB::table('document_fields')->update(['value_blind_index' => null]);

        $this->artisan('matching:reindex')->assertSuccessful();

        $this->assertSame($expected, DB::table('document_fields')->where('key', 'numero')->value('value_blind_index'));
        $this->assertSame(1, DB::table('document_fields')->whereNotNull('value_blind_index')->count());
    }

    public function test_so_o_nome_igual_nao_basta_o_numero_tem_de_ser_exacto(): void
    {
        Event::fake([DocumentMatched::class]);

        $this->publishedFound($this->user());
        $this->submittedLost($this->user(), ['nome' => 'Ana Bengui', 'numero' => '009999999LA001']);

        // Um número diferente (mesmo com um só carácter de diferença) nunca corresponde.
        $this->assertSame(0, DB::table('document_matches')->count());
        Event::assertNotDispatched(DocumentMatched::class);

        $this->submittedLost($this->user(), ['nome' => 'Ana Bengui', 'numero' => '005123456LA040']);
        $this->assertSame(0, DB::table('document_matches')->count());
    }

    public function test_mesmo_numero_com_nome_diferente_e_provavel_e_notifica(): void
    {
        Event::fake([DocumentMatched::class]);

        $this->publishedFound($this->user(), ['nome' => 'Pedro Quimbanda', 'numero' => self::NUMERO]);
        $lostCode = $this->submittedLost($this->user());

        Event::assertDispatchedTimes(DocumentMatched::class, 1);
        $this->assertNotNull(DB::table('document_matches')->value('notified_at'));
        $this->assertSame('provavel', DB::table('document_matches')->value('classification'));
        $this->assertSame('publicado', $this->statusOf($lostCode)); // só as fortes mudam o estado
    }

    public function test_perdido_sem_data_nem_zona_corresponde_na_mesma(): void
    {
        $this->publishedFound($this->user());

        $owner = $this->user();
        Sanctum::actingAs($owner);
        $code = $this->createDraft('lost');
        $this->patchJson("/api/v1/documents/{$code}", ['fields' => ['nome' => 'Ana Bengui', 'numero' => self::NUMERO]])->assertOk();
        $this->postJson("/api/v1/documents/{$code}/submit", ['truthful' => true])->assertOk();

        $this->getJson('/api/v1/me/matches')
            ->assertJsonPath('data.meta.total', 1)
            ->assertJsonPath('data.items.0.classification', 'forte');
    }

    public function test_mesmo_numero_corresponde_seja_qual_for_a_data(): void
    {
        // Achado há 3 dias; perdido há ~500 dias: a data não impede a correspondência, só o número conta.
        $this->publishedFound($this->user());

        $owner = $this->user();
        Sanctum::actingAs($owner);
        $code = $this->createDraft('lost');
        $this->fill($code, ['nome' => 'Ana Bengui', 'numero' => self::NUMERO], ['event_date' => now()->subDays(500)->toDateString()]);
        $this->postJson("/api/v1/documents/{$code}/submit", ['truthful' => true])->assertOk();

        $this->getJson('/api/v1/me/matches')
            ->assertJsonPath('data.meta.total', 1)
            ->assertJsonPath('data.items.0.classification', 'forte');
    }

    public function test_nome_com_pequeno_erro_continua_a_corresponder(): void
    {
        $this->publishedFound($this->user(), ['nome' => 'Anna Bengui', 'numero' => self::NUMERO]);
        $this->submittedLost($this->user());

        $this->getJson('/api/v1/me/matches')
            ->assertJsonPath('data.meta.total', 1)
            ->assertJsonPath('data.items.0.classification', 'forte');
    }

    public function test_tipos_diferentes_nao_correspondem(): void
    {
        $this->publishedFound($this->user(), ['nome' => 'Ana Bengui', 'numero' => 'AB1234567'], 'passaporte');
        $this->submittedLost($this->user());

        $this->getJson('/api/v1/me/matches')->assertJsonPath('data.meta.total', 0);
    }

    public function test_numeros_e_nomes_diferentes_nao_correspondem(): void
    {
        $this->publishedFound($this->user(), ['nome' => 'Pedro Quimbanda', 'numero' => '001111111LA001']);
        $this->submittedLost($this->user());

        $this->getJson('/api/v1/me/matches')->assertJsonPath('data.meta.total', 0);
        $this->assertSame(0, DB::table('document_matches')->count());
    }

    public function test_a_mesma_pessoa_nao_regista_o_documento_dos_dois_lados(): void
    {
        $user = $this->user();
        $found = $this->publishedFound($user);

        $code = $this->createDraft('lost');
        $this->patchJson("/api/v1/documents/{$code}", ['fields' => ['numero' => self::NUMERO]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('fields.numero');

        $this->assertSame(0, DB::table('document_matches')->count());
        $this->assertNotSame($found, $code);
    }

    public function test_achado_em_verificacao_so_corresponde_depois_de_publicado(): void
    {
        $finder = $this->user();
        Sanctum::actingAs($finder);
        $foundCode = $this->createDraft('found');
        $this->fill($foundCode);
        Document::where('public_code', $foundCode)->update(['status' => 'em_verificacao']);

        $this->submittedLost($this->user());
        $this->assertSame(0, DB::table('document_matches')->count());

        // Quando o achado passa a publicado (Fase 5C/8) chama-se findMatches().
        $found = Document::where('public_code', $foundCode)->first();
        $found->update(['status' => 'publicado', 'published_at' => now()]);
        app(DocumentService::class)->findMatches($found);

        $this->assertSame(1, DB::table('document_matches')->count());
        $this->assertSame('com_correspondencia', $this->statusOf($foundCode));
    }

    public function test_sem_nome_nem_numero_nao_ha_o_que_comparar(): void
    {
        $this->publishedFound($this->user());

        $owner = $this->user();
        Sanctum::actingAs($owner);
        $code = $this->createDraft('lost');
        Document::where('public_code', $code)->update(['status' => 'publicado', 'published_at' => now(), 'event_date' => now()->subDay()]);

        $this->assertCount(0, app(MatchingService::class)->run(Document::where('public_code', $code)->first()));
    }

    public function test_correr_duas_vezes_nao_duplica_nem_volta_a_notificar(): void
    {
        Event::fake([DocumentMatched::class]);

        $this->publishedFound($this->user());
        $this->submittedLost($this->user());

        $this->artisan('matching:rescan')->assertSuccessful();
        $this->artisan('matching:rescan')->assertSuccessful();

        $this->assertSame(1, DB::table('document_matches')->count());
        Event::assertDispatchedTimes(DocumentMatched::class, 1);
    }

    public function test_dono_descarta_e_os_estados_voltam_a_publicado(): void
    {
        Event::fake([DocumentMatched::class]);

        $foundCode = $this->publishedFound($this->user());
        $owner = $this->user();
        $lostCode = $this->submittedLost($owner);

        $id = $this->getJson('/api/v1/me/matches')->json('data.items.0.id');

        // Outra pessoa não pode descartar.
        Sanctum::actingAs($this->user());
        $this->postJson("/api/v1/matches/{$id}/dismiss")->assertForbidden();

        Sanctum::actingAs($owner);
        $this->postJson("/api/v1/matches/{$id}/dismiss")->assertOk();
        $this->postJson("/api/v1/matches/{$id}/dismiss")->assertStatus(409);

        $this->assertSame('publicado', $this->statusOf($lostCode));
        $this->assertSame('publicado', $this->statusOf($foundCode));
        $this->getJson('/api/v1/me/matches')->assertJsonPath('data.meta.total', 0);

        // Uma correspondência descartada não ressuscita nem volta a notificar.
        $this->artisan('matching:rescan')->assertSuccessful();
        $this->assertSame('descartada', DB::table('document_matches')->value('status'));
        $this->assertSame('publicado', $this->statusOf($foundCode));
        Event::assertDispatchedTimes(DocumentMatched::class, 1);
    }

    public function test_correspondencias_de_um_registo_so_para_o_dono_do_perdido(): void
    {
        $finder = $this->user();
        $owner = $this->user();
        $foundCode = $this->publishedFound($finder);
        $lostCode = $this->submittedLost($owner);

        $this->getJson("/api/v1/documents/{$lostCode}/matches")
            ->assertOk()
            ->assertJsonPath('data.meta.total', 1);

        Sanctum::actingAs($finder);
        $this->getJson("/api/v1/documents/{$lostCode}/matches")->assertForbidden();
        $this->getJson("/api/v1/documents/{$foundCode}/matches")->assertForbidden();

        Sanctum::actingAs($this->user());
        $this->getJson("/api/v1/documents/{$lostCode}/matches")->assertForbidden();
    }

    public function test_exige_autenticacao(): void
    {
        $this->getJson('/api/v1/me/matches')->assertUnauthorized();
        $this->postJson('/api/v1/matches/xyz/dismiss')->assertUnauthorized();
    }

    public function test_registo_de_actividades_nao_contem_dados_pessoais(): void
    {
        $this->publishedFound($this->user());
        $this->submittedLost($this->user());

        $log = DB::table('activity_logs')->where('action', 'match.created')->first();

        $this->assertNotNull($log);
        $this->assertStringNotContainsString('Bengui', $log->properties);
        $this->assertStringNotContainsString(self::NUMERO, $log->properties);

        $breakdown = (string) DB::table('document_matches')->value('breakdown');
        $this->assertStringNotContainsString('Bengui', $breakdown);
        $this->assertStringNotContainsString(self::NUMERO, $breakdown);
    }

    public function test_area_publica_nao_revela_correspondencias(): void
    {
        $this->publishedFound($this->user());
        $this->submittedLost($this->user());

        $body = $this->getJson('/api/v1/public/found')->assertOk()->getContent();

        $this->assertStringNotContainsString('match', $body);
        $this->assertStringNotContainsString(self::NUMERO, $body);
    }

    public function test_falha_na_procura_nao_impede_a_submissao(): void
    {
        $this->mock(MatchingService::class, function ($mock) {
            $mock->shouldReceive('run')->andThrow(new RuntimeException('falha simulada'));
        });

        Sanctum::actingAs($this->user());
        $code = $this->createDraft('lost');
        $this->fill($code);

        $this->postJson("/api/v1/documents/{$code}/submit", ['truthful' => true])
            ->assertOk()
            ->assertJsonPath('data.document.status', 'publicado');
    }

    public function test_chave_do_indice_e_obrigatoria_em_producao(): void
    {
        config(['findster.blind_index_key' => null]);
        $this->app['env'] = 'production';

        $this->expectException(RuntimeException::class);
        BlindIndex::hash('ABC');
    }

    public function test_chave_com_prefixo_base64_e_aceite(): void
    {
        config(['findster.blind_index_key' => 'base64:'.base64_encode(random_bytes(32))]);

        $this->assertSame(64, strlen(BlindIndex::hash('ABC123')));
    }
}
