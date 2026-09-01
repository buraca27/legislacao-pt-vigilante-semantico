<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sistema de papéis mínimo (extra, fora do F1-F9) — ver a migration
 * add_is_admin_to_users_table. Aplicado só à página de métricas (F9); o
 * resto da aplicação continua acessível a qualquer utilizador autenticado,
 * tal como a spec original permitia.
 */
class EnsureUserIsAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()?->is_admin === true, 403);

        return $next($request);
    }
}
