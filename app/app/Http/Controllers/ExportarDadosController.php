<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * "Os meus dados" (extra, fora do F1-F9) — exporta tudo o que a conta do
 * próprio utilizador tem nesta plataforma, num único JSON descarregável.
 * Isolado num controller próprio, não misturado no ProfileController —
 * mesmo raciocínio já usado para PushSubscriptionController e
 * PreferenciasNotificacaoController: uma responsabilidade por controller.
 *
 * Deliberadamente NÃO inclui os vetores de embedding em bruto (768
 * números por perfil, sem significado nenhum para uma pessoa a ler isto)
 * nem subscrições push (dados técnicos do browser, não conteúdo da
 * conta) — o objetivo é transparência sobre os DADOS da pessoa, não um
 * dump técnico da base de dados.
 */
class ExportarDadosController extends Controller
{
    public function exportar(Request $request): Response
    {
        $user = $request->user();

        $dados = [
            'exportado_em' => now()->toIso8601String(),
            'conta' => [
                'nome' => $user->name,
                'email' => $user->email,
                'criada_em' => $user->created_at->toIso8601String(),
                'frequencia_notificacao' => $user->frequencia_notificacao,
            ],
            'perfis_de_interesse' => $user->perfisInteresse()->get()->map(fn ($perfil) => [
                'nome_perfil' => $perfil->nome_perfil,
                'descricao_texto' => $perfil->descricao_texto,
                'threshold_similaridade' => $perfil->threshold_similaridade,
                'ativo' => $perfil->ativo,
                'criado_em' => $perfil->created_at->toIso8601String(),
                'partilhado_com' => $perfil->utilizadoresPartilhados->pluck('email')->values(),
            ]),
            'favoritos' => $user->favoritos()->with('publicacao:id,titulo,eli_id')->get()->map(fn ($favorito) => [
                'titulo' => $favorito->publicacao->titulo,
                'eli_id' => $favorito->publicacao->eli_id,
                'adicionado_em' => $favorito->created_at->toIso8601String(),
            ]),
            'conversas_do_assistente' => $user->conversas()->with('mensagens')->get()->map(fn ($conversa) => [
                'titulo' => $conversa->titulo,
                'criada_em' => $conversa->created_at->toIso8601String(),
                'mensagens' => $conversa->mensagens->map(fn ($mensagem) => [
                    'autor' => $mensagem->autor,
                    'texto' => $mensagem->texto,
                    'fontes' => $mensagem->fontes,
                ]),
            ]),
        ];

        $json = json_encode($dados, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return response($json, 200, [
            'Content-Type' => 'application/json',
            'Content-Disposition' => 'attachment; filename="os-meus-dados-legislacao-pt.json"',
        ]);
    }
}
