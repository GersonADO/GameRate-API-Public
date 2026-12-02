<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateUserRoleRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;

class UserRoleController extends Controller
{
    public function update(UpdateUserRoleRequest $request, User $user): JsonResponse
    {
        $user->role = $request->validated('role');
        $user->save();

        return response()->json(new UserResource($user), 200);
    }
}
