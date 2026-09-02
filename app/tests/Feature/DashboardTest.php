<?php

use App\Models\NotificacaoEnviada;
use App\Models\PerfilInteresse;
use App\Models\Publicacao;
use App\Models\User;

test('dashboard trata o estado vazio quando o utilizador não tem perfis nem notificações', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->get(route('dashboard'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Dashboard')
        ->where('perfis', [])
        ->where('notificacoes.data', [])
    );
});

test('dashboard mostra só os perfis e notificações do utilizador autenticado', function () {
    $dono = User::factory()->create();
    $outro = User::factory()->create();

    $perfilDono = PerfilInteresse::factory()->for($dono)->create(['nome_perfil' => 'Meu perfil']);
    PerfilInteresse::factory()->for($outro)->create(['nome_perfil' => 'Perfil de outro utilizador']);

    $publicacao = Publicacao::factory()->create();
    NotificacaoEnviada::create([
        'perfil_interesse_id' => $perfilDono->id,
        'publicacao_id' => $publicacao->id,
        'score_similaridade' => 0.9,
        'explicacao_gerada' => 'Explicação de teste.',
        'enviado_em' => now(),
    ]);

    $response = $this->actingAs($dono)->get(route('dashboard'));

    $response->assertOk();
    $response->assertInertia(function ($page) {
        $page->component('Dashboard')->has('perfis', 1);
        $props = $page->toArray()['props'];
        expect($props['perfis'][0]['nome_perfil'])->toBe('Meu perfil');
        expect($props['notificacoes']['data'])->toHaveCount(1);
    });
});

test('a lista de notificações do dashboard é paginada', function () {
    $user = User::factory()->create();
    $perfil = PerfilInteresse::factory()->for($user)->create();

    Publicacao::factory()->count(15)->create()->each(function (Publicacao $p) use ($perfil) {
        NotificacaoEnviada::create([
            'perfil_interesse_id' => $perfil->id,
            'publicacao_id' => $p->id,
            'score_similaridade' => 0.8,
            'enviado_em' => now(),
        ]);
    });

    $response = $this->actingAs($user)->get(route('dashboard'));

    $response->assertOk();
    $response->assertInertia(function ($page) {
        $props = $page->toArray()['props'];
        expect($props['notificacoes']['data'])->toHaveCount(10); // tamanho de página
        expect($props['notificacoes']['total'])->toBe(15);
    });
});

test('o gráfico de notificações por dia tem 14 dias, sem buracos, e conta só o utilizador autenticado', function () {
    $dono = User::factory()->create();
    $outro = User::factory()->create();
    $perfilDono = PerfilInteresse::factory()->for($dono)->create();
    $perfilOutro = PerfilInteresse::factory()->for($outro)->create();

    NotificacaoEnviada::create([
        'perfil_interesse_id' => $perfilDono->id,
        'publicacao_id' => Publicacao::factory()->create()->id,
        'score_similaridade' => 0.9,
        'enviado_em' => now(),
    ]);
    NotificacaoEnviada::create([
        'perfil_interesse_id' => $perfilOutro->id,
        'publicacao_id' => Publicacao::factory()->create()->id,
        'score_similaridade' => 0.9,
        'enviado_em' => now(),
    ]);

    $response = $this->actingAs($dono)->get(route('dashboard'));

    $response->assertOk();
    $response->assertInertia(function ($page) {
        $porDia = $page->toArray()['props']['notificacoesPorDia'];
        expect($porDia)->toHaveCount(14);
        expect(collect($porDia)->sum('total'))->toBe(1); // só a notificação do próprio dono
        expect(collect($porDia)->last()['data'])->toBe(now()->toDateString());
    });
});
