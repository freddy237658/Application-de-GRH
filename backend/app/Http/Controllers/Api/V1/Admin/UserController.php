<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Comptes de l'organisation courante (lecture en L0).
 * Le scope d'organisation garantit qu'un compte d'une autre organisation renvoie 404.
 */
class UserController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return UserResource::collection(User::query()->orderBy('name')->paginate(25));
    }

    public function show(User $user): UserResource
    {
        return new UserResource($user);
    }
}
