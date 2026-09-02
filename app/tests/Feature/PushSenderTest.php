<?php

use App\Models\PushSubscription;
use App\Models\User;
use App\Services\Notificacoes\PushSender;
use GuzzleHttp\Psr7\Request as PsrRequest;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Minishlink\WebPush\MessageSentReport;
use Minishlink\WebPush\WebPush;

test('sem nenhuma subscrição, não chama o WebPush de todo', function () {
    $user = User::factory()->create();

    $webPush = Mockery::mock(WebPush::class);
    $webPush->shouldNotReceive('queueNotification');
    $webPush->shouldNotReceive('flush');

    (new PushSender($webPush))->enviarParaUtilizador($user, 'Título', 'Corpo', '/dashboard');
});

test('envia para todas as subscrições do utilizador', function () {
    $user = User::factory()->create();
    PushSubscription::create([
        'user_id' => $user->id,
        'endpoint' => 'https://fcm.googleapis.com/fcm/send/a',
        'chave_p256dh' => 'p256dh-a',
        'chave_auth' => 'auth-a',
    ]);
    PushSubscription::create([
        'user_id' => $user->id,
        'endpoint' => 'https://fcm.googleapis.com/fcm/send/b',
        'chave_p256dh' => 'p256dh-b',
        'chave_auth' => 'auth-b',
    ]);

    $webPush = Mockery::mock(WebPush::class);
    $webPush->shouldReceive('queueNotification')->twice();
    $webPush->shouldReceive('flush')->once()->andReturnUsing(function () {
        yield new MessageSentReport(new PsrRequest('POST', 'https://fcm.googleapis.com/fcm/send/a'), new PsrResponse(201));
        yield new MessageSentReport(new PsrRequest('POST', 'https://fcm.googleapis.com/fcm/send/b'), new PsrResponse(201));
    });

    (new PushSender($webPush))->enviarParaUtilizador($user, 'Título', 'Corpo', '/dashboard');
});

test('uma subscrição expirada (404/410) é apagada da base de dados', function () {
    $user = User::factory()->create();
    $subscricao = PushSubscription::create([
        'user_id' => $user->id,
        'endpoint' => 'https://fcm.googleapis.com/fcm/send/morta',
        'chave_p256dh' => 'x',
        'chave_auth' => 'y',
    ]);

    $webPush = Mockery::mock(WebPush::class);
    $webPush->shouldReceive('queueNotification')->once();
    $webPush->shouldReceive('flush')->once()->andReturnUsing(function () use ($subscricao) {
        yield new MessageSentReport(new PsrRequest('POST', $subscricao->endpoint), new PsrResponse(410));
    });

    (new PushSender($webPush))->enviarParaUtilizador($user, 'Título', 'Corpo', '/dashboard');

    $this->assertDatabaseMissing('push_subscriptions', ['id' => $subscricao->id]);
});

test('uma falha não-expirada fica só registada, não apaga a subscrição', function () {
    $user = User::factory()->create();
    $subscricao = PushSubscription::create([
        'user_id' => $user->id,
        'endpoint' => 'https://fcm.googleapis.com/fcm/send/temporario',
        'chave_p256dh' => 'x',
        'chave_auth' => 'y',
    ]);

    $webPush = Mockery::mock(WebPush::class);
    $webPush->shouldReceive('queueNotification')->once();
    $webPush->shouldReceive('flush')->once()->andReturnUsing(function () use ($subscricao) {
        yield (new MessageSentReport(new PsrRequest('POST', $subscricao->endpoint), new PsrResponse(500)))
            ->setSuccess(false)
            ->setReason('Erro temporário do servidor de push');
    });

    (new PushSender($webPush))->enviarParaUtilizador($user, 'Título', 'Corpo', '/dashboard');

    $this->assertDatabaseHas('push_subscriptions', ['id' => $subscricao->id]);
});
