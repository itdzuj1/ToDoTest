<?php

namespace App\Http\Requests;

use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

final class UpdateTaskRequest extends BaseSaveTaskRequest
{
    public function authorize(): bool
    {
        $user = $this->route('user');
        $task = $this->route('task');

        return $user instanceof User
            && $task instanceof Task
            && Gate::forUser($user)->allows('update', $task);
    }

    protected function tagOwnerId(): int
    {
        $user = $this->route('user');

        return $user instanceof User ? $user->id : 0;
    }
}
