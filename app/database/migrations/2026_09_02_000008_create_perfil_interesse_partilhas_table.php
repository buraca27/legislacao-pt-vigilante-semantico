<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Partilhar perfis de interesse (extra, fora do F1-F9) — um perfil
 * continua a ter um único dono (`perfis_interesse.user_id`, quem o criou e
 * o único que o pode editar/apagar/partilhar), mas pode ser partilhado com
 * outros utilizadores, que passam a vê-lo e a receber as notificações
 * dele também. Tabela pivot própria (não reaproveitar user_id para uma
 * lista) porque é uma relação N:N real — um perfil pode ser partilhado
 * com várias pessoas, uma pessoa pode ter vários perfis partilhados
 * consigo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('perfil_interesse_partilhas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('perfil_interesse_id')->constrained('perfis_interesse')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['perfil_interesse_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('perfil_interesse_partilhas');
    }
};
