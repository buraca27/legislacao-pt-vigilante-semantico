<?php

namespace App\Http\Controllers;

use App\Models\AdminAuditLog;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Log de auditoria de admin (extra, fora do F1-F9) — restrito a
 * administradores, tal como /metricas.
 */
class AdminAuditLogController extends Controller
{
    public function index(): Response
    {
        $logs = AdminAuditLog::with('user:id,name,email')
            ->orderByDesc('created_at')
            ->paginate(30)
            ->through(fn (AdminAuditLog $log) => [
                'id' => $log->id,
                'acao' => $log->acao,
                'detalhes' => $log->detalhes,
                'utilizador' => $log->user?->name ?? 'sistema (linha de comandos / agendado)',
                'created_at' => $log->created_at->toIso8601String(),
            ]);

        return Inertia::render('Admin/Auditoria', [
            'logs' => $logs,
        ]);
    }
}
