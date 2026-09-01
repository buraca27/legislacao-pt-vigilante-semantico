<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sistema de papéis mínimo (extra, fora do F1-F9): só o suficiente para
 * restringir a página de métricas (F9) a administradores — ver
 * App\Http\Middleware\EnsureUserIsAdmin. Uma coluna booleana em vez de uma
 * tabela de roles/permissions: só existe UM papel especial nesta versão,
 * uma tabela dedicada seria complexidade sem benefício real ainda.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_admin')->default(false)->after('password');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_admin');
        });
    }
};
