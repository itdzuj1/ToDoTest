<?php

namespace App\Http\Requests;

use App\Models\Task;
use App\Models\TodoList;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Gate;

final class StoreTaskRequest extends BaseSaveTaskRequest
{
    public function authorize(): bool
    {
        $user = $this->route('user');
        $todoList = $this->route('todoList');

        return $user instanceof User
            && $todoList instanceof TodoList
            && Gate::forUser($user)->allows('create', [Task::class, $todoList]);
    }

    /**
     * @return array<string, list<ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            // При создании название обязательно, при правке его можно не присылать.
            'title' => ['required', 'string', 'max:120'],
        ];
    }

    protected function tagOwnerId(): int
    {
        $user = $this->route('user');

        return $user instanceof User ? $user->id : 0;
    }
}
