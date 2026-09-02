<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Microserviço de embeddings
    |--------------------------------------------------------------------------
    */
    'embeddings' => [
        'url' => env('EMBEDDINGS_SERVICE_URL', 'http://localhost:8000'),
        'timeout' => (int) env('EMBEDDINGS_SERVICE_TIMEOUT', 30),
    ],

    /*
    |--------------------------------------------------------------------------
    | Ollama (explicação em linguagem natural do match, F5)
    |--------------------------------------------------------------------------
    */
    'ollama' => [
        'url' => env('OLLAMA_URL', 'http://localhost:11434'),
        'model' => env('OLLAMA_MODEL', 'mistral:7b'),
        'timeout' => (int) env('OLLAMA_TIMEOUT', 20),
    ],

    /*
    |--------------------------------------------------------------------------
    | Repositório legalize-pt (fonte de dados)
    |--------------------------------------------------------------------------
    | https://github.com/legalize-dev/legalize-pt (MIT/domínio público) —
    | ver crédito no README. NÃO reconstruímos a ingestão de legislação a
    | partir da fonte oficial; consumimos este repositório já versionado.
    */
    'legalize_pt' => [
        'repo_url' => env('LEGALIZE_PT_REPO_URL', 'https://github.com/legalize-dev/legalize-pt.git'),
        'repo_path' => env('LEGALIZE_PT_REPO_PATH', storage_path('app/legalize-pt')),
    ],

    /*
    |--------------------------------------------------------------------------
    | Matching semântico
    |--------------------------------------------------------------------------
    */
    'threshold_default' => (float) env('PERFIL_THRESHOLD_DEFAULT', 0.75),

    /*
    |--------------------------------------------------------------------------
    | Assistente de chat sobre legislação (extra, fora do F1-F9 da spec)
    |--------------------------------------------------------------------------
    | Cliente com API compatível com OpenAI — funciona com LM Studio (usado
    | em desenvolvimento) e também com o próprio Ollama, que expõe este
    | mesmo formato em /v1 além da sua API nativa (usada só pela F5).
    */
    'chat' => [
        'url' => env('CHAT_LLM_URL', 'http://host.docker.internal:1234/v1'),
        'model' => env('CHAT_LLM_MODEL', 'qwen/qwen3.5-9b'),
        // Modelos "thinking" (ex.: Qwen3.5) gastam muitos tokens em
        // raciocínio interno antes de responderem — 10s só para dizer "ok"
        // num teste real. Com o contexto completo do RAG (várias leis +
        // pergunta), 60s não chegava; 180s foi o que funcionou na prática.
        'timeout' => (int) env('CHAT_LLM_TIMEOUT', 180),
        // Pedido explícito: "quero que a IA pense menos" — este raciocínio
        // interno é o que tornava o assistente lento (ver nota do timeout
        // acima). Qwen3(.5) lê um sufixo "/think" ou "/no_think" na ÚLTIMA
        // mensagem do utilizador para ligar/desligar o raciocínio por
        // pedido — é o próprio template de chat do modelo que o interpreta
        // (documentado pela Qwen, funciona tanto no LM Studio como no
        // Ollama sem precisar de configuração no servidor), por isso
        // LegislacaoChatService acrescenta esse sufixo com base nesta
        // opção. Predefinição agora a false — pensar menos, responder mais
        // depressa. Nota: só faz algo com um modelo Qwen3/3.5; com outro
        // modelo o sufixo é só texto literal inofensivo no fim da
        // pergunta.
        'thinking' => (bool) env('CHAT_LLM_THINKING', false),
        'max_fontes' => (int) env('CHAT_MAX_FONTES', 8),
        // 0.3 parecia razoável "no papel", mas uma verificação manual real
        // mostrou que o multilingual-e5-base dá ~0.73 de similaridade de
        // cosseno entre uma pergunta sobre TVDE e um texto sobre pastéis de
        // nata — ou seja, textos SEM relação nenhuma. O "chão" deste modelo
        // para pares não relacionados anda pelos 0.70-0.75, não perto de 0;
        // um threshold de 0.3 não filtrava nada de facto. 0.8 é uma
        // primeira correção com base nesta observação real (só 2 pontos de
        // dados — TVDE~0.87 relevante, pastéis~0.73 não relevante — não é
        // uma calibração rigorosa, mas é melhor do que um número não
        // verificado). A instrução no prompt do sistema para o LLM dizer
        // "não sei" quando o contexto não responde à pergunta continua a
        // ser a proteção principal contra alucinação; isto é só a primeira
        // camada, para poupar uma chamada ao LLM quando a recuperação nem
        // se aproxima do tema.
        'threshold_minimo' => (float) env('CHAT_THRESHOLD_MINIMO', 0.8),
    ],

    /*
    |--------------------------------------------------------------------------
    | Notificações push (extra, fora do F1-F9)
    |--------------------------------------------------------------------------
    | Web Push (protocolo padrão, via minishlink/web-push) — alternativa ao
    | email (F6) para quem instalar a PWA. As chaves VAPID identificam este
    | servidor perante o serviço de push do browser (ex.: FCM no Chrome);
    | gerar um par novo com Minishlink\WebPush\VAPID::createVapidKeys().
    */
    'push' => [
        'vapid_public_key' => env('VAPID_PUBLIC_KEY'),
        'vapid_private_key' => env('VAPID_PRIVATE_KEY'),
        'vapid_subject' => env('VAPID_SUBJECT', 'mailto:exemplo@dominio.pt'),
    ],

];
