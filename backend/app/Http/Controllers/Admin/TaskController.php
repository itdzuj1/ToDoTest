<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ListAllTasksRequest;
use App\Http\Requests\Admin\ListTasksRequest;
use App\Http\Requests\Admin\UpdateTaskRequest;
use App\Http\Resources\Admin\TaskResource;
use App\Models\Task;
use App\Models\TodoList;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

final class TaskController extends Controller
{
    public function indexAll(ListAllTasksRequest $request): AnonymousResourceCollection
    {
        $listArchived = $request->listArchived();

        $tasks = Task::query()
            ->with(['tags', 'todoList.user'])
            ->when($request->userId(), fn (Builder $query, int $userId) => $query
                ->whereRelation('todoList', 'user_id', $userId))
            ->when($listArchived !== null, fn (Builder $query) => $query
                ->whereRelation('todoList', fn (Builder $query) => $listArchived
                    ? $query->whereNotNull('archived_at')
                    : $query->whereNull('archived_at')))
            ->filterAndSort($request->listParams())
            ->paginate($request->perPage())
            ->withQueryString();

        return TaskResource::collection($tasks);
    }

    public function index(ListTasksRequest $request, TodoList $todoList): AnonymousResourceCollection
    {
        $tasks = $todoList->tasks()
            ->with(['tags', 'todoList.user'])
            ->filterAndSort($request->listParams())
            ->paginate($request->perPage())
            ->withQueryString();

        return TaskResource::collection($tasks);
    }

    public function update(UpdateTaskRequest $request, Task $task): TaskResource
    {
        DB::transaction(function () use ($request, $task): void {
            $attributes = $request->validated();
            unset($attributes['status'], $attributes['priority'], $attributes['tag_ids']);

            // часто повторяется. Выносить отдельно?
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

        return new TaskResource($task->load(['tags', 'todoList.user']));
    }

    public function destroy(Task $task): Response
    {
        $task->deleteOrFail();

        return response()->noContent();
    }
}
