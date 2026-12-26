<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_matches', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique(); // identificador exposto na API (ULID)
            $table->foreignId('lost_document_id')->constrained('documents')->cascadeOnDelete();
            $table->foreignId('found_document_id')->constrained('documents')->cascadeOnDelete();
            $table->unsignedTinyInteger('score'); // 0 a 100
            $table->string('classification', 12)->index(); // forte | provavel | fraca
            $table->string('status', 15)->default('ativa')->index(); // ativa | descartada
            $table->json('breakdown')->nullable(); // sinais usados (sem dados pessoais)
            $table->timestamp('notified_at')->nullable();
            $table->timestamp('dismissed_at')->nullable();
            $table->timestamps();

            // Um par perdido/achado existe uma única vez.
            $table->unique(['lost_document_id', 'found_document_id']);
            $table->index('found_document_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_matches');
    }
};
