<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class ProfileReviewResource extends ReviewResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'game' => new GameSummaryResource($this->whenLoaded('game')),
        ];
    }
}
