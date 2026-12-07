<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ocr_processes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained('documents')->cascadeOnDelete();
            $table->string('status', 25)->index();
            $table->string('engine', 30)->nullable();
            $table->char('image_sha256', 64); // imagem a que este resultado se refere
            $table->decimal('average_confidence', 4, 3)->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->json('warnings')->nullable();
            $table->longText('result')->nullable(); // CIFRADO: texto lido, palavras e sugestões
            $table->string('error_message', 255)->nullable();
            $table->unsignedTinyInteger('attempts')->default(1);
            $table->timestamp('consented_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['document_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ocr_processes');
    }
};
