<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileAvatarRequest;
use App\Http\Resources\ProfileResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class ProfileAvatarController extends Controller
{
    public function store(ProfileAvatarRequest $request): JsonResponse
    {
        $user = $request->user();
        $file = $request->file('avatar');
        $directory = 'avatars/'.$user->getKey();
        $newPath = $directory.'/'.$file->hashName();
        $storedPath = false;

        try {
            $storedPath = $file->storeAs($directory, $file->hashName(), 'public');
        } catch (Throwable $exception) {
            report($exception);
        }

        if ($storedPath !== $newPath) {
            $this->deleteAvatarFile((int) $user->getKey(), $newPath);

            return response()->json([
                'message' => 'Unable to save profile photo. Please try again.',
            ], 503);
        }

        try {
            $user = $this->updateAvatar($user, $newPath);
        } catch (Throwable $exception) {
            $this->deleteAvatarFile((int) $user->getKey(), $newPath);

            throw $exception;
        }

        return response()->json(['user' => new ProfileResource($user)]);
    }

    public function destroy(ProfileAvatarRequest $request): JsonResponse
    {
        $user = $this->updateAvatar($request->user(), null);

        return response()->json(['user' => new ProfileResource($user)]);
    }

    private function updateAvatar(User $authenticatedUser, ?string $path): User
    {
        return DB::transaction(function () use ($authenticatedUser, $path): User {
            $user = $authenticatedUser->newQuery()
                ->lockForUpdate()
                ->findOrFail($authenticatedUser->getKey());
            $oldPath = $user->avatar;
            $user->avatar = $path;

            if (! $user->save()) {
                throw new RuntimeException('Unable to persist the profile photo reference.');
            }

            DB::afterCommit(fn () => $this->deleteAvatarFile((int) $user->getKey(), $oldPath));

            return $user;
        });
    }

    private function deleteAvatarFile(int $userId, ?string $path): void
    {
        if ($path === null) {
            return;
        }

        if (! preg_match('/\Aavatars\/'.$userId.'\/[A-Za-z0-9_-]+\.(?:jpe?g|png|webp)\z/', $path)) {
            Log::warning('Skipped profile photo cleanup outside the allowed user avatar path.', [
                'user_id' => $userId,
                'path' => $path,
            ]);

            return;
        }

        try {
            if (Storage::disk('public')->delete($path)) {
                return;
            }
        } catch (Throwable $exception) {
            Log::warning('Unable to clean up profile photo.', [
                'user_id' => $userId,
                'path' => $path,
                'exception' => $exception,
            ]);

            return;
        }

        Log::warning('Unable to clean up profile photo.', ['user_id' => $userId, 'path' => $path]);
    }
}
