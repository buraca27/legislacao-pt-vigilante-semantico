<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notificações push (extra, fora do F1-F9) — um utilizador pode ter mais
 * do que uma subscrição (vários dispositivos: telemóvel, portátil, etc.),
 * cada uma ligada a um endpoint do serviço de push do browser (nunca ao
 * mesmo tempo o mesmo endpoint duas vezes, daí o unique).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('push_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('endpoint', 500)->unique();
            $table->string('chave_p256dh');
            $table->string('chave_auth');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('push_subscriptions');
    }
};
