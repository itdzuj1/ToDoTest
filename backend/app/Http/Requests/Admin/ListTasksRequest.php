<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\BaseListTasksRequest;
use App\Models\Admin;
use App\Models\TodoList;

final class ListTasksRequest extends BaseListTasksRequest
{
    public function authorize(): bool
    {
        return $this->user('admin') instanceof Admin;
    }

    protected function tagOwnerId(): int
    {
        $todoList = $this->route('todoList');

        return $todoList instanceof TodoList ? $todoList->user_id : 0;
    }
}
