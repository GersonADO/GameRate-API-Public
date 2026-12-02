<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateProfileRequest;
use App\Http\Resources\FavoriteResource;
use App\Http\Resources\ProfileResource;
use App\Http\Resources\ProfileReviewResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->loadCount(['favorites', 'reviews'])->loadAvg('reviews', 'score');

        $favorites = $user->favorites()
            ->with('game:id,name,cover_image')
            ->latest()
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        $reviews = $user->reviews()
            ->with(['user:id,name,avatar', 'game:id,name,cover_image'])
            ->latest()
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        return response()->json([
            'user' => new ProfileResource($user),
            'stats' => [
                'favorites_count' => (int) $user->favorites_count,
                'reviews_count' => (int) $user->reviews_count,
                'average_score' => $user->reviews_avg_score === null
                    ? null
                    : round((float) $user->reviews_avg_score, 2),
            ],
            'recent_favorites' => FavoriteResource::collection($favorites),
            'recent_reviews' => ProfileReviewResource::collection($reviews),
        ]);
    }

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $user = $request->user();
        $user->update($request->safe()->only(['name', 'bio']));

        return response()->json([
            'user' => new ProfileResource($user),
        ]);
    }
}
