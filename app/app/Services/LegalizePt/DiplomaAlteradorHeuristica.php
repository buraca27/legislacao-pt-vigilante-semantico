<?php

namespace App\Services\LegalizePt;

use App\Models\Publicacao;
use Illuminate\Support\Str;

/**
 * Atribuição automática de `diploma_alterador_eli_id` (extra, fora do
 * F1-F9) — HEURÍSTICA, pode errar. Antes disto, o campo ficava sempre
 * `null` a menos que alguém o preenchesse à mão (não há UI para isso); a
 * decisão de não adivinhar continua correta para os casos ambíguos, mas
 * para o caso comum (uma citação inequívoca ao diploma alterador
 * aparece literalmente no texto novo) vale a pena tentar, contanto que
 * fique claro na UI que é uma atribuição automática, não uma certeza.
 *
 * O texto legislativo português cita alterações num padrão consistente
 * ("com a redação dada pela Lei n.º 45/2018", "alterado pelo Decreto-Lei
 * n.º 7/2009") — confirmado a olhar para ficheiros reais do legalize-pt.
 * A heurística só olha para as linhas que mudaram (novo texto sem o
 * anterior), não o documento inteiro, para não apanhar uma citação de
 * outra alteração antiga que nada tem a ver com esta.
 */
class DiplomaAlteradorHeuristica
{
    private const PADRAO_CITACAO = '/
        (Lei\s+Constitucional|Lei\s+Org[âa]nica|Lei|Decreto[\s-]Lei|Decreto\s+Legislativo\s+Regional|Decreto\s+Regulamentar\s+Regional|Decreto\s+Regulamentar|Decreto|Portaria|Resolu[çc][ãa]o\s+do\s+Conselho\s+de\s+Ministros)
        \s+n\.?[ºo]\s*
        ([0-9]+(?:[-\/][A-Z0-9]+)*)
    /uix';

    public function inferir(?string $textoAnterior, string $textoNovo): ?string
    {
        $linhasNovas = $this->linhasAcrescentadas($textoAnterior, $textoNovo);
        if ($linhasNovas === '') {
            return null;
        }

        if (! preg_match_all(self::PADRAO_CITACAO, $linhasNovas, $matches, PREG_SET_ORDER)) {
            return null;
        }

        // Podem aparecer várias citações nas linhas alteradas (ex.: uma
        // referência a outro diploma só de contexto) — sem forma fiável de
        // saber qual É a alteradora, só se resolve quando TODAS as citações
        // encontradas apontam, de facto, para a mesma publicação já
        // conhecida. Caso contrário, mais vale não adivinhar.
        $candidatos = collect($matches)
            ->map(fn ($m) => $this->encontrarPublicacao($m[1], $m[2]))
            ->filter()
            ->unique()
            ->values();

        return $candidatos->count() === 1 ? $candidatos->first() : null;
    }

    private function linhasAcrescentadas(?string $textoAnterior, string $textoNovo): string
    {
        $linhasAntigas = array_map('trim', explode("\n", $textoAnterior ?? ''));
        $linhasNovas = array_map('trim', explode("\n", $textoNovo));

        return implode("\n", array_diff($linhasNovas, $linhasAntigas));
    }

    /**
     * Tipos cujo texto citado no corpo da lei não bate certo, palavra a
     * palavra, com o slug curto que o legalize-pt de facto usa em `tipo`
     * (confirmado contra a lista real em LegislacaoController::TIPOS).
     */
    private const MAPA_TIPO_PARA_SLUG = [
        'resolucao-do-conselho-de-ministros' => 'resolucao',
    ];

    private function encontrarPublicacao(string $tipoTexto, string $numero): ?string
    {
        // "Decreto-Lei"/"decreto lei" -> "decreto-lei" (o mesmo slug ASCII
        // que PublicacaoFrontmatter guarda em `tipo`) — Str::ascii() tira
        // os acentos ("Orgânica" -> "organica"), como o próprio legalize-pt
        // já faz nos seus slugs.
        $tipoSlug = Str::ascii(str_replace(' ', '-', mb_strtolower(trim(preg_replace('/\s+/', ' ', $tipoTexto)))));
        $tipoSlug = self::MAPA_TIPO_PARA_SLUG[$tipoSlug] ?? $tipoSlug;

        // Comparação exata do tipo (não LIKE): "decreto" sozinho (citação
        // "Decreto n.º X") não pode confundir-se com "decreto-lei" nem
        // "decreto-regulamentar", que também começam por "decreto".
        $candidatos = Publicacao::query()
            ->where('titulo', 'ilike', "%n.º {$numero}%")
            ->where('tipo', $tipoSlug)
            ->pluck('eli_id');

        return $candidatos->count() === 1 ? $candidatos->first() : null;
    }
}
