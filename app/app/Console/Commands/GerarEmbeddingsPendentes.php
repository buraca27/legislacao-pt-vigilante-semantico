<?php

namespace App\Console\Commands;

use App\Jobs\GerarEmbeddingPublicacao;
use App\Models\Publicacao;
use Illuminate\Console\Command;

/**
 * Rede de segurança da F2: encontra publicações ainda sem embedding
 * (processado_em IS NULL) e volta a despachar o job para elas. Cobre
 * publicações cujo job nunca chegou a correr (worker em baixo no momento
 * da ingestão) e as que esgotaram as tentativas da fila mas ainda estão
 * abaixo do limite de tentativas deste comando.
 */
class GerarEmbeddingsPendentes extends Command
{
    protected $signature = 'legislacao:gerar-embeddings-pendentes
        {--max-tentativas=5 : Não volta a tentar publicações com tentativas_embedding >= este valor}
        {--limite=500 : Número máximo de publicações a despachar nesta corrida}';

    protected $description = 'Despacha jobs de embedding para publicações pendentes (F2)';

    public function handle(): int
    {
        $maxTentativas = (int) $this->option('max-tentativas');
        $limite = (int) $this->option('limite');

        $pendentes = Publicacao::whereNull('processado_em')
            ->where('tentativas_embedding', '<', $maxTentativas)
            ->limit($limite)
            ->pluck('id');

        foreach ($pendentes as $id) {
            GerarEmbeddingPublicacao::dispatch($id);
        }

        $this->info("{$pendentes->count()} publicação(ões) despachada(s) para geração de embedding.");

        $desistidas = Publicacao::whereNull('processado_em')
            ->where('tentativas_embedding', '>=', $maxTentativas)
            ->count();

        if ($desistidas > 0) {
            $this->warn("{$desistidas} publicação(ões) atingiram o limite de tentativas e não foram despachadas.");
        }

        return self::SUCCESS;
    }
}
