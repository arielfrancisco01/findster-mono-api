<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Dados comuns à frente de todos os documentos suportados. */
    private const KEEP = ['nome', 'numero'];

    public function up(): void
    {
        // Primeira versão: só o nome e o número (mais o tipo, que é o próprio tipo de documento).
        // Outros dados (filiação, datas, nacionalidade, categoria) não aparecem em todos os documentos.
        // Só se retiram as DEFINIÇÕES dos campos; valores que já estejam guardados em registos existentes
        // não se apagam (deixam de ser pedidos, lidos e mostrados).
        $typeIds = DB::table('document_types')
            ->whereIn('slug', config('document_numbers.supported'))
            ->pluck('id');

        DB::table('document_type_fields')
            ->whereIn('document_type_id', $typeIds)
            ->whereNotIn('key', self::KEEP)
            ->delete();
    }

    public function down(): void
    {
        // Não se recriam os campos retirados: voltar a correr o DocumentTypeSeeder repõe a definição actual.
    }
};
