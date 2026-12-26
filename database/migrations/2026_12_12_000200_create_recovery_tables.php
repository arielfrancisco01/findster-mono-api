<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recovery_requests', function (Blueprint $table) {
            $table->id();
            $table->string('public_code', 16)->nullable()->unique(); // R-1001
            $table->foreignId('found_document_id')->constrained('documents')->cascadeOnDelete();
            $table->foreignId('claimant_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('lost_document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('delivered_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('collection_point_id')->nullable()->constrained('collection_points')->nullOnDelete();
            $table->string('status', 24)->default('pendente')->index();
            $table->text('claimant_message')->nullable(); // cifrado
            $table->text('decision_note')->nullable(); // cifrado: motivo, pedido de informação ou instruções
            $table->date('collect_until')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index(['found_document_id', 'status']);
            $table->index(['claimant_id', 'status']);
        });

        Schema::create('recovery_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recovery_request_id')->constrained('recovery_requests')->cascadeOnDelete();
            $table->foreignId('question_id')->nullable()->constrained('document_type_questions')->nullOnDelete();
            $table->string('question', 255); // cópia do texto no momento do pedido
            $table->text('answer'); // cifrado
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('recovery_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recovery_request_id')->constrained('recovery_requests')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete(); // null = sistema
            $table->string('type', 24);
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24)->nullable();
            $table->text('note')->nullable(); // cifrado
            $table->timestamp('created_at')->useCurrent();

            $table->index('recovery_request_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recovery_events');
        Schema::dropIfExists('recovery_answers');
        Schema::dropIfExists('recovery_requests');
    }
};
