<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Pgvector\Laravel\HasNeighbors;
use Pgvector\Laravel\Vector;

class Publicacao extends Model
{
    use HasFactory;
    use HasNeighbors;

    // O plural automático do Eloquent (baseado em regras de inglês) produzia
    // "publicacaos" para um nome de tabela em português — explícito em vez
    // de deixar a convenção adivinhar mal.
    protected $table = 'publicacoes';

    protected $fillable = [
        'eli_id',
        'tipo',
        'serie',
        'data_publicacao',
        'titulo',
        'texto_completo',
        'hash_commit_origem',
        'origem_path',
        'embedding',
        'processado_em',
        'erro_processamento',
        'tentativas_embedding',
    ];

    protected $casts = [
        'data_publicacao' => 'date',
        'processado_em' => 'datetime',
        'embedding' => Vector::class,
    ];

    public function historicoAlteracoes(): HasMany
    {
        return $this->hasMany(HistoricoAlteracao::class);
    }

    public function notificacoesEnviadas(): HasMany
    {
        return $this->hasMany(NotificacaoEnviada::class);
    }

    public function chunks(): HasMany
    {
        return $this->hasMany(PublicacaoChunk::class)->orderBy('ordem');
    }

    public function precisaDeEmbedding(): bool
    {
        return is_null($this->processado_em);
    }
}
