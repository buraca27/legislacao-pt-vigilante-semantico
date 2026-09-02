<?php

namespace App\Console\Commands;

use App\Models\NotificacaoEnviada;
use App\Models\User;
use App\Services\Notificacoes\NotificacaoMailer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Preferência "resumo diário" (extra, fora do F1-F9) — para quem escolheu
 * isto em vez de um email por publicação (ver NotificarPerfis), agrupa
 * tudo o que foi encontrado desde o último resumo num único email.
 * `incluido_em_resumo_em` marca o que já foi mandado, para nunca repetir
 * a mesma notificação em dois resumos.
 */
class EnviarResumoDiario extends Command
{
    protected $signature = 'legislacao:enviar-resumo-diario';

    protected $description = 'Envia um resumo diário único aos utilizadores que escolheram essa preferência, em vez de um email por publicação';

    public function handle(NotificacaoMailer $mailer): int
    {
        $utilizadores = User::where('frequencia_notificacao', 'diaria')->get();

        $totalEnviados = 0;

        foreach ($utilizadores as $user) {
            // Partilha de perfis (extra, fora do F1-F9): inclui tanto os
            // perfis próprios como os partilhados com este utilizador.
            // Limitação conhecida e aceite: incluido_em_resumo_em é uma
            // única coluna, não por destinatário — se um perfil partilhado
            // tiver dois utilizadores com preferência "diária", o segundo
            // a receber o resumo do dia pode já não ver notificações que o
            // primeiro já tinha "consumido". Caso raro (dois donos/partilhados
            // do mesmo perfil, ambos em "diária"); resolver isso a sério
            // pediria uma tabela de acompanhamento por destinatário, fora
            // do âmbito desta versão.
            $notificacoes = NotificacaoEnviada::query()
                ->whereNull('incluido_em_resumo_em')
                ->whereHas('perfilInteresse', fn ($q) => $q
                    ->where('user_id', $user->id)
                    ->orWhereHas('utilizadoresPartilhados', fn ($q2) => $q2->where('users.id', $user->id)))
                ->with(['perfilInteresse', 'publicacao'])
                ->orderBy('enviado_em')
                ->get();

            if ($notificacoes->isEmpty()) {
                continue;
            }

            try {
                $mailer->enviarResumo($user, $notificacoes);
                NotificacaoEnviada::whereIn('id', $notificacoes->pluck('id'))->update(['incluido_em_resumo_em' => now()]);
                $totalEnviados++;
            } catch (Throwable $e) {
                // Mesmo raciocínio do F6: falha de envio fica registada,
                // não marca as notificações como incluídas (tentam-se de
                // novo no próximo resumo) nem trava o resto dos utilizadores.
                Log::error('legislacao:enviar-resumo-diario - falha ao enviar resumo', [
                    'user_id' => $user->id,
                    'erro' => $e->getMessage(),
                ]);
            }
        }

        $this->info("Concluído: {$totalEnviados} resumo(s) diário(s) enviado(s).");

        return self::SUCCESS;
    }
}
