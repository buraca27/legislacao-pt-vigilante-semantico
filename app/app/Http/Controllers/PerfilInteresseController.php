<?php

namespace App\Http\Controllers;

use App\Exceptions\EmbeddingsServiceException;
use App\Http\Requests\StorePerfilInteresseRequest;
use App\Http\Requests\UpdatePerfilInteresseRequest;
use App\Models\PerfilInteresse;
use App\Models\User;
use App\Services\Embeddings\EmbeddingsClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Redirect;
use Inertia\Inertia;
use Inertia\Response;

/**
 * F3 — CRUD de perfis de interesse.
 *
 * Ao contrário da F2 (embeddings de publicações, geradas em fila e
 * resilientes a falha do microserviço), aqui a geração é síncrona e, se
 * falhar, o pedido falha com um erro claro em vez de gravar um perfil sem
 * embedding: o utilizador está presente no ecrã e pode simplesmente tentar
 * de novo — não há razão para um perfil "pendente" invisível, e o schema
 * de perfis_interesse (ao contrário de publicacoes) não tem colunas de
 * retry/erro para o suportar.
 */
class PerfilInteresseController extends Controller
{
    public function __construct(private readonly EmbeddingsClient $embeddings) {}

    public function index(Request $request): Response
    {
        $userId = $request->user()->id;

        $proprios = PerfilInteresse::query()
            ->where('user_id', $userId)
            ->withCount('notificacoesEnviadas')
            ->with('utilizadoresPartilhados:id,name,email')
            ->latest()
            ->get()
            ->map(fn (PerfilInteresse $perfil) => $this->paraArray($perfil, souDono: true));

        // Partilhados comigo (extra, fora do F1-F9) — perfis de outra
        // pessoa que me deram acesso; só ver, não editar/apagar/partilhar
        // (ver PerfilInteressePolicy).
        $partilhados = $request->user()->perfisPartilhadosComigo()
            ->withCount('notificacoesEnviadas')
            ->with('user:id,name')
            ->latest()
            ->get()
            ->map(fn (PerfilInteresse $perfil) => $this->paraArray($perfil, souDono: false));

        return Inertia::render('PerfisInteresse/Index', [
            'perfis' => $proprios,
            'perfisPartilhadosComigo' => $partilhados,
        ]);
    }

    private function paraArray(PerfilInteresse $perfil, bool $souDono): array
    {
        return [
            'id' => $perfil->id,
            'nome_perfil' => $perfil->nome_perfil,
            'descricao_texto' => $perfil->descricao_texto,
            'threshold_similaridade' => $perfil->threshold_similaridade,
            'ativo' => $perfil->ativo,
            'notificacoes_count' => $perfil->notificacoes_enviadas_count,
            'created_at' => $perfil->created_at->toIso8601String(),
            'sou_dono' => $souDono,
            'dono_nome' => $souDono ? null : $perfil->user->name,
            'partilhado_com' => $souDono
                ? $perfil->utilizadoresPartilhados->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email])->values()
                : [],
        ];
    }

    public function store(StorePerfilInteresseRequest $request): RedirectResponse
    {
        $dados = $request->validated();

        try {
            $resultado = $this->embeddings->embed($dados['descricao_texto'], 'query');
        } catch (EmbeddingsServiceException $e) {
            return back()
                ->withInput()
                ->withErrors(['descricao_texto' => 'Não foi possível gerar o embedding deste perfil agora (serviço indisponível). Tenta novamente dentro de momentos.']);
        }

        $request->user()->perfisInteresse()->create([
            'nome_perfil' => $dados['nome_perfil'],
            'descricao_texto' => $dados['descricao_texto'],
            'embedding' => $resultado['embedding'],
            'threshold_similaridade' => $dados['threshold_similaridade'] ?? config('legislacao.threshold_default'),
            'ativo' => true,
        ]);

        return Redirect::route('perfis-interesse.index')->with('status', 'perfil-criado');
    }

    public function update(UpdatePerfilInteresseRequest $request, PerfilInteresse $perfilInteresse): RedirectResponse
    {
        // Autorização já garantida por UpdatePerfilInteresseRequest::authorize()
        // (só o dono) — mantido assim, não duplicado aqui, para haver um
        // único sítio a decidir "quem pode editar isto".
        $dados = $request->validated();

        $descricaoMudou = $dados['descricao_texto'] !== $perfilInteresse->descricao_texto;

        $embedding = $perfilInteresse->embedding;
        if ($descricaoMudou) {
            try {
                $resultado = $this->embeddings->embed($dados['descricao_texto'], 'query');
                $embedding = $resultado['embedding'];
            } catch (EmbeddingsServiceException $e) {
                return back()
                    ->withInput()
                    ->withErrors(['descricao_texto' => 'Não foi possível atualizar o embedding deste perfil agora (serviço indisponível). Tenta novamente dentro de momentos.']);
            }
        }

        $perfilInteresse->update([
            'nome_perfil' => $dados['nome_perfil'],
            'descricao_texto' => $dados['descricao_texto'],
            'embedding' => $embedding,
            'threshold_similaridade' => $dados['threshold_similaridade'] ?? $perfilInteresse->threshold_similaridade,
            'ativo' => $dados['ativo'],
        ]);

        return Redirect::route('perfis-interesse.index')->with('status', 'perfil-atualizado');
    }

    public function destroy(PerfilInteresse $perfilInteresse): RedirectResponse
    {
        Gate::authorize('delete', $perfilInteresse);

        $perfilInteresse->delete();

        return Redirect::route('perfis-interesse.index')->with('status', 'perfil-apagado');
    }

    /**
     * Partilhar um perfil com outra pessoa, por email (extra, fora do
     * F1-F9) — só o dono pode partilhar. A pessoa tem de já ter conta;
     * não há convite por email de quem ainda não existe no sistema, fora
     * do âmbito desta versão.
     */
    public function partilhar(Request $request, PerfilInteresse $perfilInteresse): RedirectResponse
    {
        Gate::authorize('partilhar', $perfilInteresse);

        $dados = $request->validate(['email' => ['required', 'email']]);

        $convidado = User::where('email', $dados['email'])->first();

        if ($convidado === null) {
            return back()->withErrors(['email' => 'Não existe nenhuma conta com este email.']);
        }

        if ($convidado->id === $perfilInteresse->user_id) {
            return back()->withErrors(['email' => 'Já és o dono deste perfil.']);
        }

        $perfilInteresse->utilizadoresPartilhados()->syncWithoutDetaching([$convidado->id]);

        return Redirect::route('perfis-interesse.index')->with('status', 'perfil-partilhado');
    }

    public function despartilhar(Request $request, PerfilInteresse $perfilInteresse, User $utilizador): RedirectResponse
    {
        Gate::authorize('partilhar', $perfilInteresse);

        $perfilInteresse->utilizadoresPartilhados()->detach($utilizador->id);

        return back()->with('status', 'perfil-despartilhado');
    }
}
