<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Pgvector\Laravel\HasNeighbors;
use Pgvector\Laravel\Vector;

class PerfilInteresse extends Model
{
    use HasFactory;
    use HasNeighbors;

    protected $table = 'perfis_interesse';

    protected $fillable = [
        'user_id',
        'nome_perfil',
        'descricao_texto',
        'embedding',
        'threshold_similaridade',
        'ativo',
    ];

    protected $casts = [
        'embedding' => Vector::class,
        'threshold_similaridade' => 'float',
        'ativo' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function notificacoesEnviadas(): HasMany
    {
        return $this->hasMany(NotificacaoEnviada::class);
    }

    /**
     * Utilizadores com quem este perfil foi partilhado (extra, fora do
     * F1-F9) — além do dono (`user()`), que continua a ser o único que o
     * pode editar/apagar/partilhar. Quem está aqui só vê e recebe
     * notificações, tal como o dono.
     */
    public function utilizadoresPartilhados(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'perfil_interesse_partilhas')
            ->withPivot('created_at');
    }

    /**
     * Todos os utilizadores que devem receber notificações deste perfil —
     * o dono mais quem tiver acesso partilhado. Usado por
     * NotificarPerfis em vez de assumir sempre "só o dono".
     */
    public function todosOsUtilizadores(): Collection
    {
        return $this->utilizadoresPartilhados->push($this->user)->unique('id');
    }
}
