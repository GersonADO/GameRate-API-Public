<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Favorite extends Model
{
    protected $fillable = [
        'user_id',
        'game_id',
    ];

    // Un favorito pertenece a un usuario.
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // Un favorito corresponde a un videojuego.
    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }
}
