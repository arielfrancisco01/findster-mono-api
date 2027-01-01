<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Events\RecoveryStatusChanged;
use App\Models\CollectionPoint;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\DocumentTypeQuestion;
use App\Models\Municipality;
use App\Models\RecoveryRequest;
use App\Models\User;
use Database\Seeders\DocumentTypeSeeder;
use Database\Seeders\MunicipalitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RecoveryTest extends TestCase
{
    use RefreshDatabase;

    private const NOME = 'Ana Bengui';

    private const NUMERO = '005123456LA041';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MunicipalitySeeder::class);
        $this->seed(DocumentTypeSeeder::class);
    }

    // ----- Auxiliares -----

    private function typeId(string $slug = 'bilhete_identidade'): int
    {
        return DocumentType::where('slug', $slug)->value('id');
    }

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
        return $this->staff(['validar_pedidos']);
    }

    private function counter(): User
    {
        return $this->staff(['confirmar_entregas']);
    }

    private function point(array $override = []): CollectionPoint
    {
        return CollectionPoint::create($override + [
            'name' => 'Balcão Central',
            'address' => 'Rua Direita, Luanda',
            'municipality_id' => Municipality::where('name', 'Viana')->value('id'),
            'opening_hours' => 'Seg-Sex, 8h-15h',
            'phone' => '923000000',
            'is_active' => true,
        ]);
    }

    private function createDraft(string $kind, string $slug = 'bilhete_identidade'): string
    {
        return $this->postJson('/api/v1/documents', [
            'kind' => $kind,
            'document_type_id' => $this->typeId($slug),
        ])->assertCreated()->json('data.document.code');
    }

    private function fill(string $code): void
    {
        $this->patchJson("/api/v1/documents/{$code}", [
            'event_date' => now()->subDays(3)->toDateString(),
            'municipality_id' => Municipality::where('name', 'Viana')->value('id'),
            'neighbourhood' => 'Zango',
            'landmark' => 'Junto ao mercado',
            'description' => 'Documento encontrado na rua',
            'fields' => ['nome' => self::NOME, 'numero' => $this->freeNumber($code, self::NUMERO)],
        ])->assertOk();
    }

    /** Achado já publicado (a publicação automática depende da 5C; aqui força-se o estado). */
    private function publishedFound(?User $finder = null, string $slug = 'bilhete_identidade'): string
    {
        Sanctum::actingAs($finder ?? $this->citizen());
        $code = $this->createDraft('found', $slug);
        $this->fill($code);
        Document::where('public_code', $code)->update(['status' => 'publicado', 'published_at' => now()]);

        return $code;
    }

    private function lostRecord(User $owner): string
    {
        Sanctum::actingAs($owner);
        $code = $this->createDraft('lost');
        $this->fill($code);
        $this->postJson("/api/v1/documents/{$code}/submit", ['truthful' => true])->assertOk();

        return $code;
    }

    /** @return list<array{question_id: int, answer: string}> */
    private function answers(string $slug = 'bilhete_identidade'): array
    {
        return DocumentTypeQuestion::where('document_type_id', $this->typeId($slug))
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->pluck('id')
            ->map(fn ($id) => ['question_id' => $id, 'answer' => "Resposta {$id}"])
            ->all();
    }

    private function claim(User $claimant, string $foundCode, array $extra = []): string
    {
        Sanctum::actingAs($claimant);

        return $this->postJson('/api/v1/recovery-requests', array_merge([
            'found_code' => $foundCode,
            'answers' => $this->answers(),
        ], $extra))->assertCreated()->json('data.request.code');
    }

    private function statusOf(string $code): string
    {
        return Document::where('public_code', $code)->firstOrFail()->status->value;
    }

    private function requestStatus(string $code): string
    {
        return RecoveryRequest::where('public_code', $code)->firstOrFail()->status->value;
    }

    /** Pedido já em análise, a partir do qual se testam as decisões. */
    private function inAnalysis(?User $reviewer = null, ?User $claimant = null, ?string $foundCode = null): array
    {
        $foundCode ??= $this->publishedFound();
        $claimant ??= $this->citizen();
        $code = $this->claim($claimant, $foundCode);

        Sanctum::actingAs($reviewer ?? $this->reviewer());
        $this->postJson("/api/v1/admin/recovery-requests/{$code}/start")->assertOk();

        return [$code, $foundCode, $claimant];
    }

    // ----- Perguntas de verificação -----

    public function test_perguntas_de_verificacao_vem_do_tipo_do_documento(): void
    {
        $found = $this->publishedFound();
        $inactive = DocumentTypeQuestion::where('document_type_id', $this->typeId())->first();
        $inactive->update(['is_active' => false]);

        Sanctum::actingAs($this->citizen());
        $response = $this->getJson("/api/v1/found/{$found}/verification-questions")->assertOk();

        $ids = collect($response->json('data.questions'))->pluck('id');
        $this->assertNotEmpty($ids);
        $this->assertNotContains($inactive->id, $ids->all());
        $this->assertSame($found, $response->json('data.found_code'));
    }

    public function test_perguntas_exigem_autenticacao_e_achado_disponivel(): void
    {
        $found = $this->publishedFound();

        $this->app['auth']->forgetGuards();
        $this->getJson("/api/v1/found/{$found}/verification-questions")->assertUnauthorized();

        Document::where('public_code', $found)->update(['status' => 'em_verificacao']);
        Sanctum::actingAs($this->citizen());
        $this->getJson("/api/v1/found/{$found}/verification-questions")->assertNotFound();
    }

    // ----- Criar o pedido -----

    public function test_requerente_submete_pedido_e_as_respostas_ficam_cifradas(): void
    {
        Event::fake([RecoveryStatusChanged::class]);

        $found = $this->publishedFound();
        $claimant = $this->citizen();
        Sanctum::actingAs($claimant);

        $response = $this->postJson('/api/v1/recovery-requests', [
            'found_code' => $found,
            'message' => 'É o meu BI, perdi-o no táxi.',
            'answers' => $this->answers(),
        ])->assertCreated()
            ->assertJsonPath('data.request.status', 'pendente')
            ->assertJsonPath('data.request.found.code', $found);

        $code = $response->json('data.request.code');
        $this->assertMatchesRegularExpression('/^R-\d{4,}$/', $code);
        $this->assertCount(count($this->answers()), $response->json('data.request.answers'));
        $this->assertSame('criado', $response->json('data.request.history.0.type'));

        // Respostas e mensagem estão cifradas na base de dados.
        $raw = DB::table('recovery_answers')->value('answer');
        $this->assertStringNotContainsString('Resposta', $raw);
        $this->assertStringNotContainsString('táxi', (string) DB::table('recovery_requests')->value('claimant_message'));

        // O pedido não bloqueia o documento.
        $this->assertSame('publicado', $this->statusOf($found));
        Event::assertDispatchedTimes(RecoveryStatusChanged::class, 1);
    }

    public function test_pedido_exige_resposta_a_todas_as_perguntas(): void
    {
        $found = $this->publishedFound();
        Sanctum::actingAs($this->citizen());

        $partial = array_slice($this->answers(), 0, 1);
        $this->postJson('/api/v1/recovery-requests', ['found_code' => $found, 'answers' => $partial])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('answers');

        $blank = $this->answers();
        $blank[0]['answer'] = '   ';
        $this->postJson('/api/v1/recovery-requests', ['found_code' => $found, 'answers' => $blank])->assertUnprocessable();

        $this->assertSame(0, RecoveryRequest::count());
    }

    public function test_quem_encontrou_nao_pede_o_proprio_achado_nem_duplica(): void
    {
        $finder = $this->citizen();
        $found = $this->publishedFound($finder);

        Sanctum::actingAs($finder);
        $this->postJson('/api/v1/recovery-requests', ['found_code' => $found, 'answers' => $this->answers()])->assertStatus(409);

        $claimant = $this->citizen();
        $this->claim($claimant, $found);
        $this->postJson('/api/v1/recovery-requests', ['found_code' => $found, 'answers' => $this->answers()])->assertStatus(409);
    }

    public function test_limite_de_pedidos_em_curso_por_utilizador(): void
    {
        config(['recovery.max_open_per_user' => 1]);

        $claimant = $this->citizen();
        $this->claim($claimant, $this->publishedFound());

        $second = $this->publishedFound();
        Sanctum::actingAs($claimant);
        $this->postJson('/api/v1/recovery-requests', ['found_code' => $second, 'answers' => $this->answers()])->assertStatus(409);
    }

    public function test_registo_de_perda_tem_de_ser_do_requerente(): void
    {
        $found = $this->publishedFound();
        $owner = $this->citizen();
        $lost = $this->lostRecord($owner);

        // Perdido de outra pessoa: rejeitado.
        Sanctum::actingAs($this->citizen());
        $this->postJson('/api/v1/recovery-requests', ['found_code' => $found, 'lost_code' => $lost, 'answers' => $this->answers()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('lost_code');

        // O dono associa o seu próprio registo.
        Sanctum::actingAs($owner);
        $this->postJson('/api/v1/recovery-requests', ['found_code' => $found, 'lost_code' => $lost, 'answers' => $this->answers()])
            ->assertCreated()
            ->assertJsonPath('data.request.lost_document_code', $lost);
    }

    // ----- Fluxo completo -----

    public function test_fluxo_completo_ate_a_entrega(): void
    {
        $finder = $this->citizen();
        $found = $this->publishedFound($finder);
        $owner = $this->citizen();
        $lost = $this->lostRecord($owner);
        $code = $this->claim($owner, $found, ['lost_code' => $lost]);
        $point = $this->point();

        $reviewer = $this->reviewer();
        Sanctum::actingAs($reviewer);
        $this->postJson("/api/v1/admin/recovery-requests/{$code}/start")->assertOk()->assertJsonPath('data.request.status', 'em_analise');
        $this->postJson("/api/v1/admin/recovery-requests/{$code}/request-info", ['message' => 'Indique a data de emissão.'])
            ->assertOk()->assertJsonPath('data.request.status', 'aguarda_informacao');

        // O requerente vê o pedido da equipa e responde.
        Sanctum::actingAs($owner);
        $this->getJson("/api/v1/recovery-requests/{$code}")
            ->assertOk()
            ->assertJsonPath('data.request.note', 'Indique a data de emissão.');
        $this->postJson("/api/v1/recovery-requests/{$code}/respond", ['message' => 'Foi emitido em 2022.'])
            ->assertOk()->assertJsonPath('data.request.status', 'em_analise');

        // Aprovação: o achado passa a «em recuperação» e o requerente recebe o ponto de recolha.
        Sanctum::actingAs($reviewer);
        $this->postJson("/api/v1/admin/recovery-requests/{$code}/approve", ['collection_point_id' => $point->id, 'note' => 'Leve o seu BI antigo, se tiver.'])
            ->assertOk()->assertJsonPath('data.request.status', 'aprovado');
        $this->assertSame('em_recuperacao', $this->statusOf($found));

        Sanctum::actingAs($owner);
        $mine = $this->getJson("/api/v1/recovery-requests/{$code}")->assertOk()
            ->assertJsonPath('data.request.collection_point.name', 'Balcão Central')
            ->assertJsonPath('data.request.collect_until', now()->addDays(15)->toDateString());
        $this->assertSame(['sistema' => 0, 'equipa' => 3], [
            'sistema' => collect($mine->json('data.request.history'))->where('by', 'sistema')->count(),
            'equipa' => collect($mine->json('data.request.history'))->where('by', 'equipa')->count(),
        ]);

        // Entrega no balcão.
        Sanctum::actingAs($this->counter());
        $this->postJson("/api/v1/admin/recovery-requests/{$code}/complete", ['identity_verified' => true])
            ->assertOk()->assertJsonPath('data.delivery.status', 'concluido');

        $this->assertSame('devolvido', $this->statusOf($found));
        $this->assertSame('encerrado', $this->statusOf($lost));
        $this->assertSame('concluido', $this->requestStatus($code));
    }

    public function test_rejeicao_exige_motivo_e_e_definitiva(): void
    {
        [$code] = $this->inAnalysis($reviewer = $this->reviewer());
        Sanctum::actingAs($reviewer);

        $this->postJson("/api/v1/admin/recovery-requests/{$code}/reject", [])->assertUnprocessable()->assertJsonValidationErrors('reason');

        $this->postJson("/api/v1/admin/recovery-requests/{$code}/reject", ['reason' => 'As respostas não coincidem com o documento.'])
            ->assertOk()->assertJsonPath('data.request.status', 'rejeitado');

        // Depois de rejeitado já não se aprova.
        $this->postJson("/api/v1/admin/recovery-requests/{$code}/approve", ['collection_point_id' => $this->point()->id])->assertStatus(409);

        $claimant = RecoveryRequest::where('public_code', $code)->first()->claimant;
        Sanctum::actingAs($claimant);
        $this->getJson("/api/v1/recovery-requests/{$code}")->assertJsonPath('data.request.note', 'As respostas não coincidem com o documento.');
    }

    public function test_pedido_pendente_pode_ser_rejeitado_sem_analise(): void
    {
        $code = $this->claim($this->citizen(), $this->publishedFound());

        Sanctum::actingAs($this->reviewer());
        $this->postJson("/api/v1/admin/recovery-requests/{$code}/reject", ['reason' => 'Pedido duplicado ou sem fundamento.'])
            ->assertOk()->assertJsonPath('data.request.status', 'rejeitado');
    }

    public function test_so_um_pedido_pode_ser_aprovado_por_documento(): void
    {
        $found = $this->publishedFound();
        $reviewer = $this->reviewer();
        $point = $this->point();

        [$first] = $this->inAnalysis($reviewer, null, $found);
        [$second] = $this->inAnalysis($reviewer, null, $found);

        Sanctum::actingAs($reviewer);
        $this->postJson("/api/v1/admin/recovery-requests/{$first}/approve", ['collection_point_id' => $point->id])->assertOk();
        $this->postJson("/api/v1/admin/recovery-requests/{$second}/approve", ['collection_point_id' => $point->id])->assertStatus(409);

        $this->assertSame('em_analise', $this->requestStatus($second));
    }

    public function test_entrega_encerra_os_outros_pedidos_do_mesmo_documento(): void
    {
        $found = $this->publishedFound();
        $reviewer = $this->reviewer();
        $point = $this->point();

        [$winner] = $this->inAnalysis($reviewer, null, $found);
        $loser = $this->claim($this->citizen(), $found);

        Sanctum::actingAs($reviewer);
        $this->postJson("/api/v1/admin/recovery-requests/{$winner}/approve", ['collection_point_id' => $point->id])->assertOk();

        Sanctum::actingAs($this->counter());
        $this->postJson("/api/v1/admin/recovery-requests/{$winner}/complete", ['identity_verified' => true])->assertOk();

        $this->assertSame('rejeitado', $this->requestStatus($loser));
        $this->assertSame('devolvido', $this->statusOf($found));
    }

    public function test_cancelar_um_pedido_aprovado_liberta_o_documento(): void
    {
        [$code, $found, $claimant] = $this->inAnalysis();
        Sanctum::actingAs($this->reviewer());
        $this->postJson("/api/v1/admin/recovery-requests/{$code}/approve", ['collection_point_id' => $this->point()->id])->assertOk();
        $this->assertSame('em_recuperacao', $this->statusOf($found));

        // Outra pessoa não pode cancelar nem ver.
        Sanctum::actingAs($this->citizen());
        $this->postJson("/api/v1/recovery-requests/{$code}/cancel")->assertForbidden();
        $this->getJson("/api/v1/recovery-requests/{$code}")->assertForbidden();

        Sanctum::actingAs($claimant);
        $this->postJson("/api/v1/recovery-requests/{$code}/cancel")->assertOk()->assertJsonPath('data.request.status', 'cancelado');
        $this->assertSame('publicado', $this->statusOf($found));
        $this->postJson("/api/v1/recovery-requests/{$code}/cancel")->assertStatus(409);
    }

    public function test_pedido_aprovado_expira_depois_do_prazo(): void
    {
        [$code, $found] = $this->inAnalysis();
        Sanctum::actingAs($this->reviewer());
        $this->postJson("/api/v1/admin/recovery-requests/{$code}/approve", ['collection_point_id' => $this->point()->id])->assertOk();

        $this->artisan('recovery:expire')->assertSuccessful();
        $this->assertSame('aprovado', $this->requestStatus($code)); // ainda dentro do prazo

        RecoveryRequest::where('public_code', $code)->update(['collect_until' => now()->subDay()->toDateString()]);
        $this->artisan('recovery:expire')->assertSuccessful();

        $this->assertSame('cancelado', $this->requestStatus($code));
        $this->assertSame('publicado', $this->statusOf($found));
        $this->assertSame('expirado', DB::table('recovery_events')->orderByDesc('id')->value('type'));
    }

    // ----- Permissões -----

    public function test_so_quem_tem_permissao_analisa_pedidos(): void
    {
        $code = $this->claim($this->citizen(), $this->publishedFound());

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/admin/recovery-requests')->assertUnauthorized();

        Sanctum::actingAs($this->citizen());
        $this->getJson('/api/v1/admin/recovery-requests')->assertForbidden();

        Sanctum::actingAs($this->staff([]));
        $this->getJson('/api/v1/admin/recovery-requests')->assertForbidden();
        $this->postJson("/api/v1/admin/recovery-requests/{$code}/start")->assertForbidden();

        Sanctum::actingAs($this->counter()); // balcão não analisa
        $this->getJson('/api/v1/admin/recovery-requests')->assertForbidden();

        Sanctum::actingAs($this->reviewer());
        $this->getJson('/api/v1/admin/recovery-requests')->assertOk()->assertJsonPath('data.meta.total', 1);
        $this->getJson('/api/v1/admin/recovery-requests?status=aprovado')->assertJsonPath('data.meta.total', 0);
    }

    public function test_so_o_balcao_confirma_entregas(): void
    {
        [$code] = $this->inAnalysis($reviewer = $this->reviewer());
        Sanctum::actingAs($reviewer);
        $this->postJson("/api/v1/admin/recovery-requests/{$code}/approve", ['collection_point_id' => $this->point()->id])->assertOk();

        // Quem só analisa não entrega.
        $this->postJson("/api/v1/admin/recovery-requests/{$code}/complete", ['identity_verified' => true])->assertForbidden();

        Sanctum::actingAs($counter = $this->counter());
        $this->postJson("/api/v1/admin/recovery-requests/{$code}/complete", [])->assertUnprocessable()->assertJsonValidationErrors('identity_verified');
        $this->postJson("/api/v1/admin/recovery-requests/{$code}/complete", ['identity_verified' => false])->assertUnprocessable();
        $this->postJson("/api/v1/admin/recovery-requests/{$code}/complete", ['identity_verified' => true])->assertOk();
        $this->assertSame($counter->id, RecoveryRequest::where('public_code', $code)->value('delivered_by_id'));
    }

    public function test_equipa_nao_analisa_o_proprio_pedido(): void
    {
        $reviewer = $this->reviewer();
        $code = $this->claim($reviewer, $this->publishedFound());

        Sanctum::actingAs($reviewer);
        $this->postJson("/api/v1/admin/recovery-requests/{$code}/start")->assertForbidden();
        $this->assertSame('pendente', $this->requestStatus($code));
    }

    public function test_conta_suspensa_da_equipa_nao_acede(): void
    {
        $staff = $this->staff(['validar_pedidos']);
        $staff->update(['is_active' => false]);

        Sanctum::actingAs($staff);
        $this->getJson('/api/v1/admin/recovery-requests')->assertForbidden();
    }

    // ----- Privacidade -----

    public function test_requerente_nunca_ve_os_dados_reais_do_achado(): void
    {
        $found = $this->publishedFound();
        $code = $this->claim($this->citizen(), $found);

        $body = $this->getJson("/api/v1/recovery-requests/{$code}")->assertOk()->getContent();
        $this->assertStringNotContainsString('Bengui', $body);
        $this->assertStringNotContainsString(self::NUMERO, $body);
        $this->assertStringContainsString('A*** Ben***', $body);

        $list = $this->getJson('/api/v1/me/recovery-requests')->assertOk()->assertJsonPath('data.meta.total', 1)->getContent();
        $this->assertStringNotContainsString('Bengui', $list);
    }

    public function test_equipa_ve_dados_reais_para_comparar_e_fica_registado(): void
    {
        $owner = $this->citizen();
        $lost = $this->lostRecord($owner);
        $found = $this->publishedFound();
        $code = $this->claim($owner, $found, ['lost_code' => $lost]);

        Sanctum::actingAs($this->reviewer());
        $response = $this->getJson("/api/v1/admin/recovery-requests/{$code}")->assertOk();

        $body = $response->getContent();
        $this->assertStringContainsString(self::NUMERO, $body);
        $this->assertStringContainsString('Resposta', $body);
        $this->assertSame($owner->email, $response->json('data.request.claimant.email'));

        $log = DB::table('activity_logs')->where('action', 'recovery.data_viewed')->first();
        $this->assertNotNull($log);
    }

    public function test_registo_de_actividades_nao_contem_respostas_nem_notas(): void
    {
        [$code] = $this->inAnalysis($reviewer = $this->reviewer());
        Sanctum::actingAs($reviewer);
        $this->postJson("/api/v1/admin/recovery-requests/{$code}/request-info", ['message' => 'Segredo de verificação'])->assertOk();

        $logs = DB::table('activity_logs')->where('action', 'like', 'recovery.%')->pluck('properties')->implode(' ');

        $this->assertStringNotContainsString('Resposta', $logs);
        $this->assertStringNotContainsString('Segredo', $logs);
        $this->assertStringNotContainsString('Bengui', $logs);
    }

    public function test_quem_valida_pedidos_pode_ver_a_imagem_original(): void
    {
        $found = Document::where('public_code', $this->publishedFound())->first();

        $this->assertTrue(Gate::forUser($this->reviewer())->allows('viewImage', $found));
        $this->assertFalse(Gate::forUser($this->counter())->allows('viewImage', $found));
        $this->assertFalse(Gate::forUser($this->citizen())->allows('viewImage', $found));
    }

    public function test_balcao_so_ve_o_minimo_necessario(): void
    {
        [$code] = $this->inAnalysis($reviewer = $this->reviewer());
        Sanctum::actingAs($reviewer);
        $this->postJson("/api/v1/admin/recovery-requests/{$code}/approve", ['collection_point_id' => $this->point()->id])->assertOk();

        Sanctum::actingAs($this->counter());
        $this->getJson('/api/v1/admin/deliveries')->assertOk()->assertJsonPath('data.meta.total', 1);

        $body = $this->getJson("/api/v1/admin/deliveries/{$code}")->assertOk()->getContent();
        $this->assertStringContainsString('A*** Ben***', $body);
        $this->assertStringNotContainsString(self::NUMERO, $body);
        $this->assertStringNotContainsString('Resposta', $body);
    }

    // ----- Pontos de recolha -----

    public function test_gestao_de_pontos_de_recolha(): void
    {
        $this->point(['name' => 'Posto Inactivo', 'is_active' => false]);
        $this->point(['name' => 'Posto Activo']);

        // Lista pública: só os activos.
        Sanctum::actingAs($this->citizen());
        $public = $this->getJson('/api/v1/meta/collection-points')->assertOk();
        $this->assertSame(['Posto Activo'], collect($public->json('data.collection_points'))->pluck('name')->all());

        // Sem permissão não se gere.
        $this->postJson('/api/v1/admin/collection-points', ['name' => 'X', 'address' => 'Y'])->assertForbidden();

        Sanctum::actingAs($this->staff(['gerir_pontos_recolha']));
        $this->postJson('/api/v1/admin/collection-points', [])->assertUnprocessable()->assertJsonValidationErrors(['name', 'address']);

        $created = $this->postJson('/api/v1/admin/collection-points', [
            'name' => 'Novo Posto', 'address' => 'Av. 4 de Fevereiro', 'opening_hours' => 'Seg-Sex 8h-15h',
        ])->assertCreated()->assertJsonPath('data.collection_point.is_active', true); // activo logo na resposta (não null)
        $id = $created->json('data.collection_point.id');

        $this->patchJson("/api/v1/admin/collection-points/{$id}", ['is_active' => false])
            ->assertOk()->assertJsonPath('data.collection_point.is_active', false);
        $this->getJson('/api/v1/admin/collection-points')->assertOk()->assertJsonCount(3, 'data.collection_points');

        $this->deleteJson("/api/v1/admin/collection-points/{$id}")->assertOk();
        $this->assertDatabaseMissing('collection_points', ['id' => $id]);
    }

    public function test_ponto_inactivo_nao_pode_ser_escolhido_nem_o_usado_eliminado(): void
    {
        [$code] = $this->inAnalysis($reviewer = $this->reviewer());
        $inactive = $this->point(['is_active' => false]);
        $active = $this->point();

        Sanctum::actingAs($reviewer);
        $this->postJson("/api/v1/admin/recovery-requests/{$code}/approve", ['collection_point_id' => $inactive->id])
            ->assertUnprocessable()->assertJsonValidationErrors('collection_point_id');
        $this->postJson("/api/v1/admin/recovery-requests/{$code}/approve", ['collection_point_id' => 99999])->assertUnprocessable();
        $this->postJson("/api/v1/admin/recovery-requests/{$code}/approve", ['collection_point_id' => $active->id])->assertOk();

        // Já usado em pedidos: desactiva-se, não se elimina.
        Sanctum::actingAs($this->staff(['gerir_pontos_recolha']));
        $this->deleteJson("/api/v1/admin/collection-points/{$active->id}")->assertStatus(409);
    }

    public function test_transicoes_invalidas_sao_recusadas(): void
    {
        $code = $this->claim($this->citizen(), $this->publishedFound());
        Sanctum::actingAs($reviewer = $this->reviewer());

        // Pendente não se aprova sem passar pela análise (rejeitar logo é possível).
        $this->postJson("/api/v1/admin/recovery-requests/{$code}/approve", ['collection_point_id' => $this->point()->id])->assertStatus(409);

        $this->postJson("/api/v1/admin/recovery-requests/{$code}/start")->assertOk();
        $this->postJson("/api/v1/admin/recovery-requests/{$code}/start")->assertStatus(409);

        // Só se responde a um pedido de informação que existe.
        $claimant = RecoveryRequest::where('public_code', $code)->first()->claimant;
        Sanctum::actingAs($claimant);
        $this->postJson("/api/v1/recovery-requests/{$code}/respond", ['message' => 'Olá'])->assertStatus(409);
        $this->assertSame($reviewer->id, RecoveryRequest::where('public_code', $code)->value('reviewer_id'));
    }
}
