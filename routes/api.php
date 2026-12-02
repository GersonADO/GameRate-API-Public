<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\FavoriteController;
use App\Http\Controllers\GameController;
use App\Http\Controllers\GenreController;
use App\Http\Controllers\ProfileAvatarController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProfileReviewController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\UserRoleController;
use App\Models\Game;
use App\Models\Genre;
use Illuminate\Support\Facades\Route;

Route::get('/test', function () {
    return response()->json([
        'message' => 'API de GameRate funcionando correctamente',
    ]);
});

Route::get('/games', [GameController::class, 'index'])->name('games.index');
Route::get('/games/{game}', [GameController::class, 'show'])->name('games.show');
Route::post('/games', [GameController::class, 'store'])->middleware('auth:sanctum')->can('create', Game::class)->name('games.store');
Route::match(['put', 'patch', 'post'], '/games/{game}', [GameController::class, 'update'])->middleware('auth:sanctum')->can('update', 'game')->name('games.update');
Route::delete('/games/{game}', [GameController::class, 'destroy'])->middleware('auth:sanctum')->can('delete', 'game')->name('games.destroy');

Route::get('/games/{game}/reviews', [ReviewController::class, 'index'])->name('games.reviews.index');
Route::post('/games/{game}/reviews', [ReviewController::class, 'store'])->middleware('auth:sanctum')->name('games.reviews.store');
Route::match(['put', 'patch'], '/reviews/{review}', [ReviewController::class, 'update'])->middleware('auth:sanctum')->name('reviews.update');
Route::delete('/reviews/{review}', [ReviewController::class, 'destroy'])->middleware('auth:sanctum')->name('reviews.destroy');

Route::get('/favorites', [FavoriteController::class, 'index'])->middleware('auth:sanctum')->name('favorites.index');
Route::post('/favorites/{game}', [FavoriteController::class, 'store'])->middleware('auth:sanctum')->name('favorites.store');
Route::delete('/favorites/{game}', [FavoriteController::class, 'destroy'])->middleware('auth:sanctum')->name('favorites.destroy');

Route::get('/profile', [ProfileController::class, 'show'])->middleware('auth:sanctum')->name('profile.show');
Route::get('/profile/reviews', [ProfileReviewController::class, 'index'])->middleware('auth:sanctum')->name('profile.reviews.index');
Route::patch('/profile', [ProfileController::class, 'update'])->middleware('auth:sanctum')->name('profile.update');
Route::post('/profile/avatar', [ProfileAvatarController::class, 'store'])->middleware('auth:sanctum')->name('profile.avatar.store');
Route::delete('/profile/avatar', [ProfileAvatarController::class, 'destroy'])->middleware('auth:sanctum')->name('profile.avatar.destroy');

Route::get('/genres', [GenreController::class, 'index'])->name('genres.index');
Route::get('/genres/{genre}', [GenreController::class, 'show'])->name('genres.show');
Route::post('/genres', [GenreController::class, 'store'])->middleware('auth:sanctum')->can('create', Genre::class)->name('genres.store');
Route::match(['put', 'patch', 'post'], '/genres/{genre}', [GenreController::class, 'update'])->middleware('auth:sanctum')->can('update', 'genre')->name('genres.update');
Route::delete('/genres/{genre}', [GenreController::class, 'destroy'])->middleware('auth:sanctum')->can('delete', 'genre')->name('genres.destroy');

Route::patch('/users/{user}/role', [UserRoleController::class, 'update'])->middleware('auth:sanctum')->can('changeRole', 'user')->name('users.role.update');

Route::post('/register', [AuthController::class, 'register'])->name('auth.register');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1')->name('auth.login');
Route::get('/user', [AuthController::class, 'user'])
    ->middleware('auth:sanctum')
    ->name('auth.user');
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth:sanctum')->name('auth.logout');
