<?php

namespace Tests\Feature;

use App\Enums\MatchClassification;
use App\Enums\UserRole;
use App\Models\Setting;
use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Support\Settings;
use Database\Seeders\DocumentTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Definições que o Administrador altera no painel (config/settings.php). */
class AdminSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Administrador]);
    }

    private function setValues(array $values)
    {
        return $this->patchJson('/api/v1/admin/settings', ['values' => $values]);
    }

    private function item(array $groups, string $key): array
    {
        return collect($groups)->flatMap(fn ($g) => $g['items'])->firstWhere('key', $key);
    }

    // ----- Acesso -----

    public function test_so_o_administrador_ve_e_altera_as_definicoes(): void
    {
        $this->getJson('/api/v1/admin/settings')->assertUnauthorized();

        foreach ([User::factory()->create(), User::factory()->create(['role' => UserRole::Operador, 'permissions' => ['analisar_documentos', 'validar_pedidos']])] as $user) {
            Sanctum::actingAs($user);
            $this->getJson('/api/v1/admin/settings')->assertForbidden();
            $this->setValues(['recovery.collect_days' => 30])->assertForbidden();
            $this->postJson('/api/v1/admin/settings/reset')->assertForbidden();
        }

        $this->assertSame(15, config('recovery.collect_days'));
        $this->assertSame(0, Setting::count());
    }

    // ----- Lista -----

    public function test_lista_todas_as_definicoes_agrupadas_com_valor_e_valor_por_omissao(): void
    {
        Sanctum::actingAs($this->admin());

        $groups = $this->getJson('/api/v1/admin/settings')->assertOk()->json('data.groups');

        $this->assertEqualsCanonicalizing(['recovery', 'matching', 'limits', 'uploads', 'ocr', 'notifications'], array_column($groups, 'key'));
        $this->assertCount(count(config('settings.definitions')), collect($groups)->flatMap(fn ($g) => $g['items']));

        $item = $this->item($groups, 'recovery.collect_days');
        $this->assertSame(15, $item['value']);
        $this->assertSame(15, $item['default']);
        $this->assertTrue($item['is_default']);
        $this->assertSame([1, 180, 'dias', 'int'], [$item['min'], $item['max'], $item['unit'], $item['type']]);
        $this->assertNotEmpty($item['label']);
        $this->assertNotEmpty($item['description']);
    }

    public function test_todas_as_definicoes_apontam_para_valores_que_existem(): void
    {
        foreach (config('settings.definitions') as $key => $definition) {
            $value = config($key);

            $this->assertNotNull($value, "A configuração «{$key}» não existe.");
            $this->assertArrayHasKey($definition['group'], config('settings.groups'), $key);
            $this->assertContains($definition['type'], ['int', 'float', 'bool'], $key);

            if (isset($definition['min'])) {
                $this->assertGreaterThanOrEqual($definition['min'], $value, "Por omissão, «{$key}» está abaixo do mínimo permitido.");
                $this->assertLessThanOrEqual($definition['max'], $value, "Por omissão, «{$key}» está acima do máximo permitido.");
            }
        }
    }

    public function test_nada_que_seja_segredo_ou_infraestrutura_e_editavel(): void
    {
        $keys = array_keys(config('settings.definitions'));

        foreach ($keys as $key) {
            $this->assertDoesNotMatchRegularExpression('/key|secret|password|credential|binary|tessdata|driver\b|url|frontend|description_guard|mask/i', $key, $key);
        }
    }

    // ----- Alterar -----

    public function test_alterar_aplica_o_valor_na_hora_e_guarda_so_a_diferenca(): void
    {
        Sanctum::actingAs($admin = $this->admin());

        $response = $this->setValues(['recovery.collect_days' => 30, 'matching.name_min_similarity' => '0.75', 'ocr.drivers.tesseract.upscale' => false])
            ->assertOk()
            ->assertJsonPath('data.changed', ['recovery.collect_days', 'matching.name_min_similarity', 'ocr.drivers.tesseract.upscale']);

        $item = $this->item($response->json('data.groups'), 'recovery.collect_days');
        $this->assertSame(30, $item['value']);
        $this->assertFalse($item['is_default']);
        $this->assertSame(15, $item['default']);

        // Já vale no próprio pedido, com os tipos certos.
        $this->assertSame(30, config('recovery.collect_days'));
        $this->assertSame(0.75, config('matching.name_min_similarity'));
        $this->assertFalse(config('ocr.drivers.tesseract.upscale'));

        $this->assertSame(3, Setting::count());
        $this->assertSame($admin->id, Setting::where('key', 'recovery.collect_days')->value('updated_by_id'));
    }

    public function test_a_alteracao_fica_registada_com_o_antes_e_o_depois(): void
    {
        Sanctum::actingAs($admin = $this->admin());
        $this->setValues(['recovery.collect_days' => 30])->assertOk();

        $log = DB::table('activity_logs')->where('action', 'settings.updated')->first();

        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame(['changed' => ['recovery.collect_days' => ['before' => 15, 'after' => 30]]], json_decode($log->properties, true));
    }

    public function test_repetir_o_mesmo_valor_nao_muda_nada_nem_regista(): void
    {
        Sanctum::actingAs($this->admin());

        $this->setValues(['recovery.collect_days' => 15])->assertOk()->assertJsonPath('data.changed', []);
        $this->assertSame(0, Setting::count());
        $this->assertSame(0, DB::table('activity_logs')->where('action', 'settings.updated')->count());

        // Voltar ao valor por omissão apaga a diferença guardada.
        $this->setValues(['recovery.collect_days' => 30])->assertOk();
        $this->setValues(['recovery.collect_days' => 15])->assertOk();
        $this->assertSame(0, Setting::count());
    }

    public function test_valor_nulo_repoe_o_valor_por_omissao_e_ha_reposicao_geral(): void
    {
        Sanctum::actingAs($this->admin());
        $this->setValues(['recovery.collect_days' => 30, 'recovery.max_open_per_user' => 9])->assertOk();

        $this->setValues(['recovery.collect_days' => null])->assertOk()->assertJsonPath('data.changed', ['recovery.collect_days']);
        $this->assertSame(15, config('recovery.collect_days'));
        $this->assertSame(9, config('recovery.max_open_per_user'));

        $this->postJson('/api/v1/admin/settings/reset', ['keys' => ['recovery.max_open_per_user']])->assertOk();
        $this->assertSame(5, config('recovery.max_open_per_user'));

        $this->setValues(['recovery.collect_days' => 40, 'matching.max_candidates' => 100])->assertOk();
        $this->postJson('/api/v1/admin/settings/reset')->assertOk()->assertJsonPath('data.changed', ['recovery.collect_days', 'matching.max_candidates']);
        $this->assertSame(0, Setting::count());
        $this->assertSame(15, config('recovery.collect_days'));
    }

    // ----- Validação -----

    public function test_valores_fora_dos_limites_ou_do_tipo_sao_recusados(): void
    {
        Sanctum::actingAs($this->admin());

        $this->setValues(['recovery.collect_days' => 0])->assertUnprocessable()->assertJsonValidationErrors('values.recovery.collect_days');
        $this->setValues(['recovery.collect_days' => 181])->assertUnprocessable();
        $this->setValues(['recovery.collect_days' => 'muitos'])->assertUnprocessable();
        $this->setValues(['recovery.collect_days' => 1.5])->assertUnprocessable();
        $this->setValues(['recovery.collect_days' => true])->assertUnprocessable();
        $this->setValues(['recovery.collect_days' => [1]])->assertUnprocessable();
        $this->setValues(['matching.name_min_similarity' => 1.5])->assertUnprocessable();
        $this->setValues(['ocr.drivers.tesseract.upscale' => 'talvez'])->assertUnprocessable();
        $this->setValues([])->assertUnprocessable()->assertJsonValidationErrors('values');

        $this->assertSame(0, Setting::count());
    }

    public function test_os_limites_de_seguranca_nao_se_podem_desligar(): void
    {
        Sanctum::actingAs($this->admin());

        $this->setValues(['findster.limits.login_per_minute' => 0])->assertUnprocessable();
        $this->setValues(['findster.limits.login_per_minute' => 1000])->assertUnprocessable();
        $this->setValues(['findster.limits.number_search_per_hour' => 100000])->assertUnprocessable();
        $this->setValues(['findster.limits.login_per_minute' => 10])->assertOk();
    }

    public function test_definicao_desconhecida_ou_sensivel_e_recusada(): void
    {
        Sanctum::actingAs($this->admin());

        foreach (['app.key', 'findster.blind_index_key', 'ocr.driver', 'ocr.drivers.tesseract.binary', 'findster.frontend_url', 'inventada'] as $key) {
            $this->setValues([$key => 'x'])->assertUnprocessable()->assertJsonValidationErrors("values.{$key}");
        }

        $this->assertSame(0, Setting::count());
    }

    public function test_e_tudo_ou_nada_um_erro_nao_deixa_gravar_os_outros(): void
    {
        Sanctum::actingAs($this->admin());

        $this->setValues(['recovery.collect_days' => 30, 'recovery.max_open_per_user' => 0])->assertUnprocessable();

        $this->assertSame(0, Setting::count());
        $this->assertSame(15, config('recovery.collect_days'));
    }

    public function test_regras_entre_definicoes_dos_limiares_das_correspondencias(): void
    {
        Sanctum::actingAs($this->admin());

        // forte > provável > fraca
        $this->setValues(['matching.thresholds.forte' => 50])->assertUnprocessable()->assertJsonValidationErrors('values.matching.thresholds.forte');
        $this->setValues(['matching.thresholds.provavel' => 90])->assertUnprocessable()->assertJsonValidationErrors('values.matching.thresholds.provavel');
        $this->setValues(['matching.thresholds.fraca' => 60])->assertUnprocessable()->assertJsonValidationErrors('values.matching.thresholds.fraca');

        // A regra «provável > fraca» isolada (sem a do peso do número a tapá-la).
        $this->setValues(['matching.weights.identifier' => 100])->assertOk();
        $this->setValues(['matching.thresholds.fraca' => 60])->assertUnprocessable()->assertJsonValidationErrors('values.matching.thresholds.fraca');
        $this->setValues(['matching.thresholds.provavel' => 30])->assertUnprocessable()->assertJsonValidationErrors('values.matching.thresholds.provavel');
        $this->setValues(['matching.thresholds.provavel' => 40])->assertOk(); // 40 > fraca (35)
        $this->setValues(['matching.weights.identifier' => null, 'matching.thresholds.provavel' => null])->assertOk();

        // O peso do número tem de chegar ao limiar «fraca»; senão nada corresponderia.
        $this->setValues(['matching.weights.identifier' => 30])->assertUnprocessable()->assertJsonValidationErrors('values.matching.weights.identifier');
        $this->setValues(['matching.thresholds.fraca' => 54])->assertOk(); // 54 < provável (55) e ≤ peso do número (55)
        $this->setValues(['matching.weights.identifier' => 50])->assertUnprocessable()->assertJsonValidationErrors('values.matching.weights.identifier');

        // Vários valores que só são válidos em conjunto.
        $this->setValues(['matching.thresholds.forte' => 95, 'matching.thresholds.provavel' => 70, 'matching.thresholds.fraca' => 40, 'matching.weights.identifier' => 40])->assertOk();
    }

    // ----- Efeito -----

    public function test_os_limiares_alterados_mudam_a_classificacao_das_correspondencias(): void
    {
        $this->assertSame(MatchClassification::Provavel, MatchClassification::fromScore(60));

        Sanctum::actingAs($this->admin());
        $this->setValues(['matching.thresholds.forte' => 95, 'matching.thresholds.provavel' => 70])->assertOk();

        $this->assertSame(MatchClassification::Fraca, MatchClassification::fromScore(60));
        $this->assertSame(MatchClassification::Provavel, MatchClassification::fromScore(70));
        $this->assertSame(MatchClassification::Provavel, MatchClassification::fromScore(94));
        $this->assertSame(MatchClassification::Forte, MatchClassification::fromScore(95));
    }

    public function test_os_limites_de_pedidos_alterados_aplicam_se_logo(): void
    {
        Sanctum::actingAs($this->admin());
        $this->setValues(['findster.limits.lost_alerts_per_hour' => 2])->assertOk();

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/lost-alerts', [])->assertUnprocessable();
        $this->postJson('/api/v1/lost-alerts', [])->assertUnprocessable();
        $this->postJson('/api/v1/lost-alerts', [])->assertStatus(429); // o terceiro já passa do limite de 2
    }

    public function test_o_tamanho_maximo_das_fotografias_alterado_aplica_se_logo(): void
    {
        $this->seed(DocumentTypeSeeder::class);

        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $code = $this->postJson('/api/v1/documents', ['kind' => 'found'])->assertCreated()->json('data.document.code');

        $big = fn () => UploadedFile::fake()->image('doc.png', 900, 900)->size(600); // ~600 KB

        $this->post("/api/v1/documents/{$code}/image", ['image' => $big()], ['Accept' => 'application/json'])->assertCreated();

        Sanctum::actingAs($this->admin());
        $this->setValues(['findster.uploads.max_kb' => 512])->assertOk();

        Sanctum::actingAs($user);
        $this->post("/api/v1/documents/{$code}/image", ['image' => $big()], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('image');
    }

    // ----- Persistência -----

    public function test_as_definicoes_sobrevivem_ao_arranque_seguinte(): void
    {
        Sanctum::actingAs($this->admin());
        $this->setValues(['recovery.collect_days' => 30])->assertOk();

        // «Reiniciar»: a configuração volta aos ficheiros e o arranque reaplica o que está guardado.
        config(['recovery.collect_days' => 15]);
        app(Settings::class)->apply();
        $this->assertSame(30, config('recovery.collect_days'));

        // Sem cache, vem da base de dados.
        Cache::forget(Settings::CACHE_KEY);
        config(['recovery.collect_days' => 15]);
        app(Settings::class)->apply();
        $this->assertSame(30, config('recovery.collect_days'));
    }

    public function test_o_arranque_da_aplicacao_aplica_as_definicoes_guardadas(): void
    {
        Setting::create(['key' => 'recovery.collect_days', 'value' => 21]);
        Setting::create(['key' => 'findster.limits.login_per_minute', 'value' => 9]);
        Cache::forget(Settings::CACHE_KEY);
        config(['recovery.collect_days' => 15, 'findster.limits.login_per_minute' => 5]);

        // É isto que corre em cada arranque da aplicação.
        (new AppServiceProvider($this->app))->boot();

        $this->assertSame(21, config('recovery.collect_days'));
        $this->assertSame(9, config('findster.limits.login_per_minute'));
    }

    public function test_a_cache_e_limpa_em_cada_alteracao(): void
    {
        Sanctum::actingAs($this->admin());

        $this->setValues(['recovery.collect_days' => 30])->assertOk();
        $this->assertSame(['recovery.collect_days' => 30], app(Settings::class)->stored());

        $this->setValues(['recovery.collect_days' => 45])->assertOk();
        $this->assertSame(['recovery.collect_days' => 45], app(Settings::class)->stored());
    }

    public function test_sem_a_tabela_o_arranque_nao_falha(): void
    {
        Schema::drop('settings');
        Cache::forget(Settings::CACHE_KEY);

        app(Settings::class)->apply(); // antes de correr as migrações

        $this->assertSame(15, config('recovery.collect_days'));
    }

    public function test_um_valor_guardado_de_uma_definicao_que_ja_nao_existe_e_ignorado(): void
    {
        Setting::create(['key' => 'recovery.definicao_antiga', 'value' => 99]);
        Setting::create(['key' => 'recovery.collect_days', 'value' => 21]);
        Cache::forget(Settings::CACHE_KEY);

        app(Settings::class)->apply();

        $this->assertSame(21, config('recovery.collect_days'));
        $this->assertNull(config('recovery.definicao_antiga'));
    }
}
