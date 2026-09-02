<?php

namespace App\Services\LegalizePt;

use App\Exceptions\LegalizePtSyncException;
use App\Models\HistoricoAlteracao;
use App\Models\Publicacao;
use Illuminate\Support\Facades\Log;

/**
 * F7, extra: reconstrói o histórico de alterações de UMA lei específica a
 * partir de todo o histórico de commits do legalize-pt que tocam o
 * respetivo ficheiro — ao contrário do F1, que só regista alterações
 * detetadas a partir do momento em que o sistema começa a acompanhar essa
 * lei (ver "Limitações conhecidas" no README).
 *
 * Deliberadamente só para uma lei de cada vez, sob pedido do utilizador —
 * fazer isto para as ~110 mil publicações de uma vez seria um trabalho de
 * importação à parte, fora do âmbito. Para uma lei individual, `git log`
 * sobre um único caminho é rápido mesmo num repositório deste tamanho.
 */
class CarregarHistoricoCompletoService
{
    public function __construct(
        private readonly GitRepository $repo,
        private readonly DiplomaAlteradorHeuristica $heuristica,
    ) {}

    /**
     * @return int número de entradas novas criadas em historico_alteracoes
     *
     * @throws LegalizePtSyncException
     */
    public function carregar(Publicacao $publicacao): int
    {
        if ($publicacao->origem_path === null) {
            return 0;
        }

        $this->repo->ensureCloned();
        // O checkout normal é raso (--depth=1, ver GitRepository::ensureCloned())
        // — sem histórico não há o que percorrer aqui. Só esta
        // funcionalidade específica paga o custo de o obter, e só na
        // primeira vez que for pedida.
        $this->repo->ensureFullHistory();

        $commits = $this->repo->allCommitsTouching($publicacao->origem_path);

        $hashesExistentes = HistoricoAlteracao::where('publicacao_id', $publicacao->id)
            ->pluck('hash_commit')
            ->all();

        $criadas = 0;
        $corpoAnterior = null;

        foreach ($commits as $indice => $commit) {
            $bruto = $this->repo->readFileAtCommit($commit['hash'], $publicacao->origem_path);
            $corpoAtual = $bruto === null ? null : $this->extrairCorpo($bruto, $publicacao->origem_path);

            $ehPrimeiraVersao = $indice === 0;
            $jaRegistado = in_array($commit['hash'], $hashesExistentes, true);
            $textoMudou = $corpoAtual !== $corpoAnterior;

            if (! $ehPrimeiraVersao && ! $jaRegistado && $textoMudou) {
                HistoricoAlteracao::create([
                    'publicacao_id' => $publicacao->id,
                    'versao_anterior_texto' => $corpoAnterior,
                    'versao_nova_texto' => $corpoAtual,
                    'data_alteracao' => substr($commit['date'], 0, 10),
                    // Ver DiplomaAlteradorHeuristica — heurística, pode
                    // errar; a UI assinala sempre isto como "provável".
                    'diploma_alterador_eli_id' => $corpoAtual !== null
                        ? $this->heuristica->inferir($corpoAnterior, $corpoAtual)
                        : null,
                    'hash_commit' => $commit['hash'],
                ]);
                $criadas++;
            }

            $corpoAnterior = $corpoAtual;
        }

        return $criadas;
    }

    /**
     * Extrai só o corpo (sem o frontmatter YAML), para consistência com
     * como o F1 guarda texto_completo/versao_nova_texto. Versões muito
     * antigas do ficheiro podem ter um formato de frontmatter ligeiramente
     * diferente do atual — se o parser rigoroso (PublicacaoFrontmatter)
     * falhar, cai para o conteúdo em bruto em vez de perder essa versão do
     * histórico.
     */
    private function extrairCorpo(string $bruto, string $origemPath): string
    {
        try {
            return PublicacaoFrontmatter::fromRawFile($bruto, $origemPath)->corpo;
        } catch (FrontmatterParseException $e) {
            Log::warning('legislacao:historico-completo - frontmatter não reconhecido numa versão antiga, a usar conteúdo em bruto', [
                'origem_path' => $origemPath,
                'erro' => $e->getMessage(),
            ]);

            return $bruto;
        }
    }
}
