<?php

namespace App\Http\Resources\Admin;

use App\Http\Resources\TaskResource as PublicTaskResource;
use App\Models\Task;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Задача в ответах админки: поля публичного ресурса плюс владелец и состояние списка.
 * Связь `todoList.user` должна быть загружена заранее, иначе в коллекции будет N+1.
 *
 * @mixin Task
 */
final class TaskResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...(new PublicTaskResource($this->resource))->toArray($request),
            'user_id' => $this->todoList->user_id,
            'user_name' => $this->todoList->user->name,
            'is_list_archived' => $this->todoList->isArchived(),
        ];
    }
}
