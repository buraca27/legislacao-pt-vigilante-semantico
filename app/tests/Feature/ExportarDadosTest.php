<?php

use App\Models\Conversa;
use App\Models\Favorito;
use App\Models\MensagemConversa;
use App\Models\PerfilInteresse;
use App\Models\Publicacao;
use App\Models\User;

test('exporta os dados da própria conta num JSON descarregável', function () {
    $user = User::factory()->create(['name' => 'Maria Teste', 'email' => 'maria@example.com']);
    PerfilInteresse::factory()->for($user)->create(['nome_perfil' => 'TVDE']);
    $publicacao = Publicacao::factory()->create(['titulo' => 'Lei favorita']);
    Favorito::create(['user_id' => $user->id, 'publicacao_id' => $publicacao->id]);
    $conversa = Conversa::create(['user_id' => $user->id, 'titulo' => 'Conversa de teste']);
    MensagemConversa::create(['conversa_id' => $conversa->id, 'autor' => 'utilizador', 'texto' => 'Olá']);

    $response = $this->actingAs($user)->get(route('profile.exportar-dados'));

    $response->assertOk();
    $response->assertHeader('content-type', 'application/json');
    $response->assertHeader('content-disposition', 'attachment; filename="os-meus-dados-legislacao-pt.json"');

    $dados = json_decode($response->getContent(), true);
    expect($dados['conta']['email'])->toBe('maria@example.com');
    expect($dados['perfis_de_interesse'])->toHaveCount(1);
    expect($dados['perfis_de_interesse'][0]['nome_perfil'])->toBe('TVDE');
    expect($dados['favoritos'])->toHaveCount(1);
    expect($dados['favoritos'][0]['titulo'])->toBe('Lei favorita');
    expect($dados['conversas_do_assistente'])->toHaveCount(1);
    expect($dados['conversas_do_assistente'][0]['mensagens'])->toHaveCount(1);
});

test('a exportação de dados não inclui dados de outro utilizador', function () {
    $user = User::factory()->create();
    $outro = User::factory()->create();
    PerfilInteresse::factory()->for($outro)->create(['nome_perfil' => 'Perfil de outra pessoa']);

    $response = $this->actingAs($user)->get(route('profile.exportar-dados'));

    $dados = json_decode($response->getContent(), true);
    expect($dados['perfis_de_interesse'])->toHaveCount(0);
});

test('exportar dados sem estar autenticado redireciona para o login', function () {
    $response = $this->get(route('profile.exportar-dados'));

    $response->assertRedirect(route('login'));
});
