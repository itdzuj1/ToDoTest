<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

final class UserController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $users = User::query()
            ->withCount(User::resourceCountRelations())
            ->orderBy('normalized_name')
            ->orderBy('id')
            ->get();

        return UserResource::collection($users);
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        try {
            $user = User::query()->create($request->validated());
        } catch (UniqueConstraintViolationException) {
            // Гонка: такое же имя записали между проверкой в StoreUserRequest и вставкой —
            // дубль поймал уникальный индекс users.normalized_name.
            throw ValidationException::withMessages([
                'name' => ['A profile with this name already exists.'],
            ]);
        }

        $user->loadCount(User::resourceCountRelations());

        return (new UserResource($user))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(User $user): UserResource
    {
        $user->loadCount(User::resourceCountRelations());

        return new UserResource($user);
    }
}
