<?php

namespace App\Actions;

use App\Http\Requests\BaseSaveTaskRequest;
use App\Models\Task;
use Illuminate\Support\Facades\DB;

/**
 * Частичное обновление задачи — общий сценарий публичного и админского PATCH.
 * Меняет только присланные поля; статус идёт через changeStatus(), чтобы согласовать completed_at.
 */
final class UpdateTask
{
    public function handle(Task $task, BaseSaveTaskRequest $request): void
    {
        DB::transaction(function () use ($request, $task): void {
            $attributes = $request->validated();
            unset($attributes['status'], $attributes['priority'], $attributes['tag_ids']);

            if (array_key_exists('due_at', $attributes)) {
                $attributes['due_at'] = $request->dueAt();
            }

            $priority = $request->priority();

            if ($priority !== null) {
                $attributes['priority'] = $priority;
            }

            $task->fill($attributes);
            $status = $request->status();

            if ($status !== null) {
                $task->changeStatus($status);
            } else {
                $task->saveOrFail();
            }

            $tagIds = $request->tagIds();

            if ($tagIds !== null) {
                $task->tags()->sync($tagIds);
            }
        });
    }
}
