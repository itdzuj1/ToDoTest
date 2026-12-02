<?php

namespace App\Policies;

use App\Models\TodoList;
use App\Models\User;
use App\Policies\Concerns\HandlesAdminAndBlockedUsers;

final class TodoListPolicy
{
    use HandlesAdminAndBlockedUsers;

    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, TodoList $todoList): bool
    {
        return $todoList->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, TodoList $todoList): bool
    {
        return $todoList->user_id === $user->id && ! $todoList->isArchived();
    }

    public function archive(User $user, TodoList $todoList): bool
    {
        return $todoList->user_id === $user->id;
    }

    public function restore(User $user, TodoList $todoList): bool
    {
        return $todoList->user_id === $user->id;
    }
}
