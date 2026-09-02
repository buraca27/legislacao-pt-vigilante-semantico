<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Favorito extends Model
{
    protected $table = 'favoritos';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'publicacao_id',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function publicacao(): BelongsTo
    {
        return $this->belongsTo(Publicacao::class);
    }
}
