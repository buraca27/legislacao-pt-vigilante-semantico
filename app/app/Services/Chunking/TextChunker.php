<?php

namespace App\Services\Chunking;

/**
 * Divide o texto de uma publicação em pedaços (chunks) até um tamanho
 * máximo de caracteres, respeitando fronteiras de parágrafo sempre que
 * possível — em vez de cortar a meio de uma frase ou de um artigo. Um
 * parágrafo maior que o limite (raro, mas acontece em diplomas com listas
 * longas num só bloco) é partido por frase; se mesmo uma frase for maior
 * que o limite, é partida por tamanho fixo como último recurso.
 *
 * Puramente funcional — sem I/O — para ser testável sem infraestrutura.
 */
class TextChunker
{
    /**
     * @return list<string>
     */
    public function dividir(string $texto, int $tamanhoMaximo = 2500): array
    {
        $texto = trim($texto);
        if ($texto === '') {
            return [];
        }

        $paragrafos = preg_split('/\n{2,}/', $texto) ?: [$texto];
        $chunks = [];
        $atual = '';

        foreach ($paragrafos as $paragrafo) {
            $paragrafo = trim($paragrafo);
            if ($paragrafo === '') {
                continue;
            }

            if (mb_strlen($paragrafo) > $tamanhoMaximo) {
                if ($atual !== '') {
                    $chunks[] = $atual;
                    $atual = '';
                }
                array_push($chunks, ...$this->partirParagrafoGrande($paragrafo, $tamanhoMaximo));

                continue;
            }

            $candidato = $atual === '' ? $paragrafo : $atual."\n\n".$paragrafo;

            if (mb_strlen($candidato) > $tamanhoMaximo) {
                $chunks[] = $atual;
                $atual = $paragrafo;
            } else {
                $atual = $candidato;
            }
        }

        if ($atual !== '') {
            $chunks[] = $atual;
        }

        return $chunks;
    }

    /**
     * @return list<string>
     */
    private function partirParagrafoGrande(string $paragrafo, int $tamanhoMaximo): array
    {
        $frases = preg_split('/(?<=[.;:])\s+/u', $paragrafo) ?: [$paragrafo];
        $chunks = [];
        $atual = '';

        foreach ($frases as $frase) {
            if (mb_strlen($frase) > $tamanhoMaximo) {
                if ($atual !== '') {
                    $chunks[] = $atual;
                    $atual = '';
                }
                array_push($chunks, ...(mb_str_split($frase, $tamanhoMaximo) ?: [$frase]));

                continue;
            }

            $candidato = $atual === '' ? $frase : $atual.' '.$frase;

            if (mb_strlen($candidato) > $tamanhoMaximo) {
                $chunks[] = $atual;
                $atual = $frase;
            } else {
                $atual = $candidato;
            }
        }

        if ($atual !== '') {
            $chunks[] = $atual;
        }

        return $chunks;
    }
}
