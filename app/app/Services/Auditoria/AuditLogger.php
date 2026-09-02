<?php

namespace App\Services\Auditoria;

use App\Models\AdminAuditLog;
use App\Models\User;

/**
 * Log de auditoria de admin (extra, fora do F1-F9) — só as poucas ações
 * administrativas reais que este projeto tem hoje (promover/revogar
 * admin, backups); não um log genérico de toda a atividade da aplicação.
 */
class AuditLogger
{
    public function registar(string $acao, ?User $user = null, array $detalhes = []): void
    {
        AdminAuditLog::create([
            'user_id' => $user?->id,
            'acao' => $acao,
            'detalhes' => $detalhes === [] ? null : $detalhes,
        ]);
    }
}
