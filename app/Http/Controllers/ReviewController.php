<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreReviewRequest;
use App\Http\Requests\UpdateReviewRequest;
use App\Http\Resources\ReviewResource;
use App\Models\Game;
use App\Models\Review;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class ReviewController extends Controller
{
    public function index(Game $game): AnonymousResourceCollection
    {
        $reviews = $game->reviews()
            ->with('user:id,name,avatar')
            ->latest()
            ->orderByDesc('id')
            ->paginate(15);

        return ReviewResource::collection($reviews);
    }

    public function store(StoreReviewRequest $request, Game $game): JsonResponse
    {
        $userId = $request->user()->getKey();

        if ($game->reviews()->where('user_id', $userId)->exists()) {
            return response()->json([
                'message' => 'You have already reviewed this game.',
            ], 409);
        }

        $data = $request->validated();

        try {
            $review = $game->reviews()->create([
                'user_id' => $userId,
                'score' => $data['score'],
                'comment' => $data['comment'] ?? null,
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            if ($exception->index !== 'reviews_user_id_game_id_unique') {
                throw $exception;
            }

            return response()->json([
                'message' => 'You have already reviewed this game.',
            ], 409);
        }

        return response()->json(new ReviewResource($review->load('user:id,name,avatar')), 201);
    }

    public function update(UpdateReviewRequest $request, Review $review): JsonResponse
    {
        $review->update($request->safe()->only(['score', 'comment']));

        return response()->json(new ReviewResource($review->load('user:id,name,avatar')), 200);
    }

    public function destroy(Review $review): Response
    {
        Gate::authorize('delete', $review);

        $review->delete();

        return response()->noContent();
    }
}
