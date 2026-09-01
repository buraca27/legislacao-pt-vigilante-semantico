<?php

namespace App\Http\Controllers;

use App\Exceptions\ChatLlmException;
use App\Exceptions\EmbeddingsServiceException;
use App\Http\Requests\PerguntarChatRequest;
use App\Services\Chat\LegislacaoChatService;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Assistente de perguntas sobre legislação (RAG). Funcionalidade extra,
 * fora do âmbito F1-F9 da spec original — ver README.
 */
class ChatController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Chat/Index');
    }

    public function perguntar(PerguntarChatRequest $request, LegislacaoChatService $chat): JsonResponse
    {
        try {
            $resultado = $chat->perguntar($request->validated('pergunta'), $request->validated('historico', []));
        } catch (EmbeddingsServiceException $e) {
            return response()->json([
                'erro' => 'Não foi possível processar a pergunta agora (serviço de embeddings indisponível). Tenta novamente dentro de momentos.',
            ], 503);
        } catch (ChatLlmException $e) {
            return response()->json([
                'erro' => 'Não foi possível gerar uma resposta agora (o assistente de IA está indisponível). Tenta novamente dentro de momentos.',
            ], 503);
        }

        return response()->json([
            'resposta' => $resultado['resposta'],
            'fontes' => $resultado['fontes']->map(fn ($p) => [
                'id' => $p->id,
                'titulo' => $p->titulo,
                'eli_id' => $p->eli_id,
                'score_similaridade' => round($p->score_similaridade, 4),
            ])->values(),
        ]);
    }

    /**
     * Mesma coisa que perguntar(), mas em streaming (SSE) — a resposta vai
     * aparecendo à medida que o LLM a gera, em vez de o browser esperar
     * pela resposta completa (importante com modelos "thinking", que podem
     * demorar minutos). Erros já não podem mudar o código HTTP (o
     * streaming já começou), por isso vêm como um evento `erro` em vez de
     * um status 503.
     */
    public function perguntarStream(PerguntarChatRequest $request, LegislacaoChatService $chat): StreamedResponse
    {
        $pergunta = $request->validated('pergunta');
        $historico = $request->validated('historico', []);

        return response()->stream(function () use ($pergunta, $historico, $chat) {
            try {
                foreach ($chat->perguntarStream($pergunta, $historico) as $evento) {
                    if ($evento['type'] === 'fontes') {
                        $evento = [
                            'type' => 'fontes',
                            'fontes' => $evento['fontes']->map(fn ($p) => [
                                'id' => $p->id,
                                'titulo' => $p->titulo,
                                'eli_id' => $p->eli_id,
                                'score_similaridade' => round($p->score_similaridade, 4),
                            ])->values(),
                        ];
                    }

                    yield 'data: '.json_encode($evento, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n\n";
                }
            } catch (EmbeddingsServiceException $e) {
                yield 'data: '.json_encode([
                    'type' => 'erro',
                    'text' => 'Não foi possível processar a pergunta agora (serviço de embeddings indisponível). Tenta novamente dentro de momentos.',
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n\n";
            } catch (ChatLlmException $e) {
                yield 'data: '.json_encode([
                    'type' => 'erro',
                    'text' => 'Não foi possível gerar uma resposta agora (o assistente de IA está indisponível). Tenta novamente dentro de momentos.',
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n\n";
            } catch (\Throwable $e) {
                // Rede de segurança: qualquer exceção não prevista chegar
                // aqui (headers já enviados, o streaming já começou) NUNCA
                // pode ser deixada escapar para o handler global do Laravel
                // — ele tentaria mudar o código HTTP e rebentava com um
                // fatal "headers already sent" em vez de um erro limpo para
                // o utilizador. Confirmado ao vivo: foi exatamente isto que
                // aconteceu antes de OpenAiCompatibleClient::chatStream()
                // apanhar as suas próprias falhas de leitura do stream.
                report($e);
                yield 'data: '.json_encode([
                    'type' => 'erro',
                    'text' => 'Ocorreu um erro inesperado a gerar a resposta. Tenta novamente dentro de momentos.',
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n\n";
            }

            yield "data: [DONE]\n\n";
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
        ]);
    }
}
