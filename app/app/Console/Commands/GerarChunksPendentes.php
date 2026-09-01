<?php

namespace App\Console\Commands;

use App\Jobs\GerarChunksPublicacao;
use App\Models\Publicacao;
use Illuminate\Console\Command;

/**
 * Rede de segurança para os chunks (extra, fora do F1-F9): encontra
 * publicações já ingeridas (processado_em preenchido, ou seja, texto
 * conhecido e válido) que ainda não têm nenhum chunk, e despacha o job.
 * Cobre publicações ingeridas antes desta funcionalidade existir (o
 * backfill inicial de todo o corpus) e as que o job nunca chegou a
 * processar.
 *
 * Prioriza as publicações mais longas primeiro: o assistente já tem um
 * recurso para publicações sem chunk (embedding do documento inteiro —
 * ver LegislacaoChatService::candidatosSemChunks), por isso as leis curtas
 * já funcionam razoavelmente bem sem chunks. São as leis longas ("códigos")
 * que o chunking veio corrigir a sério (ver README) — processá-las
 * primeiro entrega o valor real mais depressa, mesmo sem acelerar o tempo
 * total do backfill.
 */
class GerarChunksPendentes extends Command
{
    protected $signature = 'legislacao:gerar-chunks-pendentes
        {--limite=500 : Número máximo de publicações a despachar nesta corrida}';

    protected $description = 'Despacha jobs de chunking+embedding para publicações sem chunks (extra, fora do F1-F9), leis mais longas primeiro';

    public function handle(): int
    {
        $limite = (int) $this->option('limite');

        $pendentes = Publicacao::query()
            ->whereNotNull('processado_em')
            ->whereDoesntHave('chunks')
            ->orderByRaw('length(texto_completo) desc')
            ->limit($limite)
            ->pluck('id');

        foreach ($pendentes as $id) {
            GerarChunksPublicacao::dispatch($id);
        }

        $this->info("{$pendentes->count()} publicação(ões) despachada(s) para geração de chunks.");

        return self::SUCCESS;
    }
}
