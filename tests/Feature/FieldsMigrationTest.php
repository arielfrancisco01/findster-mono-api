<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\DocumentType;
use App\Models\DocumentTypeField;
use App\Models\User;
use Database\Seeders\DocumentTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** A migração que deixa os tipos suportados só com nome e número. */
class FieldsMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function type(string $slug): DocumentType
    {
        return DocumentType::where('slug', $slug)->firstOrFail();
    }

    private function keys(string $slug): array
    {
        return DocumentTypeField::where('document_type_id', $this->type($slug)->id)->orderBy('key')->pluck('key')->all();
    }

    private function addField(string $slug, string $key): void
    {
        DocumentTypeField::forceCreate([
            'document_type_id' => $this->type($slug)->id, 'key' => $key, 'label' => ucfirst($key), 'kind' => 'text', 'sort_order' => 9,
        ]);
    }

    public function test_retira_as_definicoes_extra_dos_tipos_suportados_e_mantem_os_valores_guardados(): void
    {
        $this->seed(DocumentTypeSeeder::class);

        // Base de dados «antiga»: os tipos suportados ainda tinham dados extra.
        foreach (['bilhete_identidade' => 'filiacao', 'passaporte' => 'validade', 'carta_conducao' => 'categoria'] as $slug => $key) {
            $this->addField($slug, $key);
        }
        $this->addField('bilhete_identidade', 'data_nascimento');

        // Um registo que já guardou um desses valores.
        $document = Document::create([
            'user_id' => User::factory()->create()->id,
            'kind' => 'lost',
            'document_type_id' => $this->type('bilhete_identidade')->id,
            'status' => 'pendente',
        ]);
        $document->fields()->create(['key' => 'filiacao', 'value' => 'Pai e Mãe', 'source' => 'manual']);

        // Um tipo que não está suportado não se mexe.
        $inactiveBefore = $this->keys('cartao_eleitor');
        $this->assertNotEmpty($inactiveBefore);

        (require base_path('database/migrations/2026_12_14_000100_keep_only_name_and_number_fields.php'))->up();

        foreach (['bilhete_identidade', 'passaporte', 'carta_conducao'] as $slug) {
            $this->assertSame(['nome', 'numero'], $this->keys($slug), $slug);
        }

        $this->assertSame($inactiveBefore, $this->keys('cartao_eleitor'));
        $this->assertSame(1, DB::table('document_fields')->where('key', 'filiacao')->count(), 'Os valores já guardados não se apagam.');
    }

    public function test_correr_duas_vezes_e_inofensivo(): void
    {
        $this->seed(DocumentTypeSeeder::class);

        $migration = require base_path('database/migrations/2026_12_14_000100_keep_only_name_and_number_fields.php');
        $migration->up();
        $migration->up();

        $this->assertSame(['nome', 'numero'], $this->keys('bilhete_identidade'));
        $this->assertTrue($this->type('bilhete_identidade')->fields()->where('key', 'numero')->value('is_required'));
    }
}
