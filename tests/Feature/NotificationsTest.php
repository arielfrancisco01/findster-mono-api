<?php

namespace Tests\Feature;

use App\Enums\NotificationType;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Mail\NotificationMail;
use App\Models\CollectionPoint;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\DocumentTypeQuestion;
use App\Models\EmailDelivery;
use App\Models\Municipality;
use App\Models\RecoveryRequest;
use App\Models\User;
use App\Services\Notifications\EmailDispatcher;
use App\Services\Notifications\NotificationCatalog;
use App\Services\Notifications\Notifier;
use Database\Seeders\DocumentTypeSeeder;
use Database\Seeders\MunicipalitySeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Mail\MailManager;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

/** Notificações internas e por email (Fase 9). Dados inventados. */
class NotificationsTest extends TestCase
{
    use RefreshDatabase;

    private const NUMERO = '123456789LA012';

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MunicipalitySeeder::class);
        $this->seed(DocumentTypeSeeder::class);
    }

    // ----- Auxiliares -----

    private function citizen(array $attributes = []): User
    {
        return User::factory()->create($attributes);
    }

    private function staff(array $permissions): User
    {
        return User::factory()->create(['role' => UserRole::Operador, 'permissions' => $permissions]);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Administrador]);
    }

    private function typeId(): int
    {
        return DocumentType::where('slug', 'bilhete_identidade')->value('id');
    }

    /** Documento no estado pedido, com nome e número. */
    private function document(string $kind, string $status, ?User $owner = null, string $nome = 'Ana Bengui'): string
    {
        Sanctum::actingAs($owner ?? $this->citizen());
        $code = $this->postJson('/api/v1/documents', ['kind' => $kind, 'document_type_id' => $this->typeId()])->assertCreated()->json('data.document.code');

        $free = self::NUMERO === '' ? '' : $this->freeNumber($code, self::NUMERO);

        $this->patchJson("/api/v1/documents/{$code}", [
            'event_date' => now()->subDays(2)->toDateString(),
            'municipality_id' => Municipality::where('name', 'Viana')->value('id'),
            'neighbourhood' => 'Zango',
            'fields' => ['nome' => $nome, 'numero' => $free],
        ])->assertOk();

        Document::where('public_code', $code)->update(['status' => $status, 'published_at' => $status === 'publicado' ? now() : null]);

        return $code;
    }

    private function point(): CollectionPoint
    {
        return CollectionPoint::create(['name' => 'Balcão Secreto do Centro', 'address' => 'Rua Reservada, Luanda', 'is_active' => true]);
    }

    private function claim(User $claimant, string $foundCode): string
    {
        Sanctum::actingAs($claimant);
        $answers = DocumentTypeQuestion::where('document_type_id', $this->typeId())->where('is_active', true)->pluck('id')
            ->map(fn ($id) => ['question_id' => $id, 'answer' => 'Resposta'])->all();

        return $this->postJson('/api/v1/recovery-requests', ['found_code' => $foundCode, 'answers' => $answers])->assertCreated()->json('data.request.code');
    }

    /** Notificações internas de um utilizador, do tipo pedido. */
    private function inbox(User $user, ?string $type = null)
    {
        return DatabaseNotification::query()
            ->where('notifiable_id', $user->id)
            ->get()
            ->filter(fn ($n) => $type === null || $n->data['type'] === $type)
            ->values();
    }

    private function emails(User $user, ?string $type = null)
    {
        return EmailDelivery::query()->where('user_id', $user->id)->when($type, fn ($q) => $q->where('type', $type))->get();
    }

    // ----- Catálogo -----

    public function test_todos_os_tipos_tem_titulo_texto_e_ligacao_em_portugues(): void
    {
        $catalog = app(NotificationCatalog::class);
        $params = ['code' => 'R-1002', 'lost_code' => 'P-1004', 'found_code' => 'A-1003', 'date' => '31/12/2026'];

        foreach (NotificationType::cases() as $type) {
            $r = $catalog->render($type, $params);

            $this->assertNotSame('', $r['title'], $type->value);
            $this->assertNotSame('', $r['body'], $type->value);
            $this->assertStringNotContainsString('{', $r['body'], $type->value);
            $this->assertStringStartsWith('/', $r['url'], $type->value);
            $this->assertMatchesRegularExpression('/[a-zçãõáéíóú]/u', $r['body'], $type->value);
        }

        $this->assertSame('/cidadao/pedidos/R-1002', $catalog->render(NotificationType::RecoveryApproved, $params)['url']);
        $this->assertSame('/cidadao/documentos/P-1004', $catalog->render(NotificationType::MatchFound, $params)['url']);
        $this->assertSame('/admin/pedidos/R-1002', $catalog->render(NotificationType::StaffRecoveryNew, $params)['url']);
    }

    public function test_as_mensagens_so_levam_os_codigos_e_datas_e_nunca_outros_dados(): void
    {
        $catalog = app(NotificationCatalog::class);
        $params = [
            'code' => 'R-1002', 'lost_code' => 'P-1004', 'found_code' => 'A-1003', 'date' => '31/12/2026',
            // Dados que NUNCA podem sair, mesmo que alguém os passe por engano:
            'name' => 'Ana Bengui', 'numero' => self::NUMERO, 'reason' => 'Motivo escrito pela equipa', 'municipality' => 'Viana',
        ];

        foreach (NotificationType::cases() as $type) {
            $text = json_encode($catalog->render($type, $params), JSON_UNESCAPED_UNICODE);

            foreach (['Ana', 'Bengui', self::NUMERO, 'Motivo', 'Viana'] as $personal) {
                $this->assertStringNotContainsString($personal, $text, "{$type->value} deixa sair «{$personal}»");
            }
        }
    }

    public function test_falta_de_um_parametro_e_um_erro_e_nao_uma_mensagem_partida(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(NotificationCatalog::class)->render(NotificationType::RecoveryApproved, ['code' => 'R-1002']); // falta a data
    }

    public function test_so_os_tipos_de_cidadao_vao_por_email(): void
    {
        foreach (NotificationType::cases() as $type) {
            $this->assertSame(! str_starts_with($type->value, 'staff_'), $type->sendsEmail(), $type->value);
        }
    }

    // ----- Notifier -----

    public function test_um_utilizador_novo_ja_nasce_activo_e_com_emails_ligados(): void
    {
        // Sem recarregar da base de dados: os valores por omissão têm de existir no próprio objecto.
        $user = User::create(['name' => 'Nova Pessoa', 'email' => 'nova@exemplo.ao', 'password' => 'Palavra123', 'terms_accepted_at' => now()]);

        $this->assertTrue($user->is_active);
        $this->assertTrue($user->notify_by_email);
    }

    public function test_cria_a_notificacao_interna_e_o_email_na_caixa_de_saida(): void
    {
        $user = $this->citizen();

        app(Notifier::class)->notify($user, NotificationType::RecoverySubmitted, ['code' => 'R-1002']);

        $this->assertCount(1, $this->inbox($user, 'recovery_submitted'));
        $delivery = $this->emails($user)->first();
        $this->assertSame('pendente', $delivery->status);
        $this->assertSame(0, $delivery->attempts);
        $this->assertStringContainsString('R-1002', $delivery->body);
        $this->assertSame('/cidadao/pedidos/R-1002', $delivery->action_url);
    }

    public function test_equipa_so_recebe_notificacao_interna(): void
    {
        $staff = $this->staff(['validar_pedidos']);

        app(Notifier::class)->notify($staff, NotificationType::StaffRecoveryNew, ['code' => 'R-1002']);

        $this->assertCount(1, $this->inbox($staff));
        $this->assertCount(0, $this->emails($staff));
    }

    public function test_quem_desligou_os_emails_so_recebe_a_interna(): void
    {
        $user = $this->citizen(['notify_by_email' => false]);

        app(Notifier::class)->notify($user, NotificationType::RecoverySubmitted, ['code' => 'R-1002']);

        $this->assertCount(1, $this->inbox($user));
        $this->assertCount(0, $this->emails($user));
    }

    public function test_conta_suspensa_nao_recebe_nada_e_a_lista_nao_repete_pessoas(): void
    {
        $inactive = $this->citizen(['is_active' => false]);
        $active = $this->citizen();

        app(Notifier::class)->notify([$inactive, $active, $active], NotificationType::RecoverySubmitted, ['code' => 'R-1002']);

        $this->assertCount(0, $this->inbox($inactive));
        $this->assertCount(1, $this->inbox($active));
    }

    public function test_uma_falha_ao_notificar_nunca_rebenta_a_operacao(): void
    {
        $user = $this->citizen();

        app(Notifier::class)->notify($user, NotificationType::RecoveryApproved, ['code' => 'R-1002']); // falta a data: erro interno

        $this->assertCount(0, $this->inbox($user));
        $this->assertSame(0, EmailDelivery::count());
    }

    public function test_equipa_com_uma_permissao_so_inclui_activos_com_essa_permissao_e_administradores(): void
    {
        $with = $this->staff(['validar_pedidos', 'confirmar_entregas']);
        $without = $this->staff(['confirmar_entregas']);
        $inactive = $this->staff(['validar_pedidos']);
        $inactive->update(['is_active' => false]);
        $admin = $this->admin();
        $citizen = $this->citizen();

        $ids = app(Notifier::class)->staffWith(Permission::ValidarPedidos)->pluck('id')->all();

        $this->assertEqualsCanonicalizing([$with->id, $admin->id], $ids);
        $this->assertNotContains($without->id, $ids);
        $this->assertNotContains($citizen->id, $ids);
    }

    // ----- Ligação aos acontecimentos -----

    public function test_correspondencia_avisa_o_dono_do_perdido_e_nao_quem_achou(): void
    {
        $finder = $this->citizen();
        $owner = $this->citizen();
        $found = $this->document('found', 'publicado', $finder, 'Pedro Quimbanda'); // nome diferente: correspondência «provável»

        Sanctum::actingAs($owner);
        $lost = $this->document('lost', 'rascunho_inexistente_nao_usado', $owner);
        Document::where('public_code', $lost)->update(['status' => 'pendente']);
        $this->postJson("/api/v1/documents/{$lost}/submit", ['truthful' => true])->assertOk();

        $notification = $this->inbox($owner, 'match_found')->first();
        $this->assertNotNull($notification);
        $this->assertStringContainsString($lost, $notification->data['body']);
        $this->assertStringContainsString($found, $notification->data['body']);
        $this->assertCount(1, $this->emails($owner, 'match_found'));

        // Quem achou o documento não é avisado, e nada leva dados pessoais.
        $this->assertCount(0, $this->inbox($finder));
        $text = json_encode(DB::table('notifications')->get()).json_encode(DB::table('email_deliveries')->get());
        foreach (['Bengui', 'Quimbanda', self::NUMERO] as $personal) {
            $this->assertStringNotContainsString($personal, $text);
        }
    }

    public function test_novo_pedido_avisa_o_requerente_e_a_equipa_certa(): void
    {
        $found = $this->document('found', 'publicado');
        $reviewer = $this->staff(['validar_pedidos']);
        $other = $this->staff(['confirmar_entregas']);
        $inactive = $this->staff(['validar_pedidos']);
        $inactive->update(['is_active' => false]);
        $claimant = $this->citizen();

        $code = $this->claim($claimant, $found);

        $this->assertCount(1, $this->inbox($claimant, 'recovery_submitted'));
        $this->assertCount(1, $this->emails($claimant, 'recovery_submitted'));
        $this->assertCount(1, $this->inbox($reviewer, 'staff_recovery_new'));
        $this->assertStringContainsString($code, $this->inbox($reviewer)->first()->data['body']);
        $this->assertCount(0, $this->emails($reviewer)); // a equipa não recebe emails
        $this->assertCount(0, $this->inbox($other));
        $this->assertCount(0, $this->inbox($inactive));
    }

    public function test_a_equipa_que_e_tambem_requerente_nao_se_avisa_a_si_propria(): void
    {
        $found = $this->document('found', 'publicado');
        $reviewer = $this->staff(['validar_pedidos']);

        $this->claim($reviewer, $found);

        $this->assertCount(0, $this->inbox($reviewer, 'staff_recovery_new'));
        $this->assertCount(1, $this->inbox($reviewer, 'recovery_submitted'));
    }

    public function test_pedido_de_informacao_e_resposta_avisam_quem_tem_de_agir(): void
    {
        $found = $this->document('found', 'publicado');
        $claimant = $this->citizen();
        $code = $this->claim($claimant, $found);
        $reviewer = $this->staff(['validar_pedidos']);

        Sanctum::actingAs($reviewer);
        $this->postJson("/api/v1/admin/recovery-requests/{$code}/start")->assertOk();
        $this->postJson("/api/v1/admin/recovery-requests/{$code}/request-info", ['message' => 'Texto livre da equipa que não pode sair.'])->assertOk();

        $this->assertCount(1, $this->inbox($claimant, 'recovery_info_requested'));
        $this->assertCount(1, $this->emails($claimant, 'recovery_info_requested'));
        $this->assertStringNotContainsString('Texto livre', json_encode(DB::table('notifications')->get()).json_encode(DB::table('email_deliveries')->get()));

        Sanctum::actingAs($claimant);
        $this->postJson("/api/v1/recovery-requests/{$code}/respond", ['message' => 'A minha resposta.'])->assertOk();

        $this->assertCount(1, $this->inbox($reviewer, 'staff_recovery_info_received')); // o analista atribuído
    }

    public function test_aprovacao_avisa_o_requerente_com_o_prazo_e_o_balcao_sem_revelar_o_local(): void
    {
        $found = $this->document('found', 'publicado');
        $claimant = $this->citizen();
        $code = $this->claim($claimant, $found);
        $reviewer = $this->staff(['validar_pedidos']);
        $counter = $this->staff(['confirmar_entregas']);

        Sanctum::actingAs($reviewer);
        $this->postJson("/api/v1/admin/recovery-requests/{$code}/start")->assertOk();
        $this->postJson("/api/v1/admin/recovery-requests/{$code}/approve", ['collection_point_id' => $this->point()->id])->assertOk();

        $approved = $this->inbox($claimant, 'recovery_approved')->first();
        $this->assertStringContainsString(now()->addDays(15)->format('d/m/Y'), $approved->data['body']);
        $this->assertCount(1, $this->inbox($counter, 'staff_delivery_pending'));

        // O ponto de recolha vê-se dentro da plataforma, não no email.
        $text = json_encode(DB::table('notifications')->get()).json_encode(DB::table('email_deliveries')->get());
        $this->assertStringNotContainsString('Balcão Secreto', $text);
        $this->assertStringNotContainsString('Rua Reservada', $text);
    }

    public function test_rejeicao_avisa_sem_levar_o_motivo(): void
    {
        $found = $this->document('found', 'publicado');
        $claimant = $this->citizen();
        $code = $this->claim($claimant, $found);

        Sanctum::actingAs($this->staff(['validar_pedidos']));
        $this->postJson("/api/v1/admin/recovery-requests/{$code}/reject", ['reason' => 'Motivo secreto da equipa de análise.'])->assertOk();

        $this->assertCount(1, $this->inbox($claimant, 'recovery_rejected'));
        $this->assertStringNotContainsString('secreto', json_encode(DB::table('notifications')->get()).json_encode(DB::table('email_deliveries')->get()));
    }

    public function test_entrega_avisa_o_requerente_quem_achou_e_encerra_os_outros_pedidos_com_aviso(): void
    {
        $finder = $this->citizen();
        $found = $this->document('found', 'publicado', $finder);
        $winner = $this->citizen();
        $loser = $this->citizen();
        $winnerCode = $this->claim($winner, $found);
        $loserCode = $this->claim($loser, $found);

        Sanctum::actingAs($reviewer = $this->staff(['validar_pedidos']));
        $this->postJson("/api/v1/admin/recovery-requests/{$winnerCode}/start")->assertOk();
        $this->postJson("/api/v1/admin/recovery-requests/{$winnerCode}/approve", ['collection_point_id' => $this->point()->id])->assertOk();

        Sanctum::actingAs($this->staff(['confirmar_entregas']));
        $this->postJson("/api/v1/admin/recovery-requests/{$winnerCode}/complete", ['identity_verified' => true])->assertOk();

        $this->assertCount(1, $this->inbox($winner, 'recovery_completed'));
        $this->assertCount(1, $this->inbox($finder, 'found_returned'));
        $this->assertCount(1, $this->emails($finder, 'found_returned'));
        $this->assertCount(1, $this->inbox($loser, 'recovery_closed_delivered'));
        $this->assertNotNull(RecoveryRequest::where('public_code', $loserCode)->first());
    }

    public function test_o_que_o_proprio_requerente_faz_nao_o_avisa_mas_a_expiracao_sim(): void
    {
        $found = $this->document('found', 'publicado');
        $canceller = $this->citizen();
        $cancelCode = $this->claim($canceller, $found);

        Sanctum::actingAs($canceller);
        $this->postJson("/api/v1/recovery-requests/{$cancelCode}/cancel")->assertOk();
        $this->assertCount(0, $this->inbox($canceller, 'recovery_expired'));
        $this->assertCount(1, $this->inbox($canceller)); // só a confirmação do pedido

        // Expiração (sistema): avisa.
        $found2 = $this->document('found', 'publicado');
        $claimant = $this->citizen();
        $code = $this->claim($claimant, $found2);
        Sanctum::actingAs($this->staff(['validar_pedidos']));
        $this->postJson("/api/v1/admin/recovery-requests/{$code}/start")->assertOk();
        $this->postJson("/api/v1/admin/recovery-requests/{$code}/approve", ['collection_point_id' => $this->point()->id])->assertOk();
        RecoveryRequest::where('public_code', $code)->update(['collect_until' => now()->subDay()->toDateString()]);

        $this->artisan('recovery:expire')->assertSuccessful();

        $this->assertCount(1, $this->inbox($claimant, 'recovery_expired'));
        $this->assertCount(1, $this->emails($claimant, 'recovery_expired'));
    }

    public function test_achado_que_fica_em_verificacao_avisa_a_equipa_que_analisa(): void
    {
        config(['ocr.review_unrecognised_type' => true]);

        $reviewer = $this->staff(['analisar_documentos']);
        $notReviewer = $this->staff(['validar_pedidos']);
        $finder = $this->citizen();

        Sanctum::actingAs($finder);
        $code = $this->postJson('/api/v1/documents', ['kind' => 'found', 'document_type_id' => $this->typeId()])->json('data.document.code');
        $this->post("/api/v1/documents/{$code}/image", ['image' => UploadedFile::fake()->createWithContent('d.png', base64_decode(self::PNG))], ['Accept' => 'application/json'])->assertCreated();
        $this->patchJson("/api/v1/documents/{$code}", [
            'event_date' => now()->subDay()->toDateString(), 'municipality_id' => Municipality::where('name', 'Viana')->value('id'),
            'neighbourhood' => 'Zango', 'fields' => ['nome' => 'Ana Bengui', 'numero' => self::NUMERO],
        ])->assertOk();
        $this->postJson("/api/v1/documents/{$code}/submit", ['truthful' => true])->assertOk()->assertJsonPath('data.document.status', 'em_verificacao');

        $this->assertCount(1, $this->inbox($reviewer, 'staff_document_needs_review'));
        $this->assertStringContainsString($code, $this->inbox($reviewer)->first()->data['body']);
        $this->assertCount(0, $this->inbox($notReviewer));
        $this->assertCount(0, $this->inbox($finder));
    }

    public function test_aprovar_ou_rejeitar_um_achado_avisa_quem_o_registou(): void
    {
        $approved = $this->document('found', 'em_verificacao', $owner = $this->citizen());
        $rejected = $this->document('found', 'em_verificacao', $owner2 = $this->citizen());

        Sanctum::actingAs($this->staff(['analisar_documentos']));
        $this->postJson("/api/v1/admin/documents/{$approved}/approve")->assertOk();
        $this->postJson("/api/v1/admin/documents/{$rejected}/reject", ['reason' => 'Motivo privado da revisão.'])->assertOk();

        $this->assertCount(1, $this->inbox($owner, 'document_published'));
        $this->assertCount(1, $this->emails($owner, 'document_published'));
        $this->assertCount(1, $this->inbox($owner2, 'document_rejected'));
        $this->assertStringNotContainsString('privado', json_encode(DB::table('notifications')->get()).json_encode(DB::table('email_deliveries')->get()));
    }

    // ----- Lembrete do prazo -----

    public function test_lembrete_do_prazo_e_enviado_uma_so_vez_e_so_a_quem_esta_na_janela(): void
    {
        $inWindow = $this->approvedRequest(now()->addDays(2));
        $later = $this->approvedRequest(now()->addDays(10));
        $past = $this->approvedRequest(now()->subDay());

        $this->artisan('notifications:remind-collection')->assertSuccessful();
        $this->artisan('notifications:remind-collection')->assertSuccessful(); // não repete

        $this->assertCount(1, $this->inbox($inWindow->claimant, 'collect_reminder'));
        $this->assertCount(1, $this->emails($inWindow->claimant, 'collect_reminder'));
        $this->assertStringContainsString(now()->addDays(2)->format('d/m/Y'), $this->inbox($inWindow->claimant, 'collect_reminder')->first()->data['body']);
        $this->assertNotNull($inWindow->fresh()->reminder_sent_at);
        $this->assertCount(0, $this->inbox($later->claimant, 'collect_reminder'));
        $this->assertCount(0, $this->inbox($past->claimant, 'collect_reminder'));
    }

    public function test_lembrete_pode_ser_desligado_nas_definicoes(): void
    {
        // Termina hoje: com o lembrete ligado (até 0 dias) seria apanhado; desligado, não pode ser.
        $request = $this->approvedRequest(now());
        config(['notifications.collect_reminder_days' => 0]);

        $this->artisan('notifications:remind-collection')->assertSuccessful();

        $this->assertCount(0, $this->inbox($request->claimant, 'collect_reminder'));
        $this->assertNull($request->fresh()->reminder_sent_at);
    }

    private function approvedRequest($until): RecoveryRequest
    {
        $claimant = $this->citizen();
        $request = RecoveryRequest::forceCreate([
            'found_document_id' => Document::where('public_code', $this->document('found', 'em_recuperacao'))->value('id'),
            'claimant_id' => $claimant->id, 'status' => 'aprovado', 'collect_until' => $until->toDateString(),
        ]);
        $request->update(['public_code' => 'R-'.(1000 + $request->id)]);

        return $request->load('claimant');
    }

    // ----- Envio de emails -----

    private function delivery(User $user, array $override = []): EmailDelivery
    {
        return EmailDelivery::create($override + [
            'user_id' => $user->id, 'type' => 'recovery_submitted', 'subject' => 'Pedido de recuperação recebido',
            'body' => 'O seu pedido R-1002 foi recebido.', 'action_url' => '/cidadao/pedidos/R-1002',
            'status' => 'pendente', 'next_attempt_at' => now(),
        ]);
    }

    public function test_envia_o_email_em_portugues_com_ligacao_e_sem_dados_pessoais(): void
    {
        Mail::fake();
        config(['findster.frontend_url' => 'https://findster.exemplo.ao']);
        $user = $this->citizen(['email' => 'maria@exemplo.ao', 'name' => 'Maria Silva']);
        $delivery = $this->delivery($user);

        $this->artisan('notifications:send')->assertSuccessful();

        Mail::assertSent(NotificationMail::class, function (NotificationMail $mail) use ($user) {
            $html = $mail->render();

            return $mail->hasTo($user->email)
                && $mail->envelope()->subject === 'Findster: Pedido de recuperação recebido'
                && $mail->actionUrl === 'https://findster.exemplo.ao/cidadao/pedidos/R-1002'
                && str_contains($html, 'O seu pedido R-1002 foi recebido.')
                && str_contains($html, 'Abrir no Findster')
                && str_contains($html, 'não inclui nomes, números de documentos')
                && ! str_contains($html, 'Maria Silva');
        });

        $delivery->refresh();
        $this->assertSame('enviado', $delivery->status);
        $this->assertSame(1, $delivery->attempts);
        $this->assertNotNull($delivery->sent_at);
        $this->assertNull($delivery->next_attempt_at);
    }

    public function test_o_email_tem_o_nome_da_aplicacao_e_o_rodape_em_portugues(): void
    {
        app()->setLocale('pt');
        config(['app.name' => 'Findster']);

        $html = (new NotificationMail('Pedido aprovado', 'Pedido aprovado', 'O seu pedido R-1002 foi aprovado.', null))->render();

        $this->assertStringContainsString('Todos os direitos reservados.', $html);
        $this->assertStringNotContainsString('All rights reserved', $html);
        $this->assertStringContainsString('Findster', $html);
        $this->assertStringNotContainsString('Abrir no Findster', $html); // sem ligação, sem botão
    }

    public function test_so_envia_o_que_ja_e_devido_e_respeita_o_tamanho_do_lote(): void
    {
        Mail::fake();
        $user = $this->citizen();
        foreach (range(1, 5) as $i) {
            $this->delivery($user);
        }
        $this->delivery($user, ['next_attempt_at' => now()->addHour()]); // ainda não é devido

        config(['notifications.batch_size' => 2]);
        $this->artisan('notifications:send')->assertSuccessful();
        $this->assertSame(2, EmailDelivery::where('status', 'enviado')->count());

        config(['notifications.batch_size' => 50]);
        $this->artisan('notifications:send')->assertSuccessful();
        $this->assertSame(5, EmailDelivery::where('status', 'enviado')->count());
        $this->assertSame(1, EmailDelivery::where('status', 'pendente')->count());

        // Um segundo envio não repete o que já foi enviado.
        $this->artisan('notifications:send')->assertSuccessful();
        Mail::assertSentCount(5);
    }

    public function test_falha_volta_a_tentar_com_espera_crescente_e_acaba_em_falhado(): void
    {
        config(['notifications.max_attempts' => 3]);
        Mail::shouldReceive('to')->andThrow(new RuntimeException('Ligação recusada para maria@exemplo.ao'));

        $delivery = $this->delivery($this->citizen(['email' => 'maria@exemplo.ao']));

        // 1.ª tentativa: falha, repete daqui a 1 minuto.
        $this->artisan('notifications:send')->assertSuccessful();
        $delivery->refresh();
        $this->assertSame(['pendente', 1], [$delivery->status, $delivery->attempts]);
        $this->assertEqualsWithDelta(60, now()->diffInSeconds($delivery->next_attempt_at, false), 2);
        $this->assertSame('RuntimeException: Ligação recusada para [email]', $delivery->last_error); // sem o endereço

        // Antes de passar a espera, não volta a tentar.
        $this->artisan('notifications:send')->assertSuccessful();
        $this->assertSame(1, $delivery->fresh()->attempts);

        // 2.ª tentativa: repete daqui a 5 minutos.
        $this->travel(2)->minutes();
        $this->artisan('notifications:send')->assertSuccessful();
        $delivery->refresh();
        $this->assertSame(['pendente', 2], [$delivery->status, $delivery->attempts]);
        $this->assertEqualsWithDelta(300, now()->diffInSeconds($delivery->next_attempt_at, false), 2);

        // 3.ª tentativa: esgotou, fica «falhado» e regista-se.
        $this->travel(6)->minutes();
        $this->artisan('notifications:send')->assertSuccessful();
        $delivery->refresh();
        $this->assertSame(['falhado', 3], [$delivery->status, $delivery->attempts]);
        $this->assertNull($delivery->next_attempt_at);
        $this->assertStringNotContainsString('@', $delivery->last_error);

        $log = DB::table('activity_logs')->where('action', 'notification.email_failed')->first();
        $this->assertSame(['type' => 'recovery_submitted', 'attempts' => 3], json_decode($log->properties, true));

        // Já não se tenta mais.
        $this->travel(1)->days();
        $this->artisan('notifications:send')->assertSuccessful();
        $this->assertSame(3, $delivery->fresh()->attempts);
    }

    public function test_uma_falha_passageira_acaba_por_ser_enviada(): void
    {
        Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('Servidor ocupado'));
        $delivery = $this->delivery($this->citizen());

        $this->artisan('notifications:send')->assertSuccessful();
        $this->assertSame('pendente', $delivery->fresh()->status);

        // O servidor recupera.
        \Mockery::close();
        Mail::swap(new MailManager($this->app));
        Mail::fake();

        $this->travel(2)->minutes();
        $this->artisan('notifications:send')->assertSuccessful();

        $delivery->refresh();
        $this->assertSame(['enviado', 2, null], [$delivery->status, $delivery->attempts, $delivery->last_error]);
    }

    public function test_duas_execucoes_sobrepostas_nao_enviam_o_mesmo_email_duas_vezes(): void
    {
        Mail::fake();
        $delivery = $this->delivery($this->citizen());

        // A execução A leu o email; antes de o enviar, a execução B já o reservou (as tentativas subiram).
        $stale = EmailDelivery::with('user')->find($delivery->id);
        EmailDelivery::whereKey($delivery->id)->update(['attempts' => 1]);

        $attempt = new \ReflectionMethod(EmailDispatcher::class, 'attempt');
        $result = $attempt->invoke(app(EmailDispatcher::class), $stale);

        $this->assertNull($result); // A desiste: não envia
        Mail::assertNothingSent();
        $this->assertSame(1, $delivery->fresh()->attempts); // e não mexe no que B está a tratar
    }

    public function test_cancela_se_a_pessoa_desligou_os_emails_ou_a_conta_foi_suspensa(): void
    {
        Mail::fake();
        $optedOut = $this->citizen();
        $suspended = $this->citizen();
        $a = $this->delivery($optedOut);
        $b = $this->delivery($suspended);

        $optedOut->update(['notify_by_email' => false]);
        $suspended->update(['is_active' => false]);

        $this->artisan('notifications:send')->assertSuccessful();

        $this->assertSame('cancelado', $a->fresh()->status);
        $this->assertSame('cancelado', $b->fresh()->status);
        Mail::assertNothingSent();
    }

    public function test_limpa_os_erros_antes_de_guardar(): void
    {
        $e = new RuntimeException("Erro com  joao.silva+x@mail.exemplo.co.ao \n e   outro@x.ao ".str_repeat('a', 400));

        $clean = EmailDispatcher::sanitize($e);

        $this->assertStringNotContainsString('@', $clean);
        $this->assertStringContainsString('[email]', $clean);
        $this->assertLessThanOrEqual(250, mb_strlen($clean));
        $this->assertStringStartsWith('RuntimeException: Erro com [email] e [email]', $clean);
    }

    // ----- Administração dos emails -----

    public function test_administrador_ve_os_emails_com_contagens_sem_expor_o_texto_nem_o_endereco(): void
    {
        $user = $this->citizen(['email' => 'maria@exemplo.ao']);
        $this->delivery($user);
        $failed = $this->delivery($user, ['status' => 'falhado', 'attempts' => 5, 'last_error' => 'RuntimeException: x', 'next_attempt_at' => null]);
        $this->delivery($user, ['status' => 'enviado', 'next_attempt_at' => null]);

        $this->getJson('/api/v1/admin/notification-deliveries')->assertUnauthorized();
        foreach ([$this->citizen(), $this->staff(['analisar_documentos', 'validar_pedidos'])] as $other) {
            Sanctum::actingAs($other);
            $this->getJson('/api/v1/admin/notification-deliveries')->assertForbidden();
        }

        Sanctum::actingAs($this->admin());
        $response = $this->getJson('/api/v1/admin/notification-deliveries')->assertOk()
            ->assertJsonPath('data.meta.total', 3)
            ->assertJsonPath('data.counts', ['pendente' => 1, 'enviado' => 1, 'falhado' => 1, 'cancelado' => 0]);

        $this->assertStringNotContainsString('maria@exemplo.ao', $response->getContent());
        $this->assertStringNotContainsString('O seu pedido R-1002', $response->getContent());

        $this->getJson('/api/v1/admin/notification-deliveries?status=falhado')->assertJsonPath('data.meta.total', 1)->assertJsonPath('data.items.0.id', $failed->id);
        $this->getJson('/api/v1/admin/notification-deliveries?type=outro')->assertJsonPath('data.meta.total', 0);
        $this->getJson('/api/v1/admin/notification-deliveries?status=inventado')->assertOk()->assertJsonPath('data.meta.total', 3);
    }

    public function test_so_se_reenviam_os_falhados(): void
    {
        $user = $this->citizen();
        $failed = $this->delivery($user, ['status' => 'falhado', 'attempts' => 5, 'last_error' => 'x', 'next_attempt_at' => null]);
        $sent = $this->delivery($user, ['status' => 'enviado', 'next_attempt_at' => null]);

        Sanctum::actingAs($this->citizen());
        $this->postJson("/api/v1/admin/notification-deliveries/{$failed->id}/retry")->assertForbidden();

        Sanctum::actingAs($this->admin());
        $this->postJson("/api/v1/admin/notification-deliveries/{$sent->id}/retry")->assertStatus(409);
        $this->postJson("/api/v1/admin/notification-deliveries/{$failed->id}/retry")->assertOk()->assertJsonPath('data.delivery.status', 'pendente');

        $failed->refresh();
        $this->assertSame(['pendente', 0, null], [$failed->status, $failed->attempts, $failed->last_error]);
        $this->assertSame(1, DB::table('activity_logs')->where('action', 'notification.email_retried')->count());

        Mail::fake();
        $this->artisan('notifications:send')->assertSuccessful();
        $this->assertSame('enviado', $failed->fresh()->status);
    }

    public function test_email_de_teste_vai_para_o_proprio_administrador_e_falha_sem_expor_dados(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Administrador, 'email' => 'admin@exemplo.ao']);

        Sanctum::actingAs($this->citizen());
        $this->postJson('/api/v1/admin/notifications/test-email')->assertForbidden();

        Sanctum::actingAs($admin);
        Mail::fake();
        $this->postJson('/api/v1/admin/notifications/test-email')->assertOk();
        Mail::assertSent(NotificationMail::class, fn ($m) => $m->hasTo('admin@exemplo.ao') && $m->envelope()->subject === 'Findster: Email de teste');

        Mail::swap(new MailManager($this->app));
        Mail::shouldReceive('to')->andThrow(new RuntimeException('Autenticação recusada para admin@exemplo.ao'));
        $response = $this->postJson('/api/v1/admin/notifications/test-email')->assertStatus(502);

        $this->assertStringContainsString('Autenticação recusada', $response->json('message'));
        $this->assertStringNotContainsString('admin@exemplo.ao', $response->getContent());
    }

    // ----- Notificações internas (API) -----

    public function test_cada_pessoa_ve_e_gere_so_as_suas_notificacoes(): void
    {
        $user = $this->citizen();
        $other = $this->citizen();
        $notifier = app(Notifier::class);
        $notifier->notify($user, NotificationType::RecoverySubmitted, ['code' => 'R-1001']);
        $notifier->notify($user, NotificationType::RecoveryInfoRequested, ['code' => 'R-1001']);
        $notifier->notify($other, NotificationType::RecoverySubmitted, ['code' => 'R-2002']);

        $this->getJson('/api/v1/me/notifications')->assertUnauthorized();

        Sanctum::actingAs($user);
        $list = $this->getJson('/api/v1/me/notifications')->assertOk()->assertJsonPath('data.meta.total', 2);
        $this->assertStringNotContainsString('R-2002', $list->getContent());
        $this->assertEqualsCanonicalizing(['id', 'type', 'title', 'body', 'url', 'is_read', 'read_at', 'created_at'], array_keys($list->json('data.items.0')));

        $this->getJson('/api/v1/me/notifications/unread-count')->assertOk()->assertJsonPath('data.unread', 2);

        $first = $list->json('data.items.0.id');
        $this->postJson("/api/v1/me/notifications/{$first}/read")->assertOk()->assertJsonPath('data.unread', 1);
        $this->getJson('/api/v1/me/notifications?unread=1')->assertJsonPath('data.meta.total', 1);
        $this->getJson('/api/v1/me/notifications')->assertJsonPath('data.meta.total', 2); // a lida continua na lista

        // Não se mexe nas dos outros (para quem tenta, nem existem).
        $theirs = $this->inbox($other)->first()->id;
        $this->postJson("/api/v1/me/notifications/{$theirs}/read")->assertNotFound();
        $this->assertNull($this->inbox($other)->first()->read_at);

        $this->postJson('/api/v1/me/notifications/read-all')->assertOk()->assertJsonPath('data.unread', 0);
        $this->assertNull(DatabaseNotification::find($theirs)->read_at);
    }

    public function test_a_equipa_tem_as_suas_notificacoes_internas_na_mesma_api(): void
    {
        $staff = $this->staff(['validar_pedidos']);
        app(Notifier::class)->notify($staff, NotificationType::StaffRecoveryNew, ['code' => 'R-1001']);

        Sanctum::actingAs($staff);
        $this->getJson('/api/v1/me/notifications')->assertOk()
            ->assertJsonPath('data.items.0.type', 'staff_recovery_new')
            ->assertJsonPath('data.items.0.url', '/admin/pedidos/R-1001');
    }

    public function test_o_cidadao_liga_e_desliga_os_emails_no_perfil(): void
    {
        $user = $this->citizen();
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/me')->assertJsonPath('data.user.notify_by_email', true);

        $this->patchJson('/api/v1/me', ['name' => $user->name, 'notify_by_email' => false])->assertOk()->assertJsonPath('data.user.notify_by_email', false);
        $this->patchJson('/api/v1/me', ['name' => $user->name, 'notify_by_email' => 'talvez'])->assertUnprocessable()->assertJsonValidationErrors('notify_by_email');

        // Sem emails, só fica a notificação interna.
        app(Notifier::class)->notify($user->fresh(), NotificationType::RecoverySubmitted, ['code' => 'R-1001']);
        $this->assertCount(1, $this->inbox($user));
        $this->assertCount(0, $this->emails($user));

        // E ao voltar a ligar, volta a receber.
        $this->patchJson('/api/v1/me', ['name' => $user->name, 'notify_by_email' => true])->assertOk();
        app(Notifier::class)->notify($user->fresh(), NotificationType::RecoverySubmitted, ['code' => 'R-1002']);
        $this->assertCount(1, $this->emails($user));
    }

    // ----- Retenção e agendamento -----

    public function test_apaga_o_que_e_antigo_e_guarda_o_recente(): void
    {
        $user = $this->citizen();
        $notifier = app(Notifier::class);
        foreach (['R-1', 'R-2', 'R-3', 'R-4'] as $code) {
            $notifier->notify($user, NotificationType::RecoverySubmitted, ['code' => $code]);
        }
        $all = DatabaseNotification::orderBy('created_at')->orderBy('id')->get()->values();

        $all[0]->update(['read_at' => now()->subDays(100), 'created_at' => now()->subDays(100)]); // lida há muito: apaga
        $all[1]->update(['read_at' => now()->subDays(10)]);                                       // lida há pouco: fica
        $all[2]->update(['created_at' => now()->subDays(400)]);                                   // por ler há mais de um ano: apaga
        // $all[3]: por ler e recente: fica

        $sent = $this->delivery($user, ['status' => 'enviado', 'next_attempt_at' => null]);
        $sent->forceFill(['updated_at' => now()->subDays(40)])->save();
        $failed = $this->delivery($user, ['status' => 'falhado', 'next_attempt_at' => null]);
        $failed->forceFill(['updated_at' => now()->subDays(40)])->save(); // falhado há 40 dias: fica (90)
        $pending = $this->delivery($user);
        $pending->forceFill(['updated_at' => now()->subDays(400)])->save(); // pendente nunca se apaga

        $this->artisan('notifications:prune')->assertSuccessful();

        $this->assertSame(2, DatabaseNotification::count());
        $this->assertNull(EmailDelivery::find($sent->id));
        $this->assertNotNull(EmailDelivery::find($failed->id));
        $this->assertNotNull(EmailDelivery::find($pending->id));
    }

    public function test_os_comandos_estao_agendados(): void
    {
        $commands = collect(app(Schedule::class)->events())->map(fn ($e) => $e->command)->implode(' | ');

        foreach (['notifications:send', 'notifications:remind-collection', 'notifications:prune'] as $command) {
            $this->assertStringContainsString($command, $commands);
        }
    }

    public function test_as_definicoes_das_notificacoes_sao_editaveis_e_aplicam_se(): void
    {
        Sanctum::actingAs($this->admin());

        $this->patchJson('/api/v1/admin/settings', ['values' => [
            'notifications.max_attempts' => 2, 'notifications.batch_size' => 10, 'notifications.collect_reminder_days' => 5,
        ]])->assertOk();

        $this->assertSame([2, 10, 5], [config('notifications.max_attempts'), config('notifications.batch_size'), config('notifications.collect_reminder_days')]);

        $this->patchJson('/api/v1/admin/settings', ['values' => ['notifications.max_attempts' => 0]])->assertUnprocessable();
        $this->patchJson('/api/v1/admin/settings', ['values' => ['notifications.collect_reminder_days' => 15]])->assertUnprocessable();
    }
}
