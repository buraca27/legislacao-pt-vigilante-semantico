<?php

use App\Mail\PublicacaoRelevanteMail;
use App\Models\NotificacaoEnviada;
use App\Models\PerfilInteresse;
use App\Models\Publicacao;
use App\Models\User;
use App\Services\Notificacoes\NotificacaoMailer;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

/*
| Vetores de controlo: e0 = [1,0,0,...], e1 = [0,1,0,...] (ortogonal a e0,
| similaridade de cosseno = 0), -e0 = [-1,0,0,...] (oposto, similaridade =
| -1). Isto é o "teste unitário com vetores conhecidos" pedido pela F4 —
| corre contra o cálculo real do pgvector, não uma reimplementação em PHP,
| porque é o pgvector que faz este cálculo em produção.
*/

function vetor(int $indiceComValor1, float $valor = 1.0): array
{
    $v = array_fill(0, 768, 0.0);
    $v[$indiceComValor1] = $valor;

    return $v;
}

function fakeOllama(?string $resposta = 'Esta lei altera o regime aplicável ao teu interesse.'): void
{
    Http::fake([
        '*/api/generate' => $resposta === null
            ? Http::response(null, 500)
            : Http::response(['model' => 'mistral:7b', 'response' => $resposta, 'done' => true], 200),
    ]);
}

test('similaridade de cosseno com vetores conhecidos determina corretamente quem é notificado', function () {
    fakeOllama();
    Mail::fake();

    $user = User::factory()->create();
    $perfil = PerfilInteresse::factory()->for($user)->create([
        'embedding' => vetor(0),
        'threshold_similaridade' => 0.5,
    ]);

    $identica = Publicacao::factory()->create(['embedding' => vetor(0), 'processado_em' => now()]);
    $ortogonal = Publicacao::factory()->create(['embedding' => vetor(1), 'processado_em' => now()]);
    $oposta = Publicacao::factory()->create(['embedding' => vetor(0, -1.0), 'processado_em' => now()]);

    Artisan::call('legislacao:notificar-perfis');

    expect(NotificacaoEnviada::where('publicacao_id', $identica->id)->exists())->toBeTrue();
    expect(NotificacaoEnviada::where('publicacao_id', $ortogonal->id)->exists())->toBeFalse();
    expect(NotificacaoEnviada::where('publicacao_id', $oposta->id)->exists())->toBeFalse();

    $notificacao = NotificacaoEnviada::where('publicacao_id', $identica->id)->first();
    expect($notificacao->score_similaridade)->toBeGreaterThan(0.999);
});

test('publicações fora da janela de 24h não entram como candidatas', function () {
    fakeOllama();
    Mail::fake();

    $user = User::factory()->create();
    $perfil = PerfilInteresse::factory()->for($user)->create([
        'embedding' => vetor(0),
        'threshold_similaridade' => 0.5,
    ]);

    $antiga = Publicacao::factory()->create([
        'embedding' => vetor(0),
        'processado_em' => now()->subDays(3),
    ]);

    Artisan::call('legislacao:notificar-perfis');

    expect(NotificacaoEnviada::where('publicacao_id', $antiga->id)->exists())->toBeFalse();
});

test('correr o job duas vezes não volta a notificar a mesma combinação perfil/publicação', function () {
    fakeOllama();
    Mail::fake();

    $user = User::factory()->create();
    PerfilInteresse::factory()->for($user)->create([
        'embedding' => vetor(0),
        'threshold_similaridade' => 0.5,
    ]);
    Publicacao::factory()->create(['embedding' => vetor(0), 'processado_em' => now()]);

    Artisan::call('legislacao:notificar-perfis');
    Artisan::call('legislacao:notificar-perfis');

    expect(NotificacaoEnviada::count())->toBe(1);
});

test('falha do Ollama não bloqueia o envio — a notificação segue sem explicação', function () {
    fakeOllama(resposta: null); // Ollama indisponível/erro
    Mail::fake();

    $user = User::factory()->create();
    PerfilInteresse::factory()->for($user)->create([
        'embedding' => vetor(0),
        'threshold_similaridade' => 0.5,
    ]);
    Publicacao::factory()->create(['embedding' => vetor(0), 'processado_em' => now()]);

    Artisan::call('legislacao:notificar-perfis');

    $notificacao = NotificacaoEnviada::first();
    expect($notificacao)->not->toBeNull();
    expect($notificacao->explicacao_gerada)->toBeNull();

    Mail::assertSent(PublicacaoRelevanteMail::class);
});

test('falha no envio de email é registada mas não trava o job nem perde a notificação', function () {
    fakeOllama();

    $this->mock(NotificacaoMailer::class)
        ->shouldReceive('enviar')
        ->andThrow(new RuntimeException('smtp indisponível'));

    $user = User::factory()->create();
    PerfilInteresse::factory()->for($user)->create([
        'embedding' => vetor(0),
        'threshold_similaridade' => 0.5,
    ]);
    Publicacao::factory()->create(['embedding' => vetor(0), 'processado_em' => now()]);

    $exitCode = Artisan::call('legislacao:notificar-perfis');

    expect($exitCode)->toBe(0);
    // A notificação já tinha sido gravada antes da tentativa de envio —
    // uma falha de SMTP não apaga o registo do match.
    expect(NotificacaoEnviada::count())->toBe(1);
});

test('quem escolheu resumo diário não recebe o email imediato, mas a notificação continua a ser gravada', function () {
    fakeOllama();
    Mail::fake();

    $user = User::factory()->create(['frequencia_notificacao' => 'diaria']);
    PerfilInteresse::factory()->for($user)->create([
        'embedding' => vetor(0),
        'threshold_similaridade' => 0.5,
    ]);
    Publicacao::factory()->create(['embedding' => vetor(0), 'processado_em' => now()]);

    Artisan::call('legislacao:notificar-perfis');

    expect(NotificacaoEnviada::count())->toBe(1);
    Mail::assertNotSent(PublicacaoRelevanteMail::class);
});

test('o template de email contém título, score e explicação (preview)', function () {
    $user = User::factory()->create(['email' => 'utilizador@example.com']);
    $perfil = PerfilInteresse::factory()->for($user)->create(['nome_perfil' => 'TVDE']);
    $publicacao = Publicacao::factory()->create(['titulo' => 'Decreto-Lei n.º 99/2024']);

    $notificacao = NotificacaoEnviada::create([
        'perfil_interesse_id' => $perfil->id,
        'publicacao_id' => $publicacao->id,
        'score_similaridade' => 0.87,
        'explicacao_gerada' => 'Esta publicação altera as regras de TVDE que te interessam.',
        'enviado_em' => now(),
    ]);

    $mailable = new PublicacaoRelevanteMail($notificacao);
    $html = $mailable->render();

    expect($html)->toContain('Decreto-Lei n.º 99/2024');
    expect($html)->toContain('TVDE');
    expect($html)->toContain('87%');
    expect($html)->toContain('Esta publicação altera as regras de TVDE que te interessam.');
});
