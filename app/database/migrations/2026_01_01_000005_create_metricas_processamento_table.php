<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('metricas_processamento', function (Blueprint $table) {
            $table->id();
            $table->date('data')->unique();
            $table->unsignedInteger('publicacoes_processadas')->default(0);
            $table->unsignedInteger('publicacoes_com_erro')->default(0);
            $table->float('latencia_media_embedding_ms')->nullable();
            $table->unsignedInteger('notificacoes_enviadas')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('metricas_processamento');
    }
};
