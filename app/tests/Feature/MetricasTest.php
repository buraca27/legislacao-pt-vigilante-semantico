<?php

use App\Models\MetricaProcessamento;
use App\Models\NotificacaoEnviada;
use App\Models\PerfilInteresse;
use App\Models\Publicacao;
use App\Models\User;
use App\Services\MetricasRecorder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

test('um utilizador normal não consegue aceder à página de métricas', function () {
    $user = User::factory()->create(['is_admin' => false]);

    $response = $this->actingAs($user)->get(route('metricas.index'));

    $response->assertForbidden();
});

test('um administrador consegue aceder à página de métricas', function () {
    $user = User::factory()->create(['is_admin' => true]);

    $response = $this->actingAs($user)->get(route('metricas.index'));

    $response->assertOk();
});

test('comando user:tornar-admin promove e depois revoga', function () {
    $user = User::factory()->create(['is_admin' => false]);

    Artisan::call('user:tornar-admin', ['email' => $user->email]);
    expect($user->refresh()->is_admin)->toBeTrue();

    Artisan::call('user:tornar-admin', ['email' => $user->email, '--revogar' => true]);
    expect($user->refresh()->is_admin)->toBeFalse();
});

test('comando user:tornar-admin falha com um email desconhecido', function () {
    $codigo = Artisan::call('user:tornar-admin', ['email' => 'nao-existe@example.com']);

    expect($codigo)->not->toBe(0);
});

test('página de métricas trata o estado vazio', function () {
    $user = User::factory()->create(['is_admin' => true]);

    $response = $this->actingAs($user)->get(route('metricas.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Metricas/Index')
        ->where('metricas', [])
    );
});

test('comando fechar-metricas-do-dia garante uma linha para hoje mesmo sem atividade', function () {
    expect(MetricaProcessamento::count())->toBe(0);

    Artisan::call('legislacao:fechar-metricas-do-dia');

    expect(MetricaProcessamento::count())->toBe(1);
    $linha = MetricaProcessamento::first();
    expect($linha->data->toDateString())->toBe(now()->toDateString());
    expect($linha->publicacoes_processadas)->toBe(0);
});

test('as métricas refletem números reais dos jobs, não valores fixos', function () {
    // F2: duas latências de embedding conhecidas, registadas via
    // MetricasRecorder tal como o Job de embedding (F2) faz depois de cada
    // chamada bem-sucedida ao microserviço.
    $recorder = app(MetricasRecorder::class);
    $recorder->registarEmbedding(100.0);
    $recorder->registarEmbedding(300.0);

    // Média corrida esperada: (100 + 300) / 2 = 200.
    $linha = MetricaProcessamento::first();
    expect($linha->latencia_media_embedding_ms)->toBe(200.0);

    // F4/F6: uma notificação enviada.
    Mail::fake();
    Http::fake(['*/api/generate' => Http::response(['response' => 'explicação'], 200)]);
    $user = User::factory()->create();
    PerfilInteresse::factory()->for($user)->create([
        'embedding' => array_fill(0, 768, 1.0),
        'threshold_similaridade' => 0.5,
    ]);
    Publicacao::factory()->create(['embedding' => array_fill(0, 768, 1.0), 'processado_em' => now()]);
    Artisan::call('legislacao:notificar-perfis');

    $linha->refresh();
    expect($linha->notificacoes_enviadas)->toBe(1);
    expect(NotificacaoEnviada::count())->toBe(1); // confirma que o número na métrica bate certo com a realidade
});

test('página de métricas mostra os números guardados', function () {
    $user = User::factory()->create(['is_admin' => true]);
    MetricaProcessamento::create([
        'data' => '2024-05-10',
        'publicacoes_processadas' => 7,
        'publicacoes_com_erro' => 1,
        'latencia_media_embedding_ms' => 245.5,
        'notificacoes_enviadas' => 3,
    ]);

    $response = $this->actingAs($user)->get(route('metricas.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Metricas/Index')
        ->where('metricas.0.publicacoes_processadas', 7)
        ->where('metricas.0.notificacoes_enviadas', 3)
    );
});
