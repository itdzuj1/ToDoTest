<?php

namespace App\Policies;

use App\Models\Task;
use App\Models\TodoList;
use App\Models\User;
use App\Policies\Concerns\HandlesAdminAndBlockedUsers;

final class TaskPolicy
{
    use HandlesAdminAndBlockedUsers;

    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Task $task): bool
    {
        return $task->todoList->user_id === $user->id;
    }

    public function create(User $user, TodoList $todoList): bool
    {
        return $this->ownsActiveList($user, $todoList);
    }

    public function update(User $user, Task $task): bool
    {
        return $this->ownsActiveList($user, $this->currentList($task));
    }

    public function delete(User $user, Task $task): bool
    {
        return $this->ownsActiveList($user, $this->currentList($task));
    }

    /**
     * Менять задачи может только владелец списка и только пока список не в архиве.
     * Что значит «в архиве», знает одна модель — TodoList::isArchived().
     */
    private function ownsActiveList(User $user, TodoList $todoList): bool
    {
        return $todoList->user_id === $user->id && ! $todoList->isArchived();
    }

    /**
     * Список читается из базы заново, а не из связи $task->todoList: загруженная связь — снимок
     * на момент загрузки, и после архивации списка через другой объект решение о правах опиралось бы
     * на устаревшие данные.
     */
    private function currentList(Task $task): TodoList
    {
        return $task->todoList()->firstOrFail();
    }
}
