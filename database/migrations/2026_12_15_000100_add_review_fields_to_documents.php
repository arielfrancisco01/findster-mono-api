<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            // Revisão pela equipa (aprovar/rejeitar um achado em verificação).
            $table->text('review_note')->nullable()->after('published_at'); // cifrado: motivo da rejeição, visível ao dono
            $table->foreignId('reviewed_by_id')->nullable()->after('review_note')->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable()->after('reviewed_by_id');
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reviewed_by_id');
            $table->dropColumn(['review_note', 'reviewed_at']);
        });
    }
};
