<?php

use App\Mail\ResumoDiarioMail;
use App\Models\NotificacaoEnviada;
use App\Models\PerfilInteresse;
use App\Models\Publicacao;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;

function criarNotificacao(User $user, string $tituloPublicacao = 'Uma lei'): NotificacaoEnviada
{
    $perfil = PerfilInteresse::factory()->for($user)->create();
    $publicacao = Publicacao::factory()->create(['titulo' => $tituloPublicacao]);

    return NotificacaoEnviada::create([
        'perfil_interesse_id' => $perfil->id,
        'publicacao_id' => $publicacao->id,
        'score_similaridade' => 0.9,
        'enviado_em' => now(),
    ]);
}

test('envia um único resumo com todas as notificações pendentes do utilizador', function () {
    Mail::fake();

    $user = User::factory()->create(['frequencia_notificacao' => 'diaria']);
    criarNotificacao($user, 'Lei A');
    criarNotificacao($user, 'Lei B');

    Artisan::call('legislacao:enviar-resumo-diario');

    Mail::assertSent(ResumoDiarioMail::class, fn ($mail) => $mail->notificacoes->count() === 2);
    expect(NotificacaoEnviada::whereNull('incluido_em_resumo_em')->count())->toBe(0);
});

test('quem escolheu email imediato não recebe resumo nenhum', function () {
    Mail::fake();

    $user = User::factory()->create(['frequencia_notificacao' => 'imediata']);
    criarNotificacao($user);

    Artisan::call('legislacao:enviar-resumo-diario');

    Mail::assertNothingSent();
});

test('uma notificação já incluída num resumo anterior não é enviada outra vez', function () {
    Mail::fake();

    $user = User::factory()->create(['frequencia_notificacao' => 'diaria']);
    criarNotificacao($user, 'Lei já resumida')->update(['incluido_em_resumo_em' => now()->subDay()]);

    Artisan::call('legislacao:enviar-resumo-diario');

    Mail::assertNothingSent();
});

test('sem notificações pendentes, não envia resumo nenhum', function () {
    Mail::fake();

    User::factory()->create(['frequencia_notificacao' => 'diaria']);

    Artisan::call('legislacao:enviar-resumo-diario');

    Mail::assertNothingSent();
});
