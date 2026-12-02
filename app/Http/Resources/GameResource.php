<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class GameResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'cover_image' => $this->cover_image ? Storage::disk('public')->url($this->cover_image) : null,
            'release_date' => $this->release_date?->toDateString(),
            'developer' => $this->developer,
            'publisher' => $this->publisher,
            'reviews_count' => $this->whenCounted('reviews', fn (): int => (int) $this->reviews_count),
            'average_score' => $this->whenAggregated('reviews', 'score', 'avg', fn (): float => round((float) $this->reviews_avg_score, 2)),
            'genres' => $this->genres->map(function ($genre) {
                return [
                    'id' => $genre->id,
                    'name' => $genre->name,
                    'slug' => $genre->slug,
                    'description' => $genre->description,
                ];
            }),
            'created_at' => $this->created_at?->toDateTimeString(),
            'updated_at' => $this->updated_at?->toDateTimeString(),
        ];
    }
}
