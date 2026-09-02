<?php

namespace App\Http\Controllers;

use App\Exceptions\ChatLlmException;
use App\Exceptions\EmbeddingsServiceException;
use App\Http\Requests\PerguntarChatRequest;
use App\Models\Conversa;
use App\Models\MensagemConversa;
use App\Models\User;
use App\Services\Chat\LegislacaoChatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Assistente de perguntas sobre legislação (RAG). Funcionalidade extra,
 * fora do âmbito F1-F9 da spec original — ver README. O histórico de
 * conversas (também extra) é guardado aqui: cada pergunta+resposta fica
 * associada a uma Conversa, para sobreviver a um refresh da página ou
 * voltar a ela mais tarde — antes disto, tudo vivia só em estado React.
 */
class ChatController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('Chat/Index', [
            'conversas' => $this->listarConversas($request->user()),
            'conversaAtual' => null,
        ]);
    }

    public function show(Request $request, Conversa $conversa): Response
    {
        abort_unless($conversa->user_id === $request->user()->id, 403);

        return Inertia::render('Chat/Index', [
            'conversas' => $this->listarConversas($request->user()),
            'conversaAtual' => [
                'id' => $conversa->id,
                'mensagens' => $conversa->mensagens->map(fn (MensagemConversa $m) => [
                    'autor' => $m->autor,
                    'texto' => $m->texto,
                    'fontes' => $m->fontes ?? [],
                ]),
            ],
        ]);
    }

    public function destroy(Request $request, Conversa $conversa): RedirectResponse
    {
        abort_unless($conversa->user_id === $request->user()->id, 403);

        $conversa->delete();

        return redirect()->route('chat.index');
    }

    private function listarConversas(User $user): Collection
    {
        return $user->conversas()
            ->latest('updated_at')
            ->limit(30)
            ->get(['id', 'titulo', 'updated_at'])
            ->map(fn (Conversa $c) => [
                'id' => $c->id,
                'titulo' => $c->titulo ?? 'Conversa sem título',
            ]);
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
     *
     * A pergunta é gravada logo no início (não faz sentido perder-se numa
     * conversa que nunca chegou a ter resposta); a resposta do assistente
     * só é gravada no fim, com o texto completo já acumulado — gravar
     * token a token seria uma escrita à base de dados por token, sem
     * necessidade nenhuma.
     */
    public function perguntarStream(PerguntarChatRequest $request, LegislacaoChatService $chat): StreamedResponse
    {
        $pergunta = $request->validated('pergunta');
        $historico = $request->validated('historico', []);
        $user = $request->user();

        $conversaId = $request->validated('conversa_id');
        $conversa = $conversaId !== null ? Conversa::find($conversaId) : null;
        abort_if($conversa !== null && $conversa->user_id !== $user->id, 403);

        $novaConversa = $conversa === null;
        if ($novaConversa) {
            $conversa = Conversa::create([
                'user_id' => $user->id,
                // Título derivado da primeira pergunta, tal como um separador
                // de conversas de chat costuma fazer — não há UI para editar
                // isto manualmente, de propósito, para manter isto simples.
                'titulo' => Str::limit($pergunta, 60),
            ]);
        }

        MensagemConversa::create([
            'conversa_id' => $conversa->id,
            'autor' => 'utilizador',
            'texto' => $pergunta,
        ]);

        return response()->stream(function () use ($pergunta, $historico, $chat, $conversa, $novaConversa) {
            if ($novaConversa) {
                yield 'data: '.json_encode(['type' => 'conversa', 'id' => $conversa->id], JSON_UNESCAPED_UNICODE)."\n\n";
            }

            $textoAcumulado = '';
            $fontesAcumuladas = [];

            try {
                foreach ($chat->perguntarStream($pergunta, $historico) as $evento) {
                    if ($evento['type'] === 'fontes') {
                        $fontesAcumuladas = $evento['fontes']->map(fn ($p) => [
                            'id' => $p->id,
                            'titulo' => $p->titulo,
                            'eli_id' => $p->eli_id,
                            'score_similaridade' => round($p->score_similaridade, 4),
                        ])->values()->all();

                        $evento = ['type' => 'fontes', 'fontes' => $fontesAcumuladas];
                    } elseif ($evento['type'] === 'content') {
                        $textoAcumulado .= $evento['text'];
                    }

                    yield 'data: '.json_encode($evento, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n\n";
                }

                if ($textoAcumulado !== '') {
                    MensagemConversa::create([
                        'conversa_id' => $conversa->id,
                        'autor' => 'assistente',
                        'texto' => $textoAcumulado,
                        'fontes' => $fontesAcumuladas,
                    ]);
                    $conversa->touch();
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
