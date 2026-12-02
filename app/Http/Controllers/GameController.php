<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreGameRequest;
use App\Http\Requests\UpdateGameRequest;
use App\Http\Resources\GameResource;
use App\Models\Game;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Throwable;

class GameController extends Controller
{
    public function index(): JsonResponse
    {
        $games = Game::with('genres')
            ->withCount('reviews')
            ->withAvg('reviews', 'score')
            ->latest()
            ->paginate(15);

        return response()->json(GameResource::collection($games));
    }

    public function show(Game $game): JsonResponse
    {
        $game->loadCount('reviews')->loadAvg('reviews', 'score');

        return response()->json(new GameResource($game->load('genres')));
    }

    public function store(StoreGameRequest $request): JsonResponse
    {
        $data = $request->validated();

        $game = Game::create([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'release_date' => $data['release_date'] ?? null,
            'developer' => $data['developer'] ?? null,
            'publisher' => $data['publisher'] ?? null,
        ]);

        if ($request->hasFile('cover_image')) {
            $game->cover_image = $request->file('cover_image')->store('games/'.$game->id, 'public');
            $game->save();
        }

        if ($request->has('genres')) {
            $game->genres()->sync($request->validated('genres') ?? []);
        }

        $game->loadCount('reviews')->loadAvg('reviews', 'score');

        return response()->json(new GameResource($game->load('genres')), 201);
    }

    public function update(UpdateGameRequest $request, Game $game): JsonResponse
    {
        $data = $request->validated();
        $oldCover = $game->cover_image;

        if ($request->hasFile('cover_image')) {
            $newPath = $request->file('cover_image')->store('games/'.$game->id, 'public');

            try {
                $game->update(Arr::only($data, ['name', 'description', 'release_date', 'developer', 'publisher']));
                $game->cover_image = $newPath;
                $game->save();
            } catch (Throwable $throwable) {
                Storage::disk('public')->delete($newPath);

                throw $throwable;
            }

            if ($oldCover) {
                Storage::disk('public')->delete($oldCover);
            }
        } else {
            $game->update(Arr::only($data, ['name', 'description', 'release_date', 'developer', 'publisher']));
        }

        if ($request->has('genres')) {
            $game->genres()->sync($request->validated('genres') ?? []);
        }

        $game->loadCount('reviews')->loadAvg('reviews', 'score');

        return response()->json(new GameResource($game->load('genres')), 200);
    }

    public function destroy(Game $game): Response
    {
        $coverImage = $game->cover_image;

        $game->delete();

        if ($coverImage) {
            Storage::disk('public')->delete($coverImage);
        }

        return response()->noContent();
    }
}
