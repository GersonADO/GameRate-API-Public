<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Review extends Model
{
    protected $fillable = [
        'user_id',
        'game_id',
        'score',
        'comment',
    ];

    // Una reseña pertenece a un usuario.
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // Una reseña pertenece a un videojuego.
    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }
}
