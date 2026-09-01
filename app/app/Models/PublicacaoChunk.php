<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Pgvector\Laravel\HasNeighbors;
use Pgvector\Laravel\Vector;

/**
 * Um pedaço (chunk) do texto de uma Publicacao, com o seu próprio embedding
 * — ver a migration create_publicacao_chunks_table para o porquê de isto
 * existir (embutir a lei inteira falha para diplomas longos).
 */
class PublicacaoChunk extends Model
{
    use HasNeighbors;

    protected $table = 'publicacao_chunks';

    protected $fillable = [
        'publicacao_id',
        'ordem',
        'texto',
        'embedding',
    ];

    protected $casts = [
        'embedding' => Vector::class,
    ];

    public function publicacao(): BelongsTo
    {
        return $this->belongsTo(Publicacao::class);
    }
}
