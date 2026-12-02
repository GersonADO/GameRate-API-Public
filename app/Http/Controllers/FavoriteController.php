<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreFavoriteRequest;
use App\Http\Resources\GameResource;
use App\Models\Game;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class FavoriteController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'page' => [
                'sometimes',
                'required',
                'integer',
                'min:1',
            ],
        ]);

        $games = $request->user()->favoriteGames()
            ->with('genres')
            ->withCount('reviews')
            ->withAvg('reviews', 'score')
            ->orderByPivotDesc('created_at')
            ->orderByPivotDesc('id')
            ->paginate(15);

        return GameResource::collection($games);
    }

    public function store(StoreFavoriteRequest $request, Game $game): JsonResponse
    {
        $user = $request->user();

        if ($user->favorites()->where('game_id', $game->getKey())->exists()) {
            return response()->json([
                'message' => 'This game is already in your favorites.',
            ], 409);
        }

        try {
            $user->favorites()->create([
                'game_id' => $game->getKey(),
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            if ($exception->index !== 'favorites_user_id_game_id_unique') {
                throw $exception;
            }

            return response()->json([
                'message' => 'This game is already in your favorites.',
            ], 409);
        }

        $game->load('genres')->loadCount('reviews')->loadAvg('reviews', 'score');

        return response()->json(new GameResource($game), 201);
    }

    public function destroy(Request $request, Game $game): Response
    {
        $favorite = $request->user()->favorites()
            ->where('game_id', $game->getKey())
            ->firstOrFail();

        $favorite->delete();

        return response()->noContent();
    }
}
