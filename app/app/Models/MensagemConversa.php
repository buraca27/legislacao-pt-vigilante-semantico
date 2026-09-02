<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MensagemConversa extends Model
{
    protected $table = 'mensagens_conversa';

    public $timestamps = false;

    protected $fillable = [
        'conversa_id',
        'autor',
        'texto',
        'fontes',
    ];

    protected $casts = [
        'fontes' => 'array',
        'created_at' => 'datetime',
    ];

    public function conversa(): BelongsTo
    {
        return $this->belongsTo(Conversa::class);
    }
}
