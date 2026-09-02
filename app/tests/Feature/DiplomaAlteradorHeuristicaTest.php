<?php

use App\Models\Publicacao;
use App\Services\LegalizePt\DiplomaAlteradorHeuristica;

function publicacaoDeTeste(array $atributos): Publicacao
{
    return Publicacao::factory()->create($atributos);
}

test('identifica o diploma alterador quando há uma citação inequívoca no texto novo', function () {
    $alteradora = publicacaoDeTeste([
        'eli_id' => 'DRE-L-45-2018',
        'tipo' => 'lei',
        'titulo' => 'Lei n.º 45/2018',
    ]);

    $anterior = "Artigo 1.º\nTexto original.";
    $novo = "Artigo 1.º\nTexto alterado, com a redação dada pela Lei n.º 45/2018, de 2 de agosto.";

    $eliId = app(DiplomaAlteradorHeuristica::class)->inferir($anterior, $novo);

    expect($eliId)->toBe($alteradora->eli_id);
});

test('devolve null quando não há nenhuma citação nas linhas alteradas', function () {
    $anterior = "Artigo 1.º\nTexto original.";
    $novo = "Artigo 1.º\nTexto ligeiramente diferente, sem qualquer citação.";

    $eliId = app(DiplomaAlteradorHeuristica::class)->inferir($anterior, $novo);

    expect($eliId)->toBeNull();
});

test('devolve null quando a citação não corresponde a nenhuma publicação conhecida', function () {
    $anterior = "Artigo 1.º\nTexto original.";
    $novo = 'Artigo 1.º, com a redação dada pela Lei n.º 999/2099.';

    $eliId = app(DiplomaAlteradorHeuristica::class)->inferir($anterior, $novo);

    expect($eliId)->toBeNull();
});

test('nunca escolhe um tipo errado só porque o número bate certo', function () {
    // "Decreto n.º 7/2009" não deve confundir-se com "decreto-lei n.º 7/2009".
    publicacaoDeTeste([
        'eli_id' => 'DRE-DL-7-2009',
        'tipo' => 'decreto-lei',
        'titulo' => 'Decreto-Lei n.º 7/2009',
    ]);

    $novo = 'Texto alterado pelo Decreto n.º 7/2009.';

    $eliId = app(DiplomaAlteradorHeuristica::class)->inferir('Texto original.', $novo);

    expect($eliId)->toBeNull();
});

test('devolve null quando a mesma citação aparece mas há mais do que uma publicação com esse número e tipo', function () {
    publicacaoDeTeste(['eli_id' => 'DRE-L-45-2018-A', 'tipo' => 'lei', 'titulo' => 'Lei n.º 45/2018 (1.ª versão)']);
    publicacaoDeTeste(['eli_id' => 'DRE-L-45-2018-B', 'tipo' => 'lei', 'titulo' => 'Lei n.º 45/2018 (retificação)']);

    $novo = 'Texto alterado pela Lei n.º 45/2018.';

    $eliId = app(DiplomaAlteradorHeuristica::class)->inferir('Texto original.', $novo);

    expect($eliId)->toBeNull();
});

test('não precisa de texto anterior (primeira versão registada) para funcionar', function () {
    $alteradora = publicacaoDeTeste([
        'eli_id' => 'DRE-DL-7-2009',
        'tipo' => 'decreto-lei',
        'titulo' => 'Decreto-Lei n.º 7/2009',
    ]);

    $novo = 'Aprovado nos termos do Decreto-Lei n.º 7/2009.';

    $eliId = app(DiplomaAlteradorHeuristica::class)->inferir(null, $novo);

    expect($eliId)->toBe($alteradora->eli_id);
});
