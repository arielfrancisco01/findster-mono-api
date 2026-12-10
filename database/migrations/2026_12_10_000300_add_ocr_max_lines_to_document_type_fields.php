<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('document_type_fields', function (Blueprint $table) {
            // Quantas linhas impressas o valor pode ocupar (ex.: nome em 2 linhas, filiação em 5).
            $table->unsignedTinyInteger('ocr_max_lines')->default(1)->after('ocr_pattern');
        });
    }

    public function down(): void
    {
        Schema::table('document_type_fields', function (Blueprint $table) {
            $table->dropColumn('ocr_max_lines');
        });
    }
};
