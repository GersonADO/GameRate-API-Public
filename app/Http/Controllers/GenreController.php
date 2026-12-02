<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreGenreRequest;
use App\Http\Requests\UpdateGenreRequest;
use App\Http\Resources\GenreResource;
use App\Models\Genre;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class GenreController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $genres = Genre::latest()->paginate(15);

        return GenreResource::collection($genres);
    }

    public function show(Genre $genre): JsonResponse
    {
        return response()->json(new GenreResource($genre));
    }

    public function store(StoreGenreRequest $request): JsonResponse
    {
        $genre = Genre::create($request->validated());

        return response()->json(new GenreResource($genre), 201);
    }

    public function update(UpdateGenreRequest $request, Genre $genre): JsonResponse
    {
        $genre->update($request->validated());

        return response()->json(new GenreResource($genre), 200);
    }

    public function destroy(Genre $genre): Response
    {
        if ($genre->games()->exists()) {
            return response()->json([
                'message' => 'This genre is associated with one or more games and cannot be deleted.',
            ], 409);
        }

        $genre->delete();

        return response()->noContent();
    }
}
