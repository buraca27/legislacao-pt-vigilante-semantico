<?php

use App\Models\Publicacao;
use App\Models\User;

test('a app em geral tem rate limit — o 121.º pedido no mesmo minuto é rejeitado', function () {
    $user = User::factory()->create();
    $publicacao = Publicacao::factory()->create();

    for ($i = 1; $i <= 120; $i++) {
        $response = $this->actingAs($user)->get(route('legislacao.show', $publicacao));
        expect($response->status())->not->toBe(429);
    }

    $response = $this->actingAs($user)->get(route('legislacao.show', $publicacao));

    $response->assertStatus(429);
})->group('lento');

test('o rate limit geral é por utilizador, não global', function () {
    $utilizadorA = User::factory()->create();
    $utilizadorB = User::factory()->create();
    $publicacao = Publicacao::factory()->create();

    for ($i = 1; $i <= 120; $i++) {
        $this->actingAs($utilizadorA)->get(route('legislacao.show', $publicacao));
    }

    // O utilizador A já esgotou o limite; B, que nunca fez nenhum pedido,
    // continua a conseguir.
    $response = $this->actingAs($utilizadorB)->get(route('legislacao.show', $publicacao));

    $response->assertOk();
})->group('lento');
