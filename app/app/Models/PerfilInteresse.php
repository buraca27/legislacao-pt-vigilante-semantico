<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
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
}
