<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PerguntarChatRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'pergunta' => ['required', 'string', 'min:5', 'max:500'],
            // Histórico da conversa (extra, fora do F1-F9): 8 mensagens =
            // 4 trocas pergunta/resposta. Limite imposto aqui, não só
            // confiado no frontend — evita um pedido malicioso a inflar o
            // contexto enviado ao LLM (tempo de resposta e custo de
            // tokens) com um histórico artificialmente grande.
            'historico' => ['sometimes', 'array', 'max:8'],
            'historico.*.autor' => ['required', 'string', 'in:utilizador,assistente'],
            'historico.*.texto' => ['required', 'string', 'max:2000'],
            // Histórico de conversas (extra, fora do F1-F9): quando
            // presente, a pergunta e a resposta ficam gravadas nesta
            // conversa em vez de criarem uma nova. A pertença ao
            // utilizador autenticado é verificada no controller, não aqui
            // (FormRequest não tem acesso direto ao model resolvido).
            'conversa_id' => ['sometimes', 'nullable', 'integer', 'exists:conversas,id'],
        ];
    }
}
