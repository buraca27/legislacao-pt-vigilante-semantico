<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notificacoes_enviadas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('perfil_interesse_id')->constrained('perfis_interesse')->cascadeOnDelete();
            $table->foreignId('publicacao_id')->constrained('publicacoes')->cascadeOnDelete();
            $table->float('score_similaridade');
            $table->text('explicacao_gerada')->nullable();
            $table->timestamp('enviado_em')->useCurrent();

            // Impede notificar duas vezes o mesmo par perfil/publicação —
            // é o mecanismo que a F4 usa para nunca re-notificar.
            $table->unique(['perfil_interesse_id', 'publicacao_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notificacoes_enviadas');
    }
};
