<?php

namespace App\Services\Llm;

use App\Exceptions\OllamaException;
use App\Models\PerfilInteresse;
use App\Models\Publicacao;
use Illuminate\Support\Facades\Log;

/**
 * F5 — gera, via Ollama local, uma frase explicando por que uma publicação
 * é relevante para um perfil de interesse.
 *
 * Nunca lança exceção para fora: se o Ollama falhar ou fizer timeout,
 * devolve null e quem chama envia a notificação sem explicação (critério
 * de aceitação da F5 — nunca bloqueia o fluxo principal).
 */
class ExplicacaoRelevanciaService
{
    public function __construct(private readonly OllamaClient $ollama) {}

    public function gerar(PerfilInteresse $perfil, Publicacao $publicacao): ?string
    {
        $inicio = microtime(true);

        $prompt = $this->construirPrompt($perfil, $publicacao);

        try {
            $explicacao = $this->ollama->gerar($prompt);
        } catch (OllamaException $e) {
            Log::warning('F5: falha ao gerar explicação via Ollama, a notificação seguirá sem explicação', [
                'perfil_interesse_id' => $perfil->id,
                'publicacao_id' => $publicacao->id,
                'erro' => $e->getMessage(),
                'latencia_ms' => round((microtime(true) - $inicio) * 1000, 1),
            ]);

            return null;
        }

        Log::info('F5: explicação gerada', [
            'perfil_interesse_id' => $perfil->id,
            'publicacao_id' => $publicacao->id,
            'latencia_ms' => round((microtime(true) - $inicio) * 1000, 1),
        ]);

        return $explicacao === '' ? null : $explicacao;
    }

    private function construirPrompt(PerfilInteresse $perfil, Publicacao $publicacao): string
    {
        $trecho = mb_substr($publicacao->texto_completo, 0, 600);

        return <<<PROMPT
            Explica, numa única frase e em português europeu, porque é que a publicação do Diário da República abaixo pode ser relevante para alguém com este interesse: "{$perfil->descricao_texto}".

            Título da publicação: "{$publicacao->titulo}"
            Trecho do texto: "{$trecho}"

            Responde apenas com a frase explicativa, sem introduções, sem aspas, sem repetir o título.
            PROMPT;
    }
}
