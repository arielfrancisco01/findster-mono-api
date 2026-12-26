<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\User;
use Database\Seeders\DocumentTypeSeeder;
use Database\Seeders\MunicipalitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Gestão de utilizadores e registo de actividades (só o perfil Administrador). */
class AdminUsersTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Administrador, 'name' => 'Admin Principal']);
    }

    private function citizen(array $attributes = []): User
    {
        return User::factory()->create($attributes);
    }

    private function operator(array $permissions = []): User
    {
        return User::factory()->create(['role' => UserRole::Operador, 'permissions' => $permissions]);
    }

    // ----- Acesso -----

    public function test_so_o_administrador_gere_utilizadores_e_ve_o_registo(): void
    {
        $target = $this->citizen();

        $this->getJson('/api/v1/admin/users')->assertUnauthorized();

        foreach ([$this->citizen(), $this->operator(['analisar_documentos', 'validar_pedidos', 'confirmar_entregas', 'gerir_pontos_recolha'])] as $user) {
            Sanctum::actingAs($user);
            $this->getJson('/api/v1/admin/users')->assertForbidden();
            $this->getJson("/api/v1/admin/users/{$target->id}")->assertForbidden();
            $this->patchJson("/api/v1/admin/users/{$target->id}", ['role' => 'administrador'])->assertForbidden();
            $this->getJson('/api/v1/admin/permissions')->assertForbidden();
            $this->getJson('/api/v1/admin/activity-logs')->assertForbidden();
        }

        $this->assertSame(UserRole::Cidadao, $target->fresh()->role);

        Sanctum::actingAs($this->admin());
        $this->getJson('/api/v1/admin/users')->assertOk();
        $this->getJson('/api/v1/admin/activity-logs')->assertOk();
    }

    // ----- Lista e detalhe -----

    public function test_lista_filtra_por_perfil_estado_e_pesquisa(): void
    {
        $this->citizen(['name' => 'Maria Silva', 'email' => 'maria@exemplo.ao', 'phone' => '923111222']);
        $this->citizen(['name' => 'João Costa', 'is_active' => false]);
        $this->operator(['validar_pedidos']);

        Sanctum::actingAs($this->admin());

        $this->getJson('/api/v1/admin/users')->assertJsonPath('data.meta.total', 4);
        $this->getJson('/api/v1/admin/users?role=operador')->assertJsonPath('data.meta.total', 1);
        $this->getJson('/api/v1/admin/users?is_active=0')->assertJsonPath('data.meta.total', 1)->assertJsonPath('data.items.0.name', 'João Costa');
        $this->getJson('/api/v1/admin/users?q=maria')->assertJsonPath('data.meta.total', 1);
        $this->getJson('/api/v1/admin/users?q=923111')->assertJsonPath('data.meta.total', 1);
        $this->getJson('/api/v1/admin/users?q=%25')->assertJsonPath('data.meta.total', 0); // o «%» não é um coringa
    }

    public function test_detalhe_traz_contagens_e_nunca_a_palavra_passe(): void
    {
        $this->seed(MunicipalitySeeder::class);
        $this->seed(DocumentTypeSeeder::class);

        $user = $this->citizen();
        Document::create(['user_id' => $user->id, 'kind' => 'lost', 'document_type_id' => DocumentType::first()->id, 'status' => 'pendente']);

        Sanctum::actingAs($this->admin());
        $response = $this->getJson("/api/v1/admin/users/{$user->id}")->assertOk()
            ->assertJsonPath('data.user.documents_count', 1)
            ->assertJsonPath('data.user.recovery_requests_count', 0);

        $this->assertStringNotContainsString('password', $response->getContent());
        $this->assertStringNotContainsString('remember_token', $response->getContent());
    }

    public function test_lista_as_permissoes_possiveis_com_rotulo(): void
    {
        Sanctum::actingAs($this->admin());

        $permissions = collect($this->getJson('/api/v1/admin/permissions')->assertOk()->json('data.permissions'));

        $this->assertEqualsCanonicalizing(['analisar_documentos', 'validar_pedidos', 'confirmar_entregas', 'gerir_pontos_recolha'], $permissions->pluck('value')->all());
        $this->assertTrue($permissions->every(fn ($p) => $p['label'] !== ''));
    }

    // ----- Alterar perfil e permissões -----

    public function test_promover_um_cidadao_a_operador_com_permissoes_da_lhe_acesso(): void
    {
        $user = $this->citizen();

        Sanctum::actingAs($user);
        $this->getJson('/api/v1/admin/recovery-requests')->assertForbidden();

        Sanctum::actingAs($this->admin());
        $this->patchJson("/api/v1/admin/users/{$user->id}", ['role' => 'operador', 'permissions' => ['validar_pedidos']])
            ->assertOk()
            ->assertJsonPath('data.user.role', 'operador')
            ->assertJsonPath('data.user.permissions', ['validar_pedidos']);

        Sanctum::actingAs($user->fresh());
        $this->getJson('/api/v1/admin/recovery-requests')->assertOk();
        $this->getJson('/api/v1/admin/documents')->assertForbidden(); // só tem a permissão que lhe deram
    }

    public function test_permissoes_so_existem_em_operadores(): void
    {
        $user = $this->operator(['validar_pedidos']);
        Sanctum::actingAs($this->admin());

        // Mudar de perfil sem indicar permissões não herda as antigas.
        $this->patchJson("/api/v1/admin/users/{$user->id}", ['role' => 'administrador'])->assertOk()->assertJsonPath('data.user.permissions', []);
        $this->patchJson("/api/v1/admin/users/{$user->id}", ['role' => 'operador'])->assertOk()->assertJsonPath('data.user.permissions', []);

        // Num cidadão ou administrador as permissões enviadas são ignoradas (o administrador já tem todas).
        $this->patchJson("/api/v1/admin/users/{$user->id}", ['role' => 'cidadao', 'permissions' => ['validar_pedidos']])->assertOk()->assertJsonPath('data.user.permissions', []);

        // Num operador, alterar só as permissões mantém o perfil e não repete valores.
        $this->patchJson("/api/v1/admin/users/{$user->id}", ['role' => 'operador', 'permissions' => ['validar_pedidos', 'validar_pedidos', 'confirmar_entregas']])->assertOk();
        $this->patchJson("/api/v1/admin/users/{$user->id}", ['permissions' => ['confirmar_entregas']])
            ->assertOk()->assertJsonPath('data.user.role', 'operador')->assertJsonPath('data.user.permissions', ['confirmar_entregas']);
    }

    public function test_valores_invalidos_sao_recusados(): void
    {
        $user = $this->citizen();
        Sanctum::actingAs($this->admin());

        $this->patchJson("/api/v1/admin/users/{$user->id}", ['role' => 'chefe'])->assertUnprocessable()->assertJsonValidationErrors('role');
        $this->patchJson("/api/v1/admin/users/{$user->id}", ['permissions' => ['apagar_tudo']])->assertUnprocessable()->assertJsonValidationErrors('permissions.0');
        $this->patchJson("/api/v1/admin/users/{$user->id}", ['is_active' => 'talvez'])->assertUnprocessable()->assertJsonValidationErrors('is_active');

        $this->assertSame(UserRole::Cidadao, $user->fresh()->role);
    }

    public function test_ninguem_altera_o_proprio_perfil_nem_se_suspende(): void
    {
        $admin = $this->admin();
        Sanctum::actingAs($admin);

        $this->patchJson("/api/v1/admin/users/{$admin->id}", ['role' => 'cidadao'])->assertStatus(409);
        $this->patchJson("/api/v1/admin/users/{$admin->id}", ['is_active' => false])->assertStatus(409);

        $this->assertSame(UserRole::Administrador, $admin->fresh()->role);
        $this->assertTrue($admin->fresh()->is_active);

        // Uma alteração que não mexe no perfil nem na conta é inofensiva.
        $this->patchJson("/api/v1/admin/users/{$admin->id}", ['is_active' => true])->assertOk();
    }

    // ----- Suspender -----

    public function test_suspender_uma_conta_corta_o_acesso_na_hora(): void
    {
        $operator = $this->operator(['analisar_documentos']);
        $token = $operator->createToken('teste')->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/admin/summary')->assertOk();

        DB::table('sessions')->insert(['id' => 'sessao-de-teste', 'user_id' => $operator->id, 'ip_address' => '127.0.0.1', 'payload' => '', 'last_activity' => time()]);

        Sanctum::actingAs($this->admin());
        $this->patchJson("/api/v1/admin/users/{$operator->id}", ['is_active' => false])->assertOk()->assertJsonPath('data.user.is_active', false);

        $this->assertSame(0, $operator->tokens()->count());
        $this->assertSame(0, DB::table('sessions')->where('user_id', $operator->id)->count());

        // O token antigo já não serve.
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/admin/summary')->assertUnauthorized();

        // Reactivar devolve a conta, sem recuperar permissões que entretanto se retiraram.
        Sanctum::actingAs($this->admin());
        $this->patchJson("/api/v1/admin/users/{$operator->id}", ['is_active' => true])->assertOk()->assertJsonPath('data.user.permissions', ['analisar_documentos']);
    }

    // ----- Registo de actividades -----

    public function test_alterar_um_utilizador_fica_registado_sem_dados_pessoais(): void
    {
        $user = $this->citizen(['name' => 'Maria Silva', 'email' => 'maria@exemplo.ao', 'phone' => '923111222']);
        $admin = $this->admin();

        Sanctum::actingAs($admin);
        $this->patchJson("/api/v1/admin/users/{$user->id}", ['role' => 'operador', 'permissions' => ['validar_pedidos']])->assertOk();

        $log = DB::table('activity_logs')->where('action', 'user.updated')->first();
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame(
            ['before' => ['role' => 'cidadao', 'permissions' => [], 'is_active' => true], 'after' => ['role' => 'operador', 'permissions' => ['validar_pedidos'], 'is_active' => true]],
            json_decode($log->properties, true)
        );

        $text = json_encode(DB::table('activity_logs')->get());
        foreach (['Maria', 'maria@exemplo.ao', '923111222'] as $personal) {
            $this->assertStringNotContainsString($personal, $text);
        }
    }

    public function test_registo_filtra_por_accao_utilizador_e_data_e_mostra_o_codigo_do_assunto(): void
    {
        $this->seed(MunicipalitySeeder::class);
        $this->seed(DocumentTypeSeeder::class);

        $owner = $this->citizen();
        Sanctum::actingAs($owner);
        $code = $this->postJson('/api/v1/documents', ['kind' => 'lost', 'document_type_id' => DocumentType::first()->id])->assertCreated()->json('data.document.code');

        $admin = $this->admin();
        $reviewer = $this->operator(['analisar_documentos']);
        Sanctum::actingAs($admin);
        $this->patchJson("/api/v1/admin/users/{$reviewer->id}", ['permissions' => ['analisar_documentos', 'validar_pedidos']])->assertOk();

        $all = $this->getJson('/api/v1/admin/activity-logs')->assertOk();
        $this->assertGreaterThanOrEqual(2, $all->json('data.meta.total'));

        // Por acção exacta e por prefixo.
        $this->getJson('/api/v1/admin/activity-logs?action=user.updated')->assertJsonPath('data.meta.total', 1);
        $this->assertGreaterThanOrEqual(1, $this->getJson('/api/v1/admin/activity-logs?action=document.')->json('data.meta.total'));
        $this->getJson('/api/v1/admin/activity-logs?action=user.')->assertJsonPath('data.meta.total', 1);

        // Por utilizador.
        $byOwner = $this->getJson("/api/v1/admin/activity-logs?user_id={$owner->id}")->json('data.items');
        $this->assertNotEmpty($byOwner);
        $this->assertTrue(collect($byOwner)->every(fn ($l) => $l['user']['id'] === $owner->id));

        // O assunto de um documento vem com o código público; o do utilizador sem código.
        $created = collect($this->getJson('/api/v1/admin/activity-logs?action=document.created')->json('data.items'))->first();
        $this->assertSame('document', $created['subject']['type']);
        $this->assertSame($code, $created['subject']['code']);

        // Por data.
        $today = now()->toDateString();
        $this->getJson("/api/v1/admin/activity-logs?from={$today}&to={$today}")->assertJsonPath('data.meta.total', $all->json('data.meta.total'));
        $this->getJson('/api/v1/admin/activity-logs?from='.now()->addDay()->toDateString())->assertJsonPath('data.meta.total', 0);
        $this->getJson('/api/v1/admin/activity-logs?from=data-invalida')->assertOk(); // filtro inválido: ignora
    }
}
