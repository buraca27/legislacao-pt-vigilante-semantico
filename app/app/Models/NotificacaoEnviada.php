<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificacaoEnviada extends Model
{
    use HasFactory;

    protected $table = 'notificacoes_enviadas';

    public $timestamps = false;

    protected $fillable = [
        'perfil_interesse_id',
        'publicacao_id',
        'score_similaridade',
        'explicacao_gerada',
        'enviado_em',
        'incluido_em_resumo_em',
    ];

    protected $casts = [
        'score_similaridade' => 'float',
        'enviado_em' => 'datetime',
        'incluido_em_resumo_em' => 'datetime',
    ];

    public function perfilInteresse(): BelongsTo
    {
        return $this->belongsTo(PerfilInteresse::class);
    }

    public function publicacao(): BelongsTo
    {
        return $this->belongsTo(Publicacao::class);
    }
}
