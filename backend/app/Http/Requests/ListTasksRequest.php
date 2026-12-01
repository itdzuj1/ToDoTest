<?php

namespace App\Http\Requests;

use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

final class ListTasksRequest extends BaseListTasksRequest
{
    public function authorize(): bool
    {
        $user = $this->route('user');

        return $user instanceof User
            && Gate::forUser($user)->allows('viewAny', Task::class);
    }

    protected function tagOwnerId(): int
    {
        $user = $this->route('user');

        return $user instanceof User ? $user->id : 0;
    }
}
