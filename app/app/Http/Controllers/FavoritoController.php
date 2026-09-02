<?php

namespace App\Http\Controllers;

use App\Models\Favorito;
use App\Models\Publicacao;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Marcar leis como favoritas (extra, fora do F1-F9) — lista pessoal por
 * utilizador. `updateOrCreate`/`delete` em vez de um toggle único porque o
 * botão na UI já sabe se está favoritado ou não (estado vindo do Inertia
 * props) e manda o pedido certo diretamente, sem precisar de o servidor
 * adivinhar a intenção.
 */
class FavoritoController extends Controller
{
    public function index(Request $request): Response
    {
        $favoritos = Publicacao::query()
            ->join('favoritos', 'favoritos.publicacao_id', '=', 'publicacoes.id')
            ->where('favoritos.user_id', $request->user()->id)
            ->orderByDesc('favoritos.created_at')
            ->select('publicacoes.*')
            ->paginate(20)
            ->through(fn (Publicacao $p) => [
                'id' => $p->id,
                'eli_id' => $p->eli_id,
                'tipo' => $p->tipo,
                'titulo' => $p->titulo,
                'data_publicacao' => $p->data_publicacao->toDateString(),
            ]);

        return Inertia::render('Favoritos/Index', [
            'favoritos' => $favoritos,
        ]);
    }

    public function store(Request $request, Publicacao $publicacao): RedirectResponse
    {
        Favorito::updateOrCreate([
            'user_id' => $request->user()->id,
            'publicacao_id' => $publicacao->id,
        ]);

        return back();
    }

    public function destroy(Request $request, Publicacao $publicacao): RedirectResponse
    {
        Favorito::where('user_id', $request->user()->id)
            ->where('publicacao_id', $publicacao->id)
            ->delete();

        return back();
    }
}
