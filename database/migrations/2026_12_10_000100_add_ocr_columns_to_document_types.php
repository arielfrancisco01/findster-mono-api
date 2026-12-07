<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('document_types', function (Blueprint $table) {
            $table->json('ocr_keywords')->nullable()->after('sort_order');
        });

        Schema::table('document_type_fields', function (Blueprint $table) {
            $table->json('ocr_labels')->nullable()->after('is_sensitive');   // rótulos impressos no documento
            $table->string('ocr_pattern', 255)->nullable()->after('ocr_labels'); // regex do valor (ex.: nº do BI)
        });
    }

    public function down(): void
    {
        Schema::table('document_type_fields', function (Blueprint $table) {
            $table->dropColumn(['ocr_labels', 'ocr_pattern']);
        });

        Schema::table('document_types', function (Blueprint $table) {
            $table->dropColumn('ocr_keywords');
        });
    }
};
