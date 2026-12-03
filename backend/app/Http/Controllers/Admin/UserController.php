<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserFilter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ListUsersRequest;
use App\Http\Resources\UserResource;
use App\Models\TodoList;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class UserController extends Controller
{
    public function index(ListUsersRequest $request): AnonymousResourceCollection
    {
        // whereLike на Postgres — ILIKE: регистр не учитывается, в том числе для кириллицы.
        $query = User::query()
            ->when($request->search(), fn (Builder $query, string $search) => $query->whereLike('name', "%{$search}%"));

        match ($request->filter()) {
            UserFilter::Active => $query->whereNull('blocked_at'),
            UserFilter::Blocked => $query->whereNotNull('blocked_at'),
            UserFilter::All => $query,
        };

        $users = $query
            ->withCount(User::resourceCountRelations())
            ->orderBy('normalized_name')
            ->orderBy('id')
            ->paginate($request->perPage())
            ->withQueryString();

        return UserResource::collection($users);
    }

    public function show(User $user): UserResource
    {
        $user->loadCount(User::resourceCountRelations());
        $user->load([
            'todoLists' => fn ($query) => $query
                ->orderBy('id')
                ->withCount(TodoList::resourceCountRelations()),
        ]);

        return new UserResource($user);
    }

    public function block(User $user): UserResource
    {
        $user->block();
        $user->loadCount(User::resourceCountRelations());

        return new UserResource($user);
    }

    public function unblock(User $user): UserResource
    {
        $user->unblock();
        $user->loadCount(User::resourceCountRelations());

        return new UserResource($user);
    }
}
