<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('document_type_fields', function (Blueprint $table) {
            // Validação e ajuda do campo identificador (número do documento) de cada tipo.
            $table->string('value_pattern', 160)->nullable()->after('ocr_max_lines');
            $table->string('value_example', 60)->nullable()->after('value_pattern');
            $table->string('value_hint', 200)->nullable()->after('value_example');
        });

        // Primeira versão: só BI, passaporte e carta de condução ficam activos.
        // (Não se apagam os outros: podem ter registos associados.)
        $supported = config('document_numbers.supported');
        DB::table('document_types')->whereNotIn('slug', $supported)->update(['is_active' => false]);

        // O número do documento passa a ser obrigatório e a ter formato por tipo.
        foreach (config('document_numbers.types') as $slug => $format) {
            $typeId = DB::table('document_types')->where('slug', $slug)->value('id');

            if ($typeId === null) {
                continue;
            }

            DB::table('document_type_fields')
                ->where('document_type_id', $typeId)
                ->where('is_identifier', true)
                ->update([
                    'is_required' => true,
                    'value_pattern' => $format['pattern'],
                    'value_example' => $format['example'],
                    'value_hint' => $format['hint'],
                ]);
        }
    }

    public function down(): void
    {
        Schema::table('document_type_fields', function (Blueprint $table) {
            $table->dropColumn(['value_pattern', 'value_example', 'value_hint']);
        });
    }
};
