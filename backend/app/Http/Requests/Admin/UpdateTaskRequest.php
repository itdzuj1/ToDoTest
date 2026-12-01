<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\BaseSaveTaskRequest;
use App\Models\Admin;
use App\Models\Task;

final class UpdateTaskRequest extends BaseSaveTaskRequest
{
    public function authorize(): bool
    {
        return $this->user('admin') instanceof Admin;
    }

    protected function tagOwnerId(): int
    {
        $task = $this->route('task');

        if (! $task instanceof Task) {
            return 0;
        }

        $task->loadMissing('todoList');

        return $task->todoList->user_id;
    }
}
