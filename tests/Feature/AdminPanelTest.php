<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Events\DocumentReviewed;
use App\Models\Document;
use App\Models\DocumentMatch;
use App\Models\DocumentType;
use App\Models\Municipality;
use App\Models\RecoveryRequest;
use App\Models\User;
use Database\Seeders\DocumentTypeSeeder;
use Database\Seeders\MunicipalitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Painel da equipa: revisão de documentos (editar, aprovar, rejeitar), correspondências e resumo. Dados inventados. */
class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    private const NUMERO = '123456789LA012';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MunicipalitySeeder::class);
        $this->seed(DocumentTypeSeeder::class);
    }

    // ----- Auxiliares -----

    private function citizen(): User
    {
        return User::factory()->create();
    }

    private function staff(array $permissions): User
    {
        return User::factory()->create(['role' => UserRole::Operador, 'permissions' => $permissions]);
    }

    private function reviewer(): User
    {
        return $this->staff(['analisar_documentos']);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Administrador]);
    }

    private function typeId(string $slug = 'bilhete_identidade'): int
    {
        return DocumentType::where('slug', $slug)->value('id');
    }

    /** Documento de outro utilizador, no estado pedido, com nome e número. */
    private function document(string $kind, string $status, ?User $owner = null, string $numero = self::NUMERO, string $nome = 'Ana Bengui'): string
    {
        Sanctum::actingAs($owner ?? $this->citizen());
        $code = $this->postJson('/api/v1/documents', ['kind' => $kind, 'document_type_id' => $this->typeId()])->assertCreated()->json('data.document.code');

        $free = $numero === '' ? '' : $this->freeNumber($code, $numero);

        $this->patchJson("/api/v1/documents/{$code}", [
            'event_date' => now()->subDays(2)->toDateString(),
            'municipality_id' => Municipality::where('name', 'Viana')->value('id'),
            'neighbourhood' => 'Zango',
            'fields' => array_filter(['nome' => $nome, 'numero' => $free]),
        ])->assertOk();

        Document::where('public_code', $code)->update(['status' => $status, 'published_at' => $status === 'publicado' ? now() : null]);

        return $code;
    }

    private function statusOf(string $code): string
    {
        return Document::where('public_code', $code)->firstOrFail()->status->value;
    }

    private function fieldValue(string $code, string $key): ?string
    {
        return Document::where('public_code', $code)->firstOrFail()->fields()->where('key', $key)->first()?->value;
    }

    // ----- Acesso -----

    public function test_so_quem_tem_permissao_de_analise_ve_os_documentos(): void
    {
        $code = $this->document('found', 'em_verificacao');

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/admin/documents')->assertUnauthorized();

        foreach ([$this->citizen(), $this->staff([]), $this->staff(['validar_pedidos'])] as $user) {
            Sanctum::actingAs($user);
            $this->getJson('/api/v1/admin/documents')->assertForbidden();
            $this->getJson("/api/v1/admin/documents/{$code}")->assertForbidden();
            $this->patchJson("/api/v1/admin/documents/{$code}/data", ['fields' => ['nome' => 'Outra Pessoa']])->assertForbidden();
            $this->postJson("/api/v1/admin/documents/{$code}/approve")->assertForbidden();
            $this->postJson("/api/v1/admin/documents/{$code}/reject", ['reason' => 'Motivo qualquer'])->assertForbidden();
        }

        Sanctum::actingAs($this->reviewer());
        $this->getJson('/api/v1/admin/documents')->assertOk();

        Sanctum::actingAs($this->admin()); // o administrador tem todas as permissões
        $this->getJson('/api/v1/admin/documents')->assertOk();
    }

    public function test_lista_mostra_primeiro_o_que_espera_revisao_e_nao_expoe_dados(): void
    {
        $published = $this->document('found', 'publicado');
        $waiting = $this->document('found', 'em_verificacao');
        $lost = $this->document('lost', 'publicado');

        Sanctum::actingAs($this->reviewer());
        $response = $this->getJson('/api/v1/admin/documents')->assertOk()->assertJsonPath('data.meta.total', 3);

        $codes = collect($response->json('data.items'))->pluck('code')->all();
        $this->assertSame($waiting, $codes[0]); // o que espera revisão vem primeiro
        $this->assertContains($published, $codes);

        // A lista não traz valores dos campos.
        $this->assertStringNotContainsString('Bengui', $response->getContent());
        $this->assertStringNotContainsString(self::NUMERO, $response->getContent());

        $this->getJson('/api/v1/admin/documents?status=em_verificacao')->assertJsonPath('data.meta.total', 1);
        $this->getJson('/api/v1/admin/documents?kind=lost')->assertJsonPath('data.meta.total', 1)->assertJsonPath('data.items.0.code', $lost);
        $this->getJson('/api/v1/admin/documents?q='.$published)->assertJsonPath('data.meta.total', 1);
        $this->getJson('/api/v1/admin/documents?status=inventado')->assertOk(); // filtro inválido: ignora
    }

    public function test_detalhe_mostra_os_dados_reais_ao_revisor_e_fica_registado(): void
    {
        $code = $this->document('found', 'em_verificacao');
        $owner = Document::where('public_code', $code)->first()->user;

        Sanctum::actingAs($this->reviewer());
        $response = $this->getJson("/api/v1/admin/documents/{$code}")->assertOk()
            ->assertJsonPath('data.document.status', 'em_verificacao')
            ->assertJsonPath('data.owner.email', $owner->email)
            ->assertJsonPath('data.has_public_image', false);

        $this->assertStringContainsString('Bengui', $response->getContent());
        $this->assertStringContainsString(self::NUMERO, $response->getContent());
        $this->assertSame('document.data_viewed', DB::table('activity_logs')->where('action', 'document.data_viewed')->value('action'));
    }

    // ----- Editar os dados -----

    public function test_equipa_corrige_o_nome_e_o_numero_e_o_numero_fica_canonico(): void
    {
        $code = $this->document('found', 'em_verificacao', null, '123456789LA999');

        Sanctum::actingAs($reviewer = $this->reviewer());
        $this->patchJson("/api/v1/admin/documents/{$code}/data", ['fields' => ['nome' => 'Ana Maria Bengui', 'numero' => '123456789 la 012']])
            ->assertOk();

        $this->assertSame('Ana Maria Bengui', $this->fieldValue($code, 'nome'));
        $this->assertSame(self::NUMERO, $this->fieldValue($code, 'numero'));

        $field = Document::where('public_code', $code)->first()->fields()->where('key', 'numero')->first();
        $this->assertSame('manual', $field->source->value);
        $this->assertNotNull(DB::table('document_fields')->where('key', 'numero')->value('value_blind_index'));

        // O registo guarda os nomes dos campos editados, nunca os valores.
        $log = DB::table('activity_logs')->where('action', 'document.data_edited_by_staff')->first();
        $this->assertSame(['fields' => ['nome', 'numero']], json_decode($log->properties, true));
        $this->assertSame($reviewer->id, $log->user_id);
        $this->assertStringNotContainsString('Bengui', json_encode(DB::table('activity_logs')->get()));
    }

    public function test_so_se_corrige_o_nome_e_o_numero_com_valores_validos(): void
    {
        $code = $this->document('found', 'em_verificacao');
        Sanctum::actingAs($this->reviewer());

        $this->patchJson("/api/v1/admin/documents/{$code}/data", [])->assertUnprocessable()->assertJsonValidationErrors('fields');
        $this->patchJson("/api/v1/admin/documents/{$code}/data", ['fields' => ['numero' => '123']])->assertUnprocessable()->assertJsonValidationErrors('fields.numero');
        $this->patchJson("/api/v1/admin/documents/{$code}/data", ['fields' => ['nome' => 'A']])->assertUnprocessable()->assertJsonValidationErrors('fields.nome');
        $this->patchJson("/api/v1/admin/documents/{$code}/data", ['fields' => ['filiacao' => 'x']])->assertUnprocessable()->assertJsonValidationErrors('fields.filiacao');

        $this->assertSame('Ana Bengui', $this->fieldValue($code, 'nome'));
        $this->assertSame(self::NUMERO, $this->fieldValue($code, 'numero'));
    }

    public function test_corrigir_para_o_mesmo_valor_nao_regista_nada(): void
    {
        $code = $this->document('found', 'em_verificacao');
        Sanctum::actingAs($this->reviewer());

        $this->patchJson("/api/v1/admin/documents/{$code}/data", ['fields' => ['nome' => 'Ana Bengui', 'numero' => self::NUMERO]])->assertOk();

        $this->assertSame(0, DB::table('activity_logs')->where('action', 'document.data_edited_by_staff')->count());
    }

    public function test_nao_se_edita_em_recuperacao_nem_depois_de_terminado_nem_o_proprio_registo(): void
    {
        $reviewer = $this->reviewer();

        foreach (['em_recuperacao', 'devolvido', 'rejeitado', 'encerrado'] as $status) {
            $code = $this->document('found', $status);
            Sanctum::actingAs($reviewer);
            $this->patchJson("/api/v1/admin/documents/{$code}/data", ['fields' => ['nome' => 'Outro Nome']])->assertStatus(409);
        }

        $own = $this->document('found', 'em_verificacao', $reviewer);
        Sanctum::actingAs($reviewer);
        $this->patchJson("/api/v1/admin/documents/{$own}/data", ['fields' => ['nome' => 'Outro Nome']])->assertForbidden();
    }

    public function test_corrigir_o_numero_de_um_publicado_recalcula_as_correspondencias(): void
    {
        $owner = $this->citizen();
        $lost = $this->document('lost', 'publicado', $owner, self::NUMERO);
        $found = $this->document('found', 'publicado', null, '987654321BE001'); // número lido mal: não corresponde

        $this->assertSame(0, DocumentMatch::count());

        // A equipa corrige o número do achado: passa a corresponder ao perdido.
        Sanctum::actingAs($this->reviewer());
        $this->patchJson("/api/v1/admin/documents/{$found}/data", ['fields' => ['numero' => self::NUMERO]])->assertOk();

        $this->assertSame(1, DocumentMatch::count());
        $this->assertSame('com_correspondencia', $this->statusOf($found));
        $this->assertSame('com_correspondencia', $this->statusOf($lost));

        // E se o número volta a mudar, a correspondência antiga deixa de valer e os estados são libertados.
        $this->patchJson("/api/v1/admin/documents/{$found}/data", ['fields' => ['numero' => '555555555HU777']])->assertOk();

        $this->assertSame(0, DocumentMatch::count());
        $this->assertSame('publicado', $this->statusOf($found));
        $this->assertSame('publicado', $this->statusOf($lost));
    }

    // ----- Aprovar -----

    public function test_aprovar_publica_o_achado_e_procura_correspondencias(): void
    {
        Event::fake([DocumentReviewed::class]);

        $owner = $this->citizen();
        $lost = $this->document('lost', 'publicado', $owner);
        $found = $this->document('found', 'em_verificacao');

        Sanctum::actingAs($reviewer = $this->reviewer());
        $this->postJson("/api/v1/admin/documents/{$found}/approve")
            ->assertOk()
            ->assertJsonPath('data.has_public_image', false) // sem imagem pública: publica só com os dados mascarados
            ->assertJsonPath('data.review.by', $reviewer->name);

        // Publicou e, como o perdido tem o mesmo número e o mesmo nome, ficou com correspondência forte.
        $this->assertSame('com_correspondencia', $this->statusOf($found));
        $this->assertSame('com_correspondencia', $this->statusOf($lost));
        $this->assertNotNull(Document::where('public_code', $found)->value('published_at'));
        $this->assertSame($reviewer->id, Document::where('public_code', $found)->value('reviewed_by_id'));
        Event::assertDispatched(DocumentReviewed::class, fn ($e) => $e->approved === true);

        // Já aparece na área pública, com o nome mascarado.
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/public/found')->assertOk()->assertJsonPath('data.items.0.masked_name', 'A*** Ben***');
    }

    public function test_aprovar_exige_nome_e_numero(): void
    {
        $code = $this->document('found', 'em_verificacao', null, '');

        Sanctum::actingAs($this->reviewer());
        $this->postJson("/api/v1/admin/documents/{$code}/approve")->assertUnprocessable()->assertJsonValidationErrors('fields');

        // Depois de a equipa completar o número, já pode aprovar.
        $this->patchJson("/api/v1/admin/documents/{$code}/data", ['fields' => ['numero' => self::NUMERO]])->assertOk();
        $this->postJson("/api/v1/admin/documents/{$code}/approve")->assertOk();
        $this->assertSame('publicado', $this->statusOf($code));
    }

    public function test_so_se_aprovam_achados_em_verificacao_e_nao_os_proprios(): void
    {
        $reviewer = $this->reviewer();
        $published = $this->document('found', 'publicado');
        $lost = $this->document('lost', 'em_verificacao');
        $own = $this->document('found', 'em_verificacao', $reviewer);

        Sanctum::actingAs($reviewer);
        $this->postJson("/api/v1/admin/documents/{$published}/approve")->assertStatus(409);
        $this->postJson("/api/v1/admin/documents/{$lost}/approve")->assertStatus(409);
        $this->postJson("/api/v1/admin/documents/{$own}/approve")->assertForbidden();
        $this->postJson("/api/v1/admin/documents/{$own}/reject", ['reason' => 'Motivo qualquer'])->assertForbidden();
        $this->assertSame('em_verificacao', $this->statusOf($own));
    }

    // ----- Rejeitar -----

    public function test_rejeitar_exige_motivo_o_dono_ve_o_motivo_e_e_definitivo(): void
    {
        Event::fake([DocumentReviewed::class]);

        $owner = $this->citizen();
        $code = $this->document('found', 'em_verificacao', $owner);

        Sanctum::actingAs($this->reviewer());
        $this->postJson("/api/v1/admin/documents/{$code}/reject", [])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson("/api/v1/admin/documents/{$code}/reject", ['reason' => 'Não'])->assertUnprocessable(); // curto demais (mínimo 5 caracteres)

        $this->postJson("/api/v1/admin/documents/{$code}/reject", ['reason' => 'A fotografia não mostra um documento válido.'])
            ->assertOk()->assertJsonPath('data.document.status', 'rejeitado');
        Event::assertDispatched(DocumentReviewed::class, fn ($e) => $e->approved === false);

        // O motivo está cifrado na base de dados.
        $this->assertStringNotContainsString('fotografia', (string) DB::table('documents')->where('public_code', $code)->value('review_note'));

        // O dono vê o motivo; outra pessoa não vê o registo.
        Sanctum::actingAs($owner);
        $this->getJson("/api/v1/documents/{$code}")->assertOk()->assertJsonPath('data.document.review_note', 'A fotografia não mostra um documento válido.');

        Sanctum::actingAs($this->citizen());
        $this->getJson("/api/v1/documents/{$code}")->assertForbidden();

        // Rejeitado é final: não se aprova nem volta a rejeitar.
        Sanctum::actingAs($this->reviewer());
        $this->postJson("/api/v1/admin/documents/{$code}/approve")->assertStatus(409);
        $this->postJson("/api/v1/admin/documents/{$code}/reject", ['reason' => 'Outro motivo qualquer'])->assertStatus(409);

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/public/found')->assertJsonPath('data.meta.total', 0);
    }

    public function test_motivo_so_aparece_nos_rejeitados(): void
    {
        $owner = $this->citizen();
        $code = $this->document('found', 'publicado', $owner);
        Document::where('public_code', $code)->update(['review_note' => encrypt('texto antigo')]);

        Sanctum::actingAs($owner);
        $this->getJson("/api/v1/documents/{$code}")->assertJsonPath('data.document.review_note', null);
    }

    // ----- Correspondências -----

    public function test_equipa_ve_as_correspondencias_com_pontuacao(): void
    {
        $this->document('lost', 'publicado');
        $this->document('found', 'em_verificacao');
        Sanctum::actingAs($reviewer = $this->reviewer());
        $found = Document::where('kind', 'found')->first();
        $this->postJson("/api/v1/admin/documents/{$found->public_code}/approve")->assertOk();

        $response = $this->getJson('/api/v1/admin/matches')->assertOk()
            ->assertJsonPath('data.meta.total', 1)
            ->assertJsonPath('data.items.0.classification', 'forte')
            ->assertJsonPath('data.items.0.found_code', $found->public_code);

        $this->assertGreaterThanOrEqual(85, $response->json('data.items.0.score'));
        $this->assertSame('exact', $response->json('data.items.0.signals.identifier'));
        $this->assertStringNotContainsString('Bengui', $response->getContent());
        $this->assertStringNotContainsString(self::NUMERO, $response->getContent());

        $this->getJson('/api/v1/admin/matches?classification=fraca')->assertJsonPath('data.meta.total', 0);
        $this->getJson('/api/v1/admin/matches?status=descartada')->assertJsonPath('data.meta.total', 0);

        Sanctum::actingAs($this->citizen());
        $this->getJson('/api/v1/admin/matches')->assertForbidden();
        Sanctum::actingAs($this->staff(['validar_pedidos']));
        $this->getJson('/api/v1/admin/matches')->assertForbidden();
    }

    // ----- Resumo -----

    public function test_resumo_so_mostra_o_que_a_pessoa_pode_tratar(): void
    {
        $this->document('found', 'em_verificacao');
        $this->document('found', 'em_verificacao');
        $this->document('found', 'publicado');
        RecoveryRequest::forceCreate([
            'found_document_id' => Document::where('kind', 'found')->first()->id, 'claimant_id' => $this->citizen()->id, 'status' => 'pendente',
        ]);

        Sanctum::actingAs($this->reviewer());
        $summary = $this->getJson('/api/v1/admin/summary')->assertOk()->json('data.summary');
        $this->assertSame(2, $summary['documents']['awaiting_verification']);
        $this->assertSame(1, $summary['documents']['published']);
        $this->assertArrayNotHasKey('recovery_requests', $summary);
        $this->assertArrayNotHasKey('deliveries', $summary);

        Sanctum::actingAs($this->staff(['validar_pedidos', 'confirmar_entregas']));
        $summary = $this->getJson('/api/v1/admin/summary')->json('data.summary');
        $this->assertSame(1, $summary['recovery_requests']['pending']);
        $this->assertSame(0, $summary['deliveries']['awaiting_pickup']);
        $this->assertArrayNotHasKey('documents', $summary);

        Sanctum::actingAs($this->admin());
        $this->assertEqualsCanonicalizing(['documents', 'recovery_requests', 'deliveries'], array_keys($this->getJson('/api/v1/admin/summary')->json('data.summary')));

        Sanctum::actingAs($this->citizen());
        $this->getJson('/api/v1/admin/summary')->assertForbidden();
    }
}
