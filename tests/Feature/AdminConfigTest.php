<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\DocumentTypeQuestion;
use App\Models\Municipality;
use App\Models\RecoveryAnswer;
use App\Models\RecoveryRequest;
use App\Models\User;
use App\Support\DocumentNumber;
use Database\Seeders\DocumentTypeSeeder;
use Database\Seeders\MunicipalitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Tipos de documento (formato do número, activação) e perguntas de verificação, geridos pelo Administrador. */
class AdminConfigTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MunicipalitySeeder::class);
        $this->seed(DocumentTypeSeeder::class);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Administrador]);
    }

    private function type(string $slug): DocumentType
    {
        return DocumentType::with('fields')->where('slug', $slug)->firstOrFail();
    }

    private function patchType(string $slug, array $body)
    {
        return $this->patchJson('/api/v1/admin/document-types/'.$this->type($slug)->id, $body);
    }

    // ----- Acesso -----

    public function test_so_o_administrador_gere_tipos_e_perguntas(): void
    {
        $type = $this->type('passaporte');
        $question = $type->questions()->first();

        $this->getJson('/api/v1/admin/document-types')->assertUnauthorized();

        foreach ([User::factory()->create(), User::factory()->create(['role' => UserRole::Operador, 'permissions' => ['analisar_documentos', 'validar_pedidos']])] as $user) {
            Sanctum::actingAs($user);
            $this->getJson('/api/v1/admin/document-types')->assertForbidden();
            $this->patchJson("/api/v1/admin/document-types/{$type->id}", ['name' => 'Outro nome'])->assertForbidden();
            $this->getJson("/api/v1/admin/document-types/{$type->id}/questions")->assertForbidden();
            $this->postJson("/api/v1/admin/document-types/{$type->id}/questions", ['question' => 'Uma pergunta nova?'])->assertForbidden();
            $this->patchJson("/api/v1/admin/verification-questions/{$question->id}", ['is_active' => false])->assertForbidden();
            $this->deleteJson("/api/v1/admin/verification-questions/{$question->id}")->assertForbidden();
        }

        $this->assertSame('Passaporte', $type->fresh()->name);
        $this->assertTrue($question->fresh()->is_active);
    }

    // ----- Tipos -----

    public function test_lista_os_tipos_incluindo_os_inactivos(): void
    {
        Sanctum::actingAs($this->admin());

        $types = collect($this->getJson('/api/v1/admin/document-types')->assertOk()->json('data.types'))->keyBy('slug');

        $this->assertCount(6, $types);
        $this->assertTrue($types['carta_conducao']['is_active']);
        $this->assertFalse($types['cartao_eleitor']['is_active']);
        $this->assertTrue($types['passaporte']['supported_by_ocr']);
        $this->assertFalse($types['outro']['supported_by_ocr']);
        $this->assertSame('LD-123143', $types['carta_conducao']['number_format']['example']);
        $this->assertSame(['nome', 'numero'], collect($types['bilhete_identidade']['fields'])->sort()->values()->all());
        $this->assertGreaterThan(0, $types['bilhete_identidade']['questions_count']);
    }

    public function test_desactivar_um_tipo_tira_o_da_lista_publica_e_impede_novos_registos(): void
    {
        Sanctum::actingAs($admin = $this->admin());

        $this->patchType('passaporte', ['is_active' => false])->assertOk()->assertJsonPath('data.type.is_active', false);

        $slugs = collect($this->getJson('/api/v1/meta/document-types')->json('data.types'))->pluck('slug')->all();
        $this->assertEqualsCanonicalizing(['bilhete_identidade', 'carta_conducao'], $slugs);

        Sanctum::actingAs(User::factory()->create());
        $this->postJson('/api/v1/documents', ['kind' => 'lost', 'document_type_id' => $this->type('passaporte')->id])->assertUnprocessable();

        // Reactivar devolve-o.
        Sanctum::actingAs($admin);
        $this->patchType('passaporte', ['is_active' => true])->assertOk();
        $this->assertCount(3, $this->getJson('/api/v1/meta/document-types')->json('data.types'));
    }

    public function test_tem_de_ficar_sempre_um_tipo_activo(): void
    {
        Sanctum::actingAs($this->admin());

        $this->patchType('passaporte', ['is_active' => false])->assertOk();
        $this->patchType('carta_conducao', ['is_active' => false])->assertOk();
        $this->patchType('bilhete_identidade', ['is_active' => false])->assertStatus(409);

        $this->assertTrue($this->type('bilhete_identidade')->is_active);
    }

    public function test_activar_um_tipo_novo_usa_a_regra_generica_do_numero(): void
    {
        Sanctum::actingAs($admin = $this->admin());
        $this->patchType('cartao_eleitor', ['is_active' => true])->assertOk();

        $this->assertTrue(collect($this->getJson('/api/v1/meta/document-types')->json('data.types'))->contains('slug', 'cartao_eleitor'));

        // Sem formato próprio, aceita 6 a 20 letras ou algarismos.
        $this->assertSame('ABC123456', DocumentNumber::canonical($this->type('cartao_eleitor'), 'abc-123 456'));
        $this->assertNull(DocumentNumber::canonical($this->type('cartao_eleitor'), '123'));
    }

    public function test_muda_o_nome_do_tipo(): void
    {
        Sanctum::actingAs($this->admin());

        $this->patchType('carta_conducao', ['name' => 'Carta de condução (SADC)'])->assertOk()->assertJsonPath('data.type.name', 'Carta de condução (SADC)');
        $this->patchType('carta_conducao', ['name' => 'Ab'])->assertUnprocessable()->assertJsonValidationErrors('name');
    }

    // ----- Formato do número -----

    public function test_muda_o_formato_do_numero_e_aplica_se_logo_a_novos_registos(): void
    {
        Sanctum::actingAs($this->admin());
        $carta = $this->type('carta_conducao');
        $this->assertSame('LD-12345', DocumentNumber::canonical($carta, 'LD12345')); // por omissão aceita 5 algarismos

        $this->patchType('carta_conducao', ['number_format' => [
            'pattern' => '^[A-Z]{2,3}\d{6}$', 'example' => 'LD-123143', 'hint' => 'Prefixo e 6 algarismos.',
        ]])->assertOk()->assertJsonPath('data.type.number_format.hint', 'Prefixo e 6 algarismos.');

        $carta = $this->type('carta_conducao');
        $this->assertNull(DocumentNumber::canonical($carta, 'LD12345'));
        $this->assertSame('LD-123143', DocumentNumber::canonical($carta, 'ld 123143'));

        // E o ecrã de registo recebe o novo formato.
        $meta = collect($this->getJson('/api/v1/meta/document-types')->json('data.types'))->firstWhere('slug', 'carta_conducao');
        $this->assertSame('^[A-Z]{2,3}\d{6}$', $meta['number_format']['pattern']);
    }

    public function test_alterar_so_a_dica_mantem_o_padrao_e_vazio_repoe_o_texto_por_omissao(): void
    {
        Sanctum::actingAs($this->admin());
        $original = DocumentNumber::format($this->type('passaporte'));

        $this->patchType('passaporte', ['number_format' => ['hint' => 'Nova dica']])->assertOk();
        $format = DocumentNumber::format($this->type('passaporte'));
        $this->assertSame('Nova dica', $format['hint']);
        $this->assertSame($original['pattern'], $format['pattern']);

        $this->patchType('passaporte', ['number_format' => ['hint' => '']])->assertOk();
        $this->assertSame($original['hint'], DocumentNumber::format($this->type('passaporte'))['hint']);
    }

    public static function padroesInvalidos(): array
    {
        return [
            'sem âncora inicial' => ['[A-Z]{2}\d{6}$'],
            'sem âncora final' => ['^[A-Z]{2}\d{6}'],
            'com grupo' => ['^([A-Z]{2})\d{6}$'],
            'alternativa fora de classe' => ['^AB|CD\d{6}$'],
            'expressão perigosa (ReDoS)' => ['^(a+)+$'],
            'classe por fechar' => ['^[A-Z$'],
            'quantificador inválido' => ['^[A-Z]{3,2}$'],
        ];
    }

    #[DataProvider('padroesInvalidos')]
    public function test_padroes_perigosos_ou_invalidos_sao_recusados(string $pattern): void
    {
        Sanctum::actingAs($this->admin());
        $before = DocumentNumber::format($this->type('carta_conducao'))['pattern'];

        $this->patchType('carta_conducao', ['number_format' => ['pattern' => $pattern]])
            ->assertUnprocessable()->assertJsonValidationErrors('number_format.pattern');

        $this->assertSame($before, DocumentNumber::format($this->type('carta_conducao'))['pattern']);
    }

    public function test_o_exemplo_tem_de_respeitar_o_padrao(): void
    {
        Sanctum::actingAs($this->admin());

        $this->patchType('carta_conducao', ['number_format' => ['pattern' => '^[A-Z]{2,3}\d{6}$', 'example' => 'LD-12']])
            ->assertUnprocessable()->assertJsonValidationErrors('number_format.example');

        // Mudar só o padrão também é verificado contra o exemplo que já existia (LD-123143: 6 algarismos).
        $this->patchType('carta_conducao', ['number_format' => ['pattern' => '^[A-Z]{2,3}\d{7}$']])
            ->assertUnprocessable()->assertJsonValidationErrors('number_format.example');

        $this->patchType('carta_conducao', ['number_format' => ['pattern' => str_repeat('A', 161)]])->assertUnprocessable();
    }

    public function test_alteracao_de_tipos_fica_registada(): void
    {
        Sanctum::actingAs($admin = $this->admin());
        $this->patchType('passaporte', ['is_active' => false, 'name' => 'Passaporte angolano'])->assertOk();

        $log = DB::table('activity_logs')->where('action', 'document_type.updated')->first();
        $changed = json_decode($log->properties, true)['changed'];

        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame(['before' => true, 'after' => false], $changed['is_active']);
        $this->assertSame(['before' => 'Passaporte', 'after' => 'Passaporte angolano'], $changed['name']);

        // Sem alterações, não regista.
        $count = DB::table('activity_logs')->where('action', 'document_type.updated')->count();
        $this->patchType('passaporte', ['name' => 'Passaporte angolano'])->assertOk();
        $this->assertSame($count, DB::table('activity_logs')->where('action', 'document_type.updated')->count());
    }

    // ----- Perguntas de verificação -----

    public function test_lista_cria_edita_e_ordena_perguntas(): void
    {
        Sanctum::actingAs($this->admin());
        $type = $this->type('bilhete_identidade');
        $count = $type->questions()->count();

        $list = $this->getJson("/api/v1/admin/document-types/{$type->id}/questions")->assertOk()->assertJsonCount($count, 'data.questions');
        $last = collect($list->json('data.questions'))->max('sort_order');

        // Cria: por omissão fica no fim e activa.
        $created = $this->postJson("/api/v1/admin/document-types/{$type->id}/questions", ['question' => '  Qual é o nome do pai do titular?  '])
            ->assertCreated()->assertJsonPath('data.question.question', 'Qual é o nome do pai do titular?')->assertJsonPath('data.question.is_active', true);
        $this->assertSame($last + 1, $created->json('data.question.sort_order'));

        $id = $created->json('data.question.id');
        $this->patchJson("/api/v1/admin/verification-questions/{$id}", ['sort_order' => 0, 'question' => 'Qual é o nome da mãe do titular?', 'is_active' => false])
            ->assertOk()->assertJsonPath('data.question.sort_order', 0)->assertJsonPath('data.question.is_active', false);

        // As inactivas continuam na lista de gestão, e a lista vem ordenada.
        $questions = $this->getJson("/api/v1/admin/document-types/{$type->id}/questions")->json('data.questions');
        $this->assertCount($count + 1, $questions);
        $this->assertSame($id, $questions[0]['id']);
    }

    public function test_pergunta_invalida_e_recusada(): void
    {
        Sanctum::actingAs($this->admin());
        $type = $this->type('bilhete_identidade');

        $this->postJson("/api/v1/admin/document-types/{$type->id}/questions", [])->assertUnprocessable()->assertJsonValidationErrors('question');
        $this->postJson("/api/v1/admin/document-types/{$type->id}/questions", ['question' => 'Curta'])->assertCreated(); // 5 caracteres: o mínimo
        $this->postJson("/api/v1/admin/document-types/{$type->id}/questions", ['question' => 'Nome'])->assertUnprocessable();
        $this->postJson("/api/v1/admin/document-types/{$type->id}/questions", ['question' => str_repeat('a', 256)])->assertUnprocessable();
        $this->postJson("/api/v1/admin/document-types/{$type->id}/questions", ['question' => 'Pergunta válida?', 'sort_order' => -1])->assertUnprocessable();
        $this->patchJson('/api/v1/admin/verification-questions/999999', ['is_active' => false])->assertNotFound();
    }

    // ----- Efeito no pedido de recuperação -----

    private function publishedFound(): string
    {
        Sanctum::actingAs(User::factory()->create());
        $code = $this->postJson('/api/v1/documents', ['kind' => 'found', 'document_type_id' => $this->type('bilhete_identidade')->id])->assertCreated()->json('data.document.code');

        $this->patchJson("/api/v1/documents/{$code}", [
            'event_date' => now()->subDays(2)->toDateString(),
            'municipality_id' => Municipality::where('name', 'Viana')->value('id'),
            'neighbourhood' => 'Zango',
            'fields' => ['nome' => 'Ana Bengui', 'numero' => '123456789LA012'],
        ])->assertOk();
        Document::where('public_code', $code)->update(['status' => 'publicado', 'published_at' => now()]);

        return $code;
    }

    private function answers(string $code): array
    {
        return collect($this->getJson("/api/v1/found/{$code}/verification-questions")->json('data.questions'))
            ->map(fn ($q) => ['question_id' => $q['id'], 'answer' => 'Resposta'])->all();
    }

    public function test_as_perguntas_activas_sao_as_que_o_requerente_tem_de_responder(): void
    {
        $found = $this->publishedFound();
        $type = $this->type('bilhete_identidade');

        Sanctum::actingAs($this->admin());
        $new = $this->postJson("/api/v1/admin/document-types/{$type->id}/questions", ['question' => 'Em que município foi emitido o BI?'])->json('data.question.id');
        $disabled = $type->questions()->where('is_active', true)->first();
        $this->patchJson("/api/v1/admin/verification-questions/{$disabled->id}", ['is_active' => false])->assertOk();

        Sanctum::actingAs($claimant = User::factory()->create());
        $ids = collect($this->getJson("/api/v1/found/{$found}/verification-questions")->json('data.questions'))->pluck('id');

        $this->assertContains($new, $ids->all());
        $this->assertNotContains($disabled->id, $ids->all());

        // Sem responder à nova pergunta, o pedido é recusado.
        $without = $this->answers($found);
        $this->postJson('/api/v1/recovery-requests', ['found_code' => $found, 'answers' => array_values(array_filter($without, fn ($a) => $a['question_id'] !== $new))])
            ->assertUnprocessable()->assertJsonValidationErrors('answers');

        $this->postJson('/api/v1/recovery-requests', ['found_code' => $found, 'answers' => $without])->assertCreated();
    }

    public function test_apagar_uma_pergunta_nao_altera_pedidos_que_ja_a_tinham_respondido(): void
    {
        $found = $this->publishedFound();

        Sanctum::actingAs(User::factory()->create());
        $code = $this->postJson('/api/v1/recovery-requests', ['found_code' => $found, 'answers' => $this->answers($found)])->assertCreated()->json('data.request.code');

        $answer = RecoveryAnswer::first();
        $text = $answer->question;
        $this->assertNotNull($answer->question_id);

        Sanctum::actingAs($this->admin());
        $this->deleteJson("/api/v1/admin/verification-questions/{$answer->question_id}")->assertOk();
        $this->assertDatabaseMissing('document_type_questions', ['id' => $answer->question_id]);

        // O pedido mantém o texto que lhe foi mostrado.
        $answer->refresh();
        $this->assertNull($answer->question_id);
        $this->assertSame($text, $answer->question);

        Sanctum::actingAs(RecoveryAnswer::first()->request?->claimant ?? RecoveryRequest::where('public_code', $code)->first()->claimant);
        $this->getJson("/api/v1/recovery-requests/{$code}")->assertOk()->assertJsonFragment(['question' => $text]);
    }

    public function test_alteracoes_as_perguntas_ficam_registadas_sem_o_texto(): void
    {
        Sanctum::actingAs($admin = $this->admin());
        $type = $this->type('passaporte');

        $id = $this->postJson("/api/v1/admin/document-types/{$type->id}/questions", ['question' => 'Pergunta secreta da equipa?'])->json('data.question.id');
        $this->patchJson("/api/v1/admin/verification-questions/{$id}", ['is_active' => false])->assertOk();
        $this->deleteJson("/api/v1/admin/verification-questions/{$id}")->assertOk();

        $actions = DB::table('activity_logs')->where('action', 'like', 'verification_question.%')->orderBy('id')->pluck('action')->all();
        $this->assertSame(['verification_question.created', 'verification_question.updated', 'verification_question.deleted'], $actions);
        $this->assertSame($admin->id, DB::table('activity_logs')->where('action', 'verification_question.created')->value('user_id'));
        $this->assertStringNotContainsString('secreta', json_encode(DB::table('activity_logs')->get()));
        $this->assertSame(0, DocumentTypeQuestion::where('id', $id)->count());
    }
}
