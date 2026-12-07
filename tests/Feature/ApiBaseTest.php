<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiBaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_ping_devolve_o_envelope_de_sucesso(): void
    {
        $this->getJson('/api/v1/ping')
            ->assertOk()
            ->assertJson(['success' => true, 'message' => 'API do Findster operacional.']);
    }

    public function test_rota_inexistente_devolve_404_em_portugues(): void
    {
        $this->getJson('/api/v1/nao-existe')
            ->assertNotFound()
            ->assertJson(['success' => false, 'message' => 'Recurso não encontrado.']);
    }

    public function test_area_admin_exige_autenticacao(): void
    {
        $this->getJson('/api/v1/admin/ping')
            ->assertUnauthorized()
            ->assertJson(['success' => false]);
    }

    public function test_cidadao_nao_acede_a_area_admin(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => UserRole::Cidadao]));

        $this->getJson('/api/v1/admin/ping')
            ->assertForbidden()
            ->assertJson(['message' => 'Não tem permissão para aceder a este recurso.']);
    }

    public function test_administrador_acede_a_area_admin(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => UserRole::Administrador]));

        $this->getJson('/api/v1/admin/ping')->assertOk()->assertJson(['success' => true]);
    }

    public function test_conta_suspensa_e_bloqueada(): void
    {
        Sanctum::actingAs(User::factory()->create([
            'role' => UserRole::Administrador,
            'is_active' => false,
        ]));

        $this->getJson('/api/v1/admin/ping')->assertForbidden();
    }
}
