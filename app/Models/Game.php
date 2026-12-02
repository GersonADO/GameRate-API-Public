<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Game extends Model
{
    protected $fillable = [
        'name',
        'description',
        'cover_image',
        'release_date',
        'developer',
        'publisher',
    ];

    protected function casts(): array
    {
        return [
            'release_date' => 'date',
        ];
    }

    // Un videojuego puede tener muchas reseñas
    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    // Un videojuego puede pertenecer a varios generos
    public function genres(): BelongsToMany
    {
        return $this->belongsToMany(Genre::class, 'game_genre');
    }

    // Un videojuego puede estar en favoritos de muchos usuarios
    public function favoritedBy(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'favorites')
                    ->withTimestamps();
    }
}
