<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Log de auditoria de admin (extra, fora do F1-F9). `user_id` nullable —
 * algumas ações auditadas são despoletadas pela linha de comandos ou pelo
 * scheduler (ex.: promover um utilizador via `user:tornar-admin`, um
 * backup agendado), sem nenhum utilizador autenticado por trás.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('acao', 100);
            $table->json('detalhes')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_audit_logs');
    }
};
