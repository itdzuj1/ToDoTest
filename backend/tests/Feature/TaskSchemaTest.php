<?php

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\TodoList;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function insertRawTask(array $attributes): void
{
    DB::table('tasks')->insert([
        'todo_list_id' => TodoList::factory()->create()->id,
        'title' => 'Raw task',
        'created_at' => now(),
        'updated_at' => now(),
        ...$attributes,
    ]);
}

it('accepts every task status from the enum', function (TaskStatus $status) {
    insertRawTask(['status' => $status]);

    expect(DB::table('tasks')->where('status', $status)->count())->toBe(1);
})->with(TaskStatus::cases());

it('accepts every task priority from the enum', function (TaskPriority $priority) {
    insertRawTask(['priority' => $priority]);

    expect(DB::table('tasks')->where('priority', $priority)->count())->toBe(1);
})->with(TaskPriority::cases());

it('rejects an unknown task status or priority at the database level', function (string $column, string $constraint) {
    expect(fn () => insertRawTask([$column => 'whatever']))
        ->toThrow(QueryException::class, $constraint);
})->with([
    'status' => ['status', 'tasks_status_check'],
    'priority' => ['priority', 'tasks_priority_check'],
]);

it('indexes task tags by tag id', function () {
    expect(Schema::hasIndex('task_tag', ['tag_id']))->toBeTrue();
});
