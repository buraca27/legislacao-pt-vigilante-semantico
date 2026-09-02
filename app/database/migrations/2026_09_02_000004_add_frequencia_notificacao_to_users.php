<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Preferências de notificação (extra, fora do F1-F9): em vez de um email
 * por publicação relevante encontrada, o utilizador pode escolher receber
 * um único resumo diário com tudo o que foi encontrado nesse dia — ver
 * App\Console\Commands\EnviarResumoDiario.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('frequencia_notificacao', 20)->default('imediata')->after('is_admin');
        });

        Schema::table('notificacoes_enviadas', function (Blueprint $table) {
            // Marca quando uma notificação já foi incluída num resumo
            // diário — impede reenviá-la num resumo seguinte. Nula até lá.
            $table->timestamp('incluido_em_resumo_em')->nullable()->after('enviado_em');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('frequencia_notificacao');
        });

        Schema::table('notificacoes_enviadas', function (Blueprint $table) {
            $table->dropColumn('incluido_em_resumo_em');
        });
    }
};
