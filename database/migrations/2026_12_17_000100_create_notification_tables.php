<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Notificações internas (tabela padrão do Laravel: canal «database»).
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        // Caixa de saída dos emails: um comando agendado envia e volta a tentar, sem workers permanentes.
        Schema::create('email_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('type', 40);
            $table->string('subject', 200);
            $table->text('body'); // só códigos e frases genéricas: nunca dados pessoais
            $table->string('action_url', 255)->nullable();
            $table->string('status', 12)->default('pendente'); // pendente | enviado | falhado | cancelado
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('last_error', 255)->nullable(); // classe do erro e mensagem sem emails
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'next_attempt_at']);
        });

        Schema::table('users', function (Blueprint $table) {
            // O cidadão pode desligar os emails; as notificações internas ficam sempre.
            $table->boolean('notify_by_email')->default(true)->after('is_active');
        });

        Schema::table('recovery_requests', function (Blueprint $table) {
            $table->timestamp('reminder_sent_at')->nullable()->after('collect_until'); // lembrete do prazo, enviado uma só vez
        });
    }

    public function down(): void
    {
        Schema::table('recovery_requests', fn (Blueprint $table) => $table->dropColumn('reminder_sent_at'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('notify_by_email'));
        Schema::dropIfExists('email_deliveries');
        Schema::dropIfExists('notifications');
    }
};
