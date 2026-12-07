<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_types', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 40)->unique();
            $table->string('name', 120);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        // Campos que cada tipo de documento possui (configuráveis, não fixos no código).
        Schema::create('document_type_fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_type_id')->constrained('document_types')->cascadeOnDelete();
            $table->string('key', 50);
            $table->string('label', 120);
            $table->string('kind', 10)->default('text'); // text | date
            $table->boolean('is_required')->default(false);
            $table->boolean('is_identifier')->default(false); // ex.: número do documento
            $table->boolean('is_sensitive')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['document_type_id', 'key']);
        });

        // Perguntas de verificação por tipo (usadas no pedido de recuperação).
        Schema::create('document_type_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_type_id')->constrained('document_types')->cascadeOnDelete();
            $table->string('question', 255);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_type_questions');
        Schema::dropIfExists('document_type_fields');
        Schema::dropIfExists('document_types');
    }
};
