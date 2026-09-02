<?php

use App\Models\User;

test('atualiza a preferência de frequência de notificação', function () {
    $user = User::factory()->create(['frequencia_notificacao' => 'imediata']);

    $response = $this->actingAs($user)->patch(route('preferencias-notificacao.update'), [
        'frequencia_notificacao' => 'diaria',
    ]);

    $response->assertRedirect(route('profile.edit'));
    expect($user->fresh()->frequencia_notificacao)->toBe('diaria');
});

test('rejeita um valor de frequência desconhecido', function () {
    $user = User::factory()->create(['frequencia_notificacao' => 'imediata']);

    $response = $this->actingAs($user)->patch(route('preferencias-notificacao.update'), [
        'frequencia_notificacao' => 'semanal',
    ]);

    $response->assertSessionHasErrors('frequencia_notificacao');
    expect($user->fresh()->frequencia_notificacao)->toBe('imediata');
});
