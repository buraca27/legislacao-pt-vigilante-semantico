<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HistoricoAlteracao extends Model
{
    use HasFactory;

    protected $table = 'historico_alteracoes';

    protected $fillable = [
        'publicacao_id',
        'versao_anterior_texto',
        'versao_nova_texto',
        'data_alteracao',
        'diploma_alterador_eli_id',
        'hash_commit',
    ];

    protected $casts = [
        'data_alteracao' => 'date',
    ];

    public function publicacao(): BelongsTo
    {
        return $this->belongsTo(Publicacao::class);
    }
}
