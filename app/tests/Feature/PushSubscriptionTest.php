<?php

use App\Models\PushSubscription;
use App\Models\User;

test('guarda uma subscrição push nova', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->postJson('/push/subscribe', [
        'endpoint' => 'https://fcm.googleapis.com/fcm/send/exemplo-123',
        'keys' => [
            'p256dh' => 'chave-p256dh-exemplo',
            'auth' => 'chave-auth-exemplo',
        ],
    ]);

    $response->assertOk();
    $this->assertDatabaseHas('push_subscriptions', [
        'user_id' => $user->id,
        'endpoint' => 'https://fcm.googleapis.com/fcm/send/exemplo-123',
    ]);
});

test('subscrever duas vezes o mesmo endpoint atualiza em vez de duplicar', function () {
    $user = User::factory()->create();
    $endpoint = 'https://fcm.googleapis.com/fcm/send/exemplo-123';

    $this->actingAs($user)->postJson('/push/subscribe', [
        'endpoint' => $endpoint,
        'keys' => ['p256dh' => 'chave-antiga', 'auth' => 'auth-antiga'],
    ]);
    $this->actingAs($user)->postJson('/push/subscribe', [
        'endpoint' => $endpoint,
        'keys' => ['p256dh' => 'chave-nova', 'auth' => 'auth-nova'],
    ]);

    expect(PushSubscription::where('endpoint', $endpoint)->count())->toBe(1);
    expect(PushSubscription::where('endpoint', $endpoint)->first()->chave_p256dh)->toBe('chave-nova');
});

test('remove uma subscrição push', function () {
    $user = User::factory()->create();
    $subscricao = PushSubscription::create([
        'user_id' => $user->id,
        'endpoint' => 'https://fcm.googleapis.com/fcm/send/exemplo-123',
        'chave_p256dh' => 'x',
        'chave_auth' => 'y',
    ]);

    $response = $this->actingAs($user)->deleteJson('/push/subscribe', [
        'endpoint' => $subscricao->endpoint,
    ]);

    $response->assertOk();
    $this->assertDatabaseMissing('push_subscriptions', ['id' => $subscricao->id]);
});

test('não remove a subscrição de outro utilizador', function () {
    $dono = User::factory()->create();
    $outro = User::factory()->create();
    $subscricao = PushSubscription::create([
        'user_id' => $dono->id,
        'endpoint' => 'https://fcm.googleapis.com/fcm/send/exemplo-123',
        'chave_p256dh' => 'x',
        'chave_auth' => 'y',
    ]);

    $this->actingAs($outro)->deleteJson('/push/subscribe', ['endpoint' => $subscricao->endpoint]);

    $this->assertDatabaseHas('push_subscriptions', ['id' => $subscricao->id]);
});

test('um utilizador não autenticado não consegue subscrever', function () {
    $response = $this->postJson('/push/subscribe', [
        'endpoint' => 'https://fcm.googleapis.com/fcm/send/exemplo-123',
        'keys' => ['p256dh' => 'x', 'auth' => 'y'],
    ]);

    $response->assertUnauthorized();
});
