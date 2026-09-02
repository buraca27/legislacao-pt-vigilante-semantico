<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Auditoria\AuditLogger;
use Illuminate\Console\Command;

/**
 * Extra (fora do F1-F9): não existe UI de gestão de utilizadores nesta
 * versão, por isso promover/despromover um administrador é feito por
 * linha de comandos — consistente com o resto do projeto (ex.:
 * legislacao:gerar-chunks-pendentes), que já usa comandos artisan para
 * operações administrativas em vez de construir uma UI só para isso.
 */
class TornarUtilizadorAdmin extends Command
{
    protected $signature = 'user:tornar-admin
        {email : Email do utilizador a promover}
        {--revogar : Remove o estatuto de administrador em vez de o conceder}';

    protected $description = 'Promove (ou revoga) um utilizador a administrador (acesso à página de métricas)';

    public function handle(AuditLogger $auditoria): int
    {
        $email = $this->argument('email');
        $user = User::where('email', $email)->first();

        if ($user === null) {
            $this->error("Nenhum utilizador encontrado com o email {$email}.");

            return self::FAILURE;
        }

        $revogar = (bool) $this->option('revogar');
        $user->is_admin = ! $revogar;
        $user->save();

        $auditoria->registar(
            $revogar ? 'admin.revogado' : 'admin.promovido',
            null, // corre por linha de comandos, sem utilizador autenticado por trás
            ['email' => $email],
        );

        $this->info($revogar
            ? "{$email} deixou de ser administrador."
            : "{$email} é agora administrador.");

        return self::SUCCESS;
    }
}
