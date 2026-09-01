<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MetricaProcessamento extends Model
{
    use HasFactory;

    protected $table = 'metricas_processamento';

    protected $fillable = [
        'data',
        'publicacoes_processadas',
        'publicacoes_com_erro',
        'latencia_media_embedding_ms',
        'notificacoes_enviadas',
    ];

    protected $casts = [
        'data' => 'date',
        'latencia_media_embedding_ms' => 'float',
    ];
}
