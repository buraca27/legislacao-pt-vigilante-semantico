<?php

namespace App\Services\Diff;

use Jfcherng\Diff\DiffHelper;
use Jfcherng\Diff\Options\DifferOptions;

/**
 * F7 — gera a estrutura de diff entre duas versões de texto.
 *
 * Usa jfcherng/php-diff (biblioteca de terceiros, madura e mantida) para o
 * algoritmo de diff em si — não é reimplementado aqui. Esta classe só
 * adapta a saída ('JsonText', já documentada no README da biblioteca) para
 * a estrutura de blocos consumida pelo componente React de diff.
 */
class DiffService
{
    /**
     * @return array<int, array<int, array{tag: string, old: array{offset: int, lines: array<string>}, new: array{offset: int, lines: array<string>}}>>
     */
    public function calcular(?string $antigo, string $novo): array
    {
        $antigo ??= '';

        $json = DiffHelper::calculate(
            $antigo,
            $novo,
            'JsonText',
            new DifferOptions(context: 3),
        );

        return json_decode($json, associative: true) ?? [];
    }
}
