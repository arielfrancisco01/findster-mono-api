<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Simula um pedido vindo do frontend (domínio "stateful" do Sanctum).
        $this->withHeader('Origin', 'http://localhost:3000');
    }

    private function registration(array $override = []): array
    {
        return array_merge([
            'name' => 'Ana Bengui',
            'email' => 'ana@example.ao',
            'password' => 'Segura1234',
            'password_confirmation' => 'Segura1234',
            'terms' => true,
        ], $override);
    }

    public function test_registo_cria_cidadao_e_inicia_sessao(): void
    {
        $this->postJson('/api/v1/auth/register', $this->registration())
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.role', 'cidadao')
            ->assertJsonMissingPath('data.user.password');

        $user = User::where('email', 'ana@example.ao')->firstOrFail();
        $this->assertSame(UserRole::Cidadao, $user->role);
        $this->assertNotNull($user->terms_accepted_at);
        $this->assertAuthenticatedAs($user);
    }

    public function test_registo_rejeita_email_duplicado(): void
    {
        User::factory()->create(['email' => 'ana@example.ao']);

        $this->postJson('/api/v1/auth/register', $this->registration())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_registo_rejeita_palavra_passe_fraca_e_termos_nao_aceites(): void
    {
        $this->postJson('/api/v1/auth/register', $this->registration([
            'password' => 'curta',
            'password_confirmation' => 'curta',
            'terms' => false,
        ]))->assertUnprocessable()->assertJsonValidationErrors(['password', 'terms']);
    }

    public function test_login_com_credenciais_correctas(): void
    {
        $user = User::factory()->create(['email' => 'ana@example.ao']);

        $this->postJson('/api/v1/auth/login', ['email' => 'ANA@example.ao', 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('data.user.email', 'ana@example.ao');

        $this->assertAuthenticatedAs($user);
    }

    public function test_login_com_credenciais_erradas(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'errada'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->assertGuest();
    }

    public function test_login_de_conta_suspensa_e_bloqueado(): void
    {
        $user = User::factory()->create(['is_active' => false]);

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertForbidden()
            ->assertJsonPath('message', 'A sua conta encontra-se suspensa.');

        $this->assertGuest();
    }

    public function test_login_tem_limite_de_tentativas(): void
    {
        $user = User::factory()->create();

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'errada'])
                ->assertUnprocessable();
        }

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'errada'])
            ->assertStatus(429)
            ->assertJsonPath('success', false);
    }

    public function test_logout_termina_a_sessao(): void
    {
        $this->actingAs(User::factory()->create());

        $this->postJson('/api/v1/auth/logout')->assertOk();

        $this->assertGuest('web');
    }

    public function test_logout_exige_autenticacao(): void
    {
        $this->postJson('/api/v1/auth/logout')->assertUnauthorized();
    }

    public function test_me_devolve_o_perfil(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.user.id', $user->id);
    }

    public function test_me_exige_autenticacao_e_conta_activa(): void
    {
        $this->getJson('/api/v1/me')->assertUnauthorized();

        $this->actingAs(User::factory()->create(['is_active' => false]));
        $this->getJson('/api/v1/me')->assertForbidden();
    }

    public function test_actualizar_perfil_normaliza_o_telefone(): void
    {
        $this->actingAs($user = User::factory()->create());

        $this->patchJson('/api/v1/me', ['name' => 'Ana B. Bengui', 'phone' => '+244 923 111 222'])
            ->assertOk()
            ->assertJsonPath('data.user.phone', '+244923111222');

        $this->assertSame('Ana B. Bengui', $user->fresh()->name);
    }

    public function test_actualizar_perfil_rejeita_telefone_invalido(): void
    {
        $this->actingAs(User::factory()->create());

        $this->patchJson('/api/v1/me', ['name' => 'Ana Bengui', 'phone' => '12345'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('phone');
    }

    public function test_alterar_palavra_passe(): void
    {
        $this->actingAs($user = User::factory()->create());

        $this->putJson('/api/v1/me/password', [
            'current_password' => 'password',
            'password' => 'NovaPasse123',
            'password_confirmation' => 'NovaPasse123',
        ])->assertOk();

        $this->assertTrue(Hash::check('NovaPasse123', $user->fresh()->password));
    }

    public function test_alterar_palavra_passe_exige_a_actual(): void
    {
        $this->actingAs(User::factory()->create());

        $this->putJson('/api/v1/me/password', [
            'current_password' => 'errada',
            'password' => 'NovaPasse123',
            'password_confirmation' => 'NovaPasse123',
        ])->assertUnprocessable()->assertJsonValidationErrors('current_password');
    }

    public function test_recuperacao_responde_igual_para_emails_inexistentes(): void
    {
        Notification::fake();

        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'ninguem@example.ao'])
            ->assertOk()
            ->assertJsonPath('success', true);

        Notification::assertNothingSent();
    }

    public function test_fluxo_completo_de_recuperacao_de_palavra_passe(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertOk();

        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use (&$token) {
            $token = $notification->token;

            return true;
        });

        $this->postJson('/api/v1/auth/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'NovaPasse123',
            'password_confirmation' => 'NovaPasse123',
        ])->assertOk();

        $this->assertTrue(Hash::check('NovaPasse123', $user->fresh()->password));
    }

    public function test_recuperacao_com_token_invalido(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/v1/auth/reset-password', [
            'token' => 'invalido',
            'email' => $user->email,
            'password' => 'NovaPasse123',
            'password_confirmation' => 'NovaPasse123',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');
    }
}
