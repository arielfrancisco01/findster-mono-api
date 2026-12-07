<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->string('public_code', 20)->nullable()->unique(); // P-1001 (perdido) / A-1002 (achado)
            $table->string('kind', 10)->index(); // lost | found
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('document_type_id')->nullable()->constrained('document_types')->nullOnDelete();
            $table->string('status', 30)->default('pendente')->index();
            $table->date('event_date')->nullable(); // data da perda ou do achado
            $table->foreignId('municipality_id')->nullable()->constrained('municipalities')->nullOnDelete();
            $table->string('neighbourhood', 120)->nullable();
            $table->string('landmark', 160)->nullable();
            $table->text('description')->nullable(); // nota privada; nunca pública
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->index(['kind', 'status', 'published_at']);
        });

        Schema::create('document_fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained('documents')->cascadeOnDelete();
            $table->string('key', 50);
            $table->text('value'); // cifrado pela aplicação (cast "encrypted")
            $table->string('source', 10)->default('manual'); // manual | ocr
            $table->decimal('confidence', 4, 3)->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();

            $table->unique(['document_id', 'key']);
        });

        Schema::create('document_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained('documents')->cascadeOnDelete();
            $table->string('variant', 10)->default('original'); // original | public (Fase 5)
            $table->string('disk', 20);
            $table->string('path', 255);
            $table->string('mime', 60);
            $table->unsignedInteger('size_bytes');
            $table->char('sha256', 64);
            $table->timestamps();

            $table->unique(['document_id', 'variant']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_images');
        Schema::dropIfExists('document_fields');
        Schema::dropIfExists('documents');
    }
};
