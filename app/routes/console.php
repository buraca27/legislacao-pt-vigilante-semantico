<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// F1 — sincroniza o legalize-pt de hora a hora. Um `git fetch` sem
// novidades é barato, e como o legalize-pt costuma estar atualizado no
// próprio dia (ou no dia seguinte) da publicação oficial, verificar com
// mais frequência é o que realmente aproxima o sistema de "no mesmo dia" —
// não faz sentido ir buscar dados diretamente à DRE para isto (ver README:
// não há API pública documentada, só uma API interna não documentada que o
// próprio legalize-pt já consome).
Schedule::command('legislacao:ingerir')
    ->hourly()
    ->withoutOverlapping()
    ->onOneServer();

// F2 — rede de segurança: qualquer publicação que tenha ficado sem
// embedding (worker em baixo, job esgotou tentativas) é despachada de novo.
Schedule::command('legislacao:gerar-embeddings-pendentes')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->onOneServer();

// Extra (fora do F1-F9) — rede de segurança dos chunks do assistente de
// chat: mesmo motivo do comando de embeddings pendentes acima.
Schedule::command('legislacao:gerar-chunks-pendentes')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->onOneServer();

// F4/F5/F6 — motor de matching: compara publicações novas contra perfis
// ativos, gera explicação e envia notificações. De 2 em 2 horas (não só à
// noite) para acompanhar o F1 agora horário; janela de 3h (não as 24h por
// omissão do comando) para não voltar a varrer publicações já avaliadas
// nas corridas anteriores no mesmo dia.
Schedule::command('legislacao:notificar-perfis', ['--janela-horas' => 3])
    ->everyTwoHours()
    ->withoutOverlapping()
    ->onOneServer();

// F9 — fecha as métricas do dia (garante que existe uma linha mesmo em
// dias sem nenhuma publicação nova).
Schedule::command('legislacao:fechar-metricas-do-dia')
    ->dailyAt('23:55')
    ->onOneServer();

// Preferências de notificação (extra, fora do F1-F9) — resumo diário para
// quem escolheu essa preferência. De manhã, depois de qualquer corrida
// noturna do notificar-perfis ter tido oportunidade de gerar notificações.
Schedule::command('legislacao:enviar-resumo-diario')
    ->dailyAt('08:00')
    ->onOneServer();

// Backups automáticos (extra, fora do F1-F9) — de madrugada, fora das
// janelas de ingestão/embeddings mais pesadas, para não competir por CPU
// nem apanhar a base de dados a meio de uma escrita grande.
Schedule::command('legislacao:backup-bd')
    ->dailyAt('04:00')
    ->onOneServer();
