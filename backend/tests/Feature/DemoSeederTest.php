<?php

use App\Enums\TaskStatus;
use App\Models\Admin;
use App\Models\Task;
use App\Models\TodoList;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\DB;

it('seeds demo profiles with lists, tags and tasks in every domain state', function (): void {
    $this->seed(DemoSeeder::class);

    expect(User::query()->orderBy('id')->pluck('name')->all())
        ->toBe(['Анна Смирнова', 'Пётр Иванов', 'Ольга Кузнецова'])
        ->and(User::query()->whereNotNull('blocked_at')->pluck('name')->all())->toBe(['Ольга Кузнецова'])
        ->and(TodoList::query()->count())->toBe(4)
        ->and(TodoList::query()->whereNotNull('archived_at')->pluck('title')->all())->toBe(['Личные дела'])
        ->and(Task::query()->count())->toBe(10);

    foreach (TaskStatus::cases() as $status) {
        expect(Task::query()->where('status', $status)->exists())->toBeTrue();
    }

    $tasks = Task::query()->get();
    $done = $tasks->firstWhere('title', 'Купить подарок');

    expect($tasks->firstWhere('title', 'Отправить счёт')->isOverdue())->toBeTrue()
        ->and($done->completed_at)->not->toBeNull()
        ->and($done->isOverdue())->toBeFalse()
        ->and($tasks->firstWhere('title', 'Созвон с командой')->due_at->isToday())->toBeTrue()
        ->and($tasks->firstWhere('title', 'Прочитать статью')->due_at)->toBeNull();
});

it('attaches only tags that belong to the owner of the task', function (): void {
    $this->seed(DemoSeeder::class);

    $links = DB::table('task_tag')
        ->join('tasks', 'tasks.id', '=', 'task_tag.task_id')
        ->join('todo_lists', 'todo_lists.id', '=', 'tasks.todo_list_id')
        ->join('tags', 'tags.id', '=', 'task_tag.tag_id');

    expect($links->clone()->count())->toBe(7)
        ->and($links->clone()->whereColumn('tags.user_id', '!=', 'todo_lists.user_id')->count())->toBe(0);
});

it('skips demo data with a visible warning when profiles already exist', function (): void {
    $this->seed(DemoSeeder::class);

    $this->artisan('db:seed', ['--class' => DemoSeeder::class])
        ->expectsOutputToContain('Demo data skipped')
        ->assertSuccessful();

    expect(User::query()->count())->toBe(3)
        ->and(Task::query()->count())->toBe(10);
});

it('seeds demo data from the database seeder only in the local environment', function (): void {
    config(['admin.seed' => [
        'name' => 'Seed Admin',
        'email' => 'seed-admin@example.test',
        'password' => 'seed-admin-password',
    ]]);

    $this->seed(DatabaseSeeder::class);

    expect(Admin::query()->count())->toBe(1)
        ->and(User::query()->count())->toBe(0);

    $this->app->detectEnvironment(fn (): string => 'local');
    $this->seed(DatabaseSeeder::class);

    expect(Admin::query()->count())->toBe(1)
        ->and(User::query()->count())->toBe(3);
});
