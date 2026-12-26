<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('document_fields', function (Blueprint $table) {
            // HMAC-SHA256 do valor normalizado (só para campos identificadores, ex.: número do documento).
            // Permite procurar por igualdade sem decifrar nem guardar o número em claro.
            $table->char('value_blind_index', 64)->nullable()->after('value');
            $table->index(['key', 'value_blind_index'], 'document_fields_key_blind_index');
        });
    }

    public function down(): void
    {
        Schema::table('document_fields', function (Blueprint $table) {
            $table->dropIndex('document_fields_key_blind_index');
            $table->dropColumn('value_blind_index');
        });
    }
};
