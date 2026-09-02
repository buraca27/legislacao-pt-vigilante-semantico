<?php

namespace App\Providers;

use App\Services\Embeddings\EmbeddingsClient;
use App\Services\LegalizePt\GitRepository;
use App\Services\Llm\OllamaClient;
use App\Services\Llm\OpenAiCompatibleClient;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Minishlink\WebPush\WebPush;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(EmbeddingsClient::class, fn () => new EmbeddingsClient(
            baseUrl: config('legislacao.embeddings.url'),
            timeoutSeconds: config('legislacao.embeddings.timeout'),
        ));

        $this->app->singleton(OllamaClient::class, fn () => new OllamaClient(
            baseUrl: config('legislacao.ollama.url'),
            model: config('legislacao.ollama.model'),
            timeoutSeconds: config('legislacao.ollama.timeout'),
        ));

        $this->app->singleton(OpenAiCompatibleClient::class, fn () => new OpenAiCompatibleClient(
            baseUrl: config('legislacao.chat.url'),
            model: config('legislacao.chat.model'),
            timeoutSeconds: config('legislacao.chat.timeout'),
        ));

        // Não é singleton de propósito: usado pelo comando F1 via `new`
        // direto (não DI) e por CarregarHistoricoCompletoService via DI —
        // um binding fresco a cada resolução evita ficar preso a um
        // repo_path/repo_url resolvido cedo demais (importa sobretudo nos
        // testes, que mudam a config a meio da execução).
        $this->app->bind(GitRepository::class, fn () => new GitRepository(
            repoUrl: config('legislacao.legalize_pt.repo_url'),
            repoPath: config('legislacao.legalize_pt.repo_path'),
        ));

        // Bug real corrigido: o construtor de WebPush valida a chave VAPID
        // de imediato (65 bytes decodificados) sempre que a chave 'VAPID'
        // está presente no array de auth — mesmo com string vazia, o que
        // rebentava (ErrorException) só de RESOLVER este singleton, antes
        // de sequer se tentar enviar um push a sério. Isto ficou invisível
        // localmente (o .env real tem chaves geradas), mas partia sempre
        // o CI (.env.example, chaves vazias por omissão) e qualquer
        // instalação nova sem `VAPID_PUBLIC_KEY`/`VAPID_PRIVATE_KEY`
        // configuradas — como o SENTRY_LARAVEL_DSN vazio, mas sem o mesmo
        // cuidado de "SDK inerte sem configuração". Corrigido: só passa
        // 'VAPID' ao construtor quando as duas chaves estão preenchidas;
        // sem elas, o WebPush constrói-se na mesma (PushSender continua a
        // funcionar — já verifica $subscricoes->isEmpty() antes de
        // qualquer envio), só não consegue mandar pushes reais.
        $this->app->singleton(WebPush::class, function () {
            $publicKey = config('legislacao.push.vapid_public_key');
            $privateKey = config('legislacao.push.vapid_private_key');

            $auth = ($publicKey && $privateKey) ? [
                'VAPID' => [
                    'subject' => config('legislacao.push.vapid_subject'),
                    'publicKey' => $publicKey,
                    'privateKey' => $privateKey,
                ],
            ] : [];

            return new WebPush($auth);
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);

        // Cada pergunta ao assistente (extra, fora do F1-F9) custa uma
        // chamada real ao microserviço de embeddings + uma chamada real ao
        // LLM (que pode demorar minutos com um modelo "thinking") — sem
        // limite, um utilizador (ou um script) em loop consome os dois
        // serviços sem travão nenhum. 10/minuto por utilizador é folgado
        // para uso normal (ninguém escreve 10 perguntas por minuto a
        // sério) mas corta um abuso em poucos segundos.
        RateLimiter::for('chat', fn ($request) => Limit::perMinute(10)->by($request->user()?->id));

        // O resto da app autenticada (extra, fora do F1-F9) não tinha
        // limite nenhum — só o assistente (acima). 120/minuto por
        // utilizador é bem acima do que uma pessoa a sério consegue clicar
        // (2/segundo, sustentado), mas corta um script em loop contra
        // favoritos/perfis/partilhas/etc.
        RateLimiter::for('app', fn ($request) => Limit::perMinute(120)->by($request->user()?->id ?: $request->ip()));
    }
}
