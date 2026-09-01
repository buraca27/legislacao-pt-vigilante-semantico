<?php

use App\Services\Chunking\TextChunker;

test('texto vazio devolve nenhum chunk', function () {
    expect((new TextChunker)->dividir(''))->toBe([]);
    expect((new TextChunker)->dividir('   '))->toBe([]);
});

test('texto curto devolve um único chunk com o texto inteiro', function () {
    $texto = "Artigo 1.º\n\nEste diploma estabelece o regime jurídico X.";

    $chunks = (new TextChunker)->dividir($texto, 2500);

    expect($chunks)->toHaveCount(1);
    expect($chunks[0])->toBe($texto);
});

test('agrupa vários parágrafos pequenos num só chunk até ao limite', function () {
    $paragrafos = array_fill(0, 5, str_repeat('a', 100));
    $texto = implode("\n\n", $paragrafos);

    // 5 parágrafos de 100 chars + separadores ainda cabem em 2500.
    $chunks = (new TextChunker)->dividir($texto, 2500);

    expect($chunks)->toHaveCount(1);
});

test('divide em vários chunks quando o texto excede o limite', function () {
    // 4 parágrafos de 1000 chars cada, limite de 1500 -> não cabem todos
    // juntos, tem de ficar em pelo menos 3 chunks.
    $paragrafos = array_fill(0, 4, str_repeat('b', 1000));
    $texto = implode("\n\n", $paragrafos);

    $chunks = (new TextChunker)->dividir($texto, 1500);

    expect(count($chunks))->toBeGreaterThan(1);
    foreach ($chunks as $chunk) {
        expect(mb_strlen($chunk))->toBeLessThanOrEqual(1500);
    }

    // Nenhum conteúdo perdido: juntar tudo de novo reconstrói o total de
    // caracteres não-separador original.
    $totalReconstruido = mb_strlen(implode('', $chunks));
    expect($totalReconstruido)->toBe(4000);
});

test('um parágrafo sozinho maior que o limite é partido por frase, não descartado', function () {
    $frase1 = str_repeat('Esta é uma frase longa sobre legislação. ', 30); // ~1230 chars
    $frase2 = str_repeat('Outra frase igualmente longa sobre o mesmo tema. ', 30); // ~1500 chars
    $paragrafoGigante = $frase1.$frase2;

    $chunks = (new TextChunker)->dividir($paragrafoGigante, 1500);

    expect(count($chunks))->toBeGreaterThan(1);
    foreach ($chunks as $chunk) {
        expect(mb_strlen($chunk))->toBeLessThanOrEqual(1500);
    }
});

test('respeita fronteiras de parágrafo em vez de cortar a meio de uma frase quando possível', function () {
    $paragrafo1 = str_repeat('x', 800);
    $paragrafo2 = str_repeat('y', 800);
    $texto = $paragrafo1."\n\n".$paragrafo2;

    // Limite de 1000: os dois juntos (1600+separador) não cabem, por isso
    // cada parágrafo fica no seu próprio chunk, inteiro.
    $chunks = (new TextChunker)->dividir($texto, 1000);

    expect($chunks)->toBe([$paragrafo1, $paragrafo2]);
});
