<?php

namespace Database\Seeders;

use App\Models\Publicacao;
use Illuminate\Database\Seeder;

/**
 * Usado SÓ pela suite E2E (tests/e2e/) para semear a "publicação relevante"
 * do fluxo principal, sem depender de uma ingestão real do legalize-pt (que
 * é testada isoladamente na F1). O embedding é o mesmo vetor fixo que
 * tests/e2e/stub-embeddings-server.js devolve para qualquer perfil criado
 * durante o teste — garante similaridade de cosseno = 1.0 de forma
 * determinística.
 *
 * Isolado em database/seeders/, nunca invocado fora do ambiente E2E — não
 * corre em produção nem é referenciado por nenhum job real.
 */
class E2eDemoSeeder extends Seeder
{
    public function run(): void
    {
        $vetorFixo = array_fill(0, 768, 0.0);
        $vetorFixo[0] = 1.0;

        Publicacao::create([
            'eli_id' => 'DRE-DL-E2E-2024',
            'tipo' => 'decreto-lei',
            'serie' => 'I',
            'data_publicacao' => now()->toDateString(),
            'titulo' => 'Decreto-Lei de demonstração E2E sobre TVDE',
            'texto_completo' => 'Este é o texto de demonstração usado pela suite E2E para representar uma publicação relevante para o perfil "TVDE" criado durante o teste.',
            'origem_path' => 'pt/e2e-demo.md',
            'embedding' => $vetorFixo,
            'processado_em' => now(),
        ]);
    }
}
