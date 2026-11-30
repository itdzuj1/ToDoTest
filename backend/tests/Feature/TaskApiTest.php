<?php

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Tag;
use App\Models\Task;
use App\Models\TodoList;
use App\Models\User;

it('creates a task with normalized title and default values', function () {
    $user = User::factory()->create();
    $todoList = TodoList::factory()->for($user)->create();
    $otherList = TodoList::factory()->for($user)->create();

    $this->postJson("/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks", [
        'title' => '  Купить   продукты ',
        'todo_list_id' => $otherList->id,
        'completed_at' => now()->toISOString(),
    ])
        ->assertCreated()
        ->assertJsonPath('data.todo_list_id', $todoList->id)
        ->assertJsonPath('data.title', 'Купить продукты')
        ->assertJsonPath('data.description', null)
        ->assertJsonPath('data.status', TaskStatus::Todo->value)
        ->assertJsonPath('data.priority', TaskPriority::Medium->value)
        ->assertJsonPath('data.due_at', null)
        ->assertJsonPath('data.completed_at', null)
        ->assertJsonPath('data.tags', []);

    $this->assertDatabaseHas('tasks', [
        'todo_list_id' => $todoList->id,
        'title' => 'Купить продукты',
        'status' => TaskStatus::Todo,
        'priority' => TaskPriority::Medium,
        'completed_at' => null,
    ]);
});

it('creates a task with status priority description and due date', function () {
    $user = User::factory()->create();
    $todoList = TodoList::factory()->for($user)->create();

    $this->postJson("/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks", [
        'title' => 'Опубликовать отчёт',
        'description' => 'Проверить итоговые цифры',
        'status' => TaskStatus::Done->value,
        'priority' => TaskPriority::High->value,
        'due_at' => '2030-08-10T15:30:00+03:00',
    ])
        ->assertCreated()
        ->assertJsonPath('data.description', 'Проверить итоговые цифры')
        ->assertJsonPath('data.status', TaskStatus::Done->value)
        ->assertJsonPath('data.priority', TaskPriority::High->value)
        ->assertJsonPath('data.due_at', '2030-08-10T12:30:00.000000Z')
        ->assertJsonPath('data.is_overdue', false)
        ->assertJsonPath('data.completed_at', fn (mixed $value) => is_string($value));
});

it('lists and shows only tasks from the selected list with tags loaded', function () {
    $user = User::factory()->create();
    $todoList = TodoList::factory()->for($user)->create();
    $firstTask = Task::factory()->for($todoList)->create();
    $secondTask = Task::factory()->for($todoList)->create();
    $tag = Tag::factory()->for($user)->create();
    $secondTask->tags()->attach($tag);
    Task::factory()->create();

    $this->getJson("/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks")
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $secondTask->id)
        ->assertJsonPath('data.0.tags.0.id', $tag->id)
        ->assertJsonPath('data.1.id', $firstTask->id);

    $this->getJson("/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks/{$secondTask->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $secondTask->id)
        ->assertJsonPath('data.tags.0.id', $tag->id);
});

it('never exposes admin-only owner fields in public task responses', function () {
    $user = User::factory()->create();
    $todoList = TodoList::factory()->for($user)->create();
    $task = Task::factory()->for($todoList)->create();
    $tag = Tag::factory()->for($user)->create();
    $base = "/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks";

    $responses = [
        'index' => $this->getJson($base),
        'show' => $this->getJson("{$base}/{$task->id}"),
        'store' => $this->postJson($base, ['title' => 'New task', 'tag_ids' => [$tag->id]]),
        'update' => $this->patchJson("{$base}/{$task->id}", ['title' => 'Renamed', 'tag_ids' => [$tag->id]]),
    ];

    foreach ($responses as $action => $response) {
        $task = $action === 'index' ? $response->json('data.0') : $response->json('data');

        expect($response->isSuccessful())->toBeTrue()
            ->and($task)->not->toHaveKeys(['user_id', 'user_name', 'is_list_archived']);
    }
});

it('updates task fields and keeps completed_at consistent with status', function () {
    $user = User::factory()->create();
    $todoList = TodoList::factory()->for($user)->create();
    $task = Task::factory()->for($todoList)->create([
        'status' => TaskStatus::Todo,
        'completed_at' => null,
    ]);

    $this->patchJson("/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks/{$task->id}", [
        'title' => '  Готовая   задача ',
        'description' => null,
        'status' => TaskStatus::Done->value,
        'priority' => TaskPriority::Low->value,
        'due_at' => '2030-08-10T12:00:00Z',
    ])
        ->assertOk()
        ->assertJsonPath('data.title', 'Готовая задача')
        ->assertJsonPath('data.description', null)
        ->assertJsonPath('data.status', TaskStatus::Done->value)
        ->assertJsonPath('data.priority', TaskPriority::Low->value)
        ->assertJsonPath('data.completed_at', fn (mixed $value) => is_string($value));

    $completedAt = $task->fresh()->completed_at;
    $this->travel(1)->minute();

    $this->patchJson("/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks/{$task->id}", [
        'status' => TaskStatus::Done->value,
    ])->assertOk();

    expect($task->fresh()->completed_at->equalTo($completedAt))->toBeTrue();

    $this->patchJson("/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks/{$task->id}", [
        'status' => TaskStatus::InProgress->value,
    ])
        ->assertOk()
        ->assertJsonPath('data.completed_at', null);
});

it('updates overdue state when a task is completed', function () {
    $user = User::factory()->create();
    $todoList = TodoList::factory()->for($user)->create();
    $task = Task::factory()->for($todoList)->overdue()->create();

    $this->getJson("/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks/{$task->id}")
        ->assertOk()
        ->assertJsonPath('data.is_overdue', true);

    $this->patchJson("/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks/{$task->id}", [
        'status' => TaskStatus::Done->value,
    ])
        ->assertOk()
        ->assertJsonPath('data.is_overdue', false);
});

it('deletes a task', function () {
    $user = User::factory()->create();
    $todoList = TodoList::factory()->for($user)->create();
    $task = Task::factory()->for($todoList)->create();

    $this->deleteJson("/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks/{$task->id}")
        ->assertNoContent();

    $this->assertDatabaseMissing('tasks', ['id' => $task->id]);
});

it('validates task fields when creating', function (array $payload, string $field) {
    $user = User::factory()->create();
    $todoList = TodoList::factory()->for($user)->create();

    $this->postJson(
        "/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks",
        $payload,
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'missing title' => [[], 'title'],
    'blank title' => [['title' => '   '], 'title'],
    'non-string title' => [['title' => ['Задача']], 'title'],
    'title over 120 characters' => [['title' => str_repeat('a', 121)], 'title'],
    'non-string description' => [['title' => 'Задача', 'description' => []], 'description'],
    'description over 5000 characters' => [
        ['title' => 'Задача', 'description' => str_repeat('a', 5001)],
        'description',
    ],
    'invalid status' => [['title' => 'Задача', 'status' => 'closed'], 'status'],
    'invalid priority' => [['title' => 'Задача', 'priority' => 'urgent'], 'priority'],
    'invalid due date' => [['title' => 'Задача', 'due_at' => 'not-a-date'], 'due_at'],
    'due date without timezone' => [['title' => 'Задача', 'due_at' => '2030-08-10T12:00:00'], 'due_at'],
]);

it('validates task fields when updating', function (array $payload, string $field) {
    $user = User::factory()->create();
    $todoList = TodoList::factory()->for($user)->create();
    $task = Task::factory()->for($todoList)->create();

    $this->patchJson(
        "/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks/{$task->id}",
        $payload,
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'blank title' => [['title' => '   '], 'title'],
    'null title' => [['title' => null], 'title'],
    'non-string title' => [['title' => ['Задача']], 'title'],
    'title over 120 characters' => [['title' => str_repeat('a', 121)], 'title'],
    'non-string description' => [['description' => []], 'description'],
    'description over 5000 characters' => [['description' => str_repeat('a', 5001)], 'description'],
    'invalid status' => [['status' => 'closed'], 'status'],
    'invalid priority' => [['priority' => 'urgent'], 'priority'],
    'invalid due date' => [['due_at' => '2030-08-10'], 'due_at'],
    'due date without timezone' => [['due_at' => '2030-08-10T12:00:00'], 'due_at'],
]);

it('keeps blocked profiles tasks read-only', function () {
    $user = User::factory()->blocked()->create();
    $todoList = TodoList::factory()->for($user)->create();
    $task = Task::factory()->for($todoList)->create();

    $this->getJson("/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks")
        ->assertOk();

    $this->getJson("/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks/{$task->id}")
        ->assertOk();

    $this->postJson("/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks", [
        'title' => 'Новая задача',
    ])->assertForbidden();

    $this->patchJson("/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks/{$task->id}", [
        'title' => 'Новое название',
    ])->assertForbidden();

    $this->deleteJson("/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks/{$task->id}")
        ->assertForbidden();
});

it('keeps archived lists tasks read-only', function () {
    $user = User::factory()->create();
    $todoList = TodoList::factory()->for($user)->archived()->create();
    $task = Task::factory()->for($todoList)->create();

    $this->getJson("/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks")
        ->assertOk();

    $this->getJson("/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks/{$task->id}")
        ->assertOk();

    $this->postJson("/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks", [
        'title' => 'Новая задача',
    ])->assertForbidden();

    $this->patchJson("/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks/{$task->id}", [
        'title' => 'Новое название',
    ])->assertForbidden();

    $this->deleteJson("/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks/{$task->id}")
        ->assertForbidden();
});

it('does not resolve a task through another list', function (
    string $method,
    array $payload,
) {
    $user = User::factory()->create();
    $todoList = TodoList::factory()->for($user)->create();
    $otherList = TodoList::factory()->for($user)->create();
    $task = Task::factory()->for($otherList)->create();

    $this->json(
        $method,
        "/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks/{$task->id}",
        $payload,
    )->assertNotFound();
})->with([
    'show' => ['GET', []],
    'update' => ['PATCH', ['title' => 'Чужая задача']],
    'delete' => ['DELETE', []],
]);

it('does not resolve a todo list through another profile for task endpoints', function () {
    $user = User::factory()->create();
    $todoList = TodoList::factory()->create();

    $this->getJson("/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks")
        ->assertNotFound();
});

it('assigns profile tags when creating a task', function () {
    $user = User::factory()->create();
    $todoList = TodoList::factory()->for($user)->create();
    $tags = Tag::factory()->for($user)->count(2)->create();

    $response = $this->postJson(
        "/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks",
        [
            'title' => 'Задача с тегами',
            'tag_ids' => $tags->modelKeys(),
        ],
    )
        ->assertCreated()
        ->assertJsonCount(2, 'data.tags')
        ->assertJsonFragment(['id' => $tags[0]->id])
        ->assertJsonFragment(['id' => $tags[1]->id]);

    $taskId = $response->json('data.id');

    foreach ($tags as $tag) {
        $this->assertDatabaseHas('task_tag', [
            'task_id' => $taskId,
            'tag_id' => $tag->id,
        ]);
    }
});

it('replaces preserves and clears task tags according to tag_ids presence', function () {
    $user = User::factory()->create();
    $todoList = TodoList::factory()->for($user)->create();
    $task = Task::factory()->for($todoList)->create();
    $tags = Tag::factory()->for($user)->count(3)->create();
    $task->tags()->attach([$tags[0]->id, $tags[1]->id]);
    $url = "/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks/{$task->id}";

    $this->patchJson($url, [
        'title' => 'Название без изменения тегов',
    ])
        ->assertOk()
        ->assertJsonCount(2, 'data.tags');

    expect($task->tags()->pluck('tags.id')->all())
        ->toEqualCanonicalizing([$tags[0]->id, $tags[1]->id]);

    $this->patchJson($url, [
        'tag_ids' => [$tags[2]->id],
    ])
        ->assertOk()
        ->assertJsonCount(1, 'data.tags')
        ->assertJsonPath('data.tags.0.id', $tags[2]->id);

    expect($task->tags()->pluck('tags.id')->all())->toBe([$tags[2]->id]);

    $this->patchJson($url, ['tag_ids' => []])
        ->assertOk()
        ->assertJsonPath('data.tags', []);

    $task->tags()->attach($tags[0]);

    $this->patchJson($url, ['tag_ids' => null])
        ->assertOk()
        ->assertJsonPath('data.tags', []);
});

it('validates the tag_ids structure', function (mixed $tagIds, string $field) {
    $user = User::factory()->create();
    $todoList = TodoList::factory()->for($user)->create();

    $this->postJson(
        "/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks",
        [
            'title' => 'Задача',
            'tag_ids' => $tagIds,
        ],
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'non-array tag ids' => ['1,2', 'tag_ids'],
    'non-list tag ids' => [['first' => 1], 'tag_ids'],
    'non-integer tag id' => [['1'], 'tag_ids.0'],
    'duplicate tag ids' => [[1, 1], 'tag_ids.1'],
]);

it('rejects unknown and another profiles tags without changing the task', function () {
    $user = User::factory()->create();
    $todoList = TodoList::factory()->for($user)->create();
    $task = Task::factory()->for($todoList)->create(['title' => 'Исходная задача']);
    $existingTag = Tag::factory()->for($user)->create();
    $task->tags()->attach($existingTag);

    foreach ([999999, Tag::factory()->create()->id] as $invalidTagId) {
        $this->patchJson(
            "/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks/{$task->id}",
            [
                'title' => 'Не должно сохраниться',
                'tag_ids' => [$invalidTagId],
            ],
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors('tag_ids.0');

        expect($task->fresh()->title)->toBe('Исходная задача')
            ->and($task->tags()->pluck('tags.id')->all())->toBe([$existingTag->id]);
    }
});

it('paginates tasks and uses descending creation order by default', function () {
    $user = User::factory()->create();
    $todoList = TodoList::factory()->for($user)->create();
    $tasks = collect([
        Task::factory()->for($todoList)->create(['created_at' => now()->subDays(3)]),
        Task::factory()->for($todoList)->create(['created_at' => now()->subDays(2)]),
        Task::factory()->for($todoList)->create(['created_at' => now()->subDay()]),
        Task::factory()->for($todoList)->create(['created_at' => now()]),
    ]);

    $this->getJson(
        "/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks?per_page=2&page=2",
    )
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $tasks[1]->id)
        ->assertJsonPath('data.1.id', $tasks[0]->id)
        ->assertJsonPath('meta.current_page', 2)
        ->assertJsonPath('meta.per_page', 2)
        ->assertJsonPath('meta.total', 4);
});

it('searches task titles and descriptions without regard to case', function () {
    $user = User::factory()->create();
    $todoList = TodoList::factory()->for($user)->create();
    $titleMatch = Task::factory()->for($todoList)->create([
        'title' => 'Prepare REPORT',
        'description' => null,
    ]);
    $descriptionMatch = Task::factory()->for($todoList)->create([
        'title' => 'Send email',
        'description' => 'Attach the Report document',
    ]);
    Task::factory()->for($todoList)->create([
        'title' => 'Buy groceries',
        'description' => 'Milk and bread',
    ]);

    $this->getJson(
        "/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks?search=report",
    )
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonFragment(['id' => $titleMatch->id])
        ->assertJsonFragment(['id' => $descriptionMatch->id]);
});

it('searches cyrillic text without regard to case', function () {
    $user = User::factory()->create();
    $todoList = TodoList::factory()->for($user)->create();
    $match = Task::factory()->for($todoList)->create(['title' => 'Сделать отчёт']);
    Task::factory()->for($todoList)->create(['title' => 'Купить хлеб']);

    $this->getJson("/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks?search=".urlencode('ОТЧЁТ'))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $match->id);
});

it('filters tasks by status and priority', function () {
    $user = User::factory()->create();
    $todoList = TodoList::factory()->for($user)->create();
    $matchingTask = Task::factory()->for($todoList)->create([
        'status' => TaskStatus::InProgress,
        'priority' => TaskPriority::High,
    ]);
    Task::factory()->for($todoList)->create([
        'status' => TaskStatus::Todo,
        'priority' => TaskPriority::High,
    ]);
    Task::factory()->for($todoList)->create([
        'status' => TaskStatus::InProgress,
        'priority' => TaskPriority::Low,
    ]);

    $this->getJson(
        "/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks"
        .'?status=in_progress&priority=high',
    )
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $matchingTask->id);
});

it('filters tasks by a profile tag', function () {
    $user = User::factory()->create();
    $todoList = TodoList::factory()->for($user)->create();
    $tag = Tag::factory()->for($user)->create();
    $matchingTask = Task::factory()->for($todoList)->create();
    $matchingTask->tags()->attach($tag);
    Task::factory()->for($todoList)->create();

    $this->getJson(
        "/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks?tag_id={$tag->id}",
    )
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $matchingTask->id);
});

it('counts today and upcoming in the client timezone', function () {
    // Сейчас 24.11 12:00 UTC — в Москве 24.11 15:00.
    $this->travelTo('2026-11-24 12:00:00');

    $user = User::factory()->create();
    $todoList = TodoList::factory()->for($user)->create();
    $past = Task::factory()->for($todoList)->create(['due_at' => '2026-11-24 11:00:00']);
    $soon = Task::factory()->for($todoList)->create(['due_at' => '2026-11-24 13:00:00']);
    // 24.11 23:00 UTC — в Москве уже 25.11 02:00, то есть завтра.
    $call = Task::factory()->for($todoList)->create(['due_at' => '2026-11-24 23:00:00']);
    $base = "/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks";

    $ids = fn (string $query): array => $this->getJson("{$base}?{$query}")->assertOk()->json('data.*.id');

    expect($ids('due=today'))->toEqualCanonicalizing([$past->id, $soon->id, $call->id])
        ->and($ids('due=upcoming'))->toBe([])
        ->and($ids('due=today&tz=UTC'))->toEqualCanonicalizing([$past->id, $soon->id, $call->id])
        ->and($ids('due=today&tz=Europe/Moscow'))->toEqualCanonicalizing([$past->id, $soon->id])
        ->and($ids('due=upcoming&tz=Europe/Moscow'))->toBe([$call->id])
        ->and($ids('due=overdue&tz=Europe/Moscow'))->toBe([$past->id]);
});

it('rejects an unknown timezone', function (string $timezone) {
    $user = User::factory()->create();
    $todoList = TodoList::factory()->for($user)->create();

    $this->getJson("/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks?due=today&tz=".urlencode($timezone))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('tz', 'errors');
})->with(['Mars/Olympus', 'europe/moscow', 'MSK', '+03:00']);

it('filters tasks by due date category', function () {
    $this->travelTo('2026-08-05 12:00:00');

    $user = User::factory()->create();
    $todoList = TodoList::factory()->for($user)->create();
    $overdueTask = Task::factory()->for($todoList)->create([
        'status' => TaskStatus::Todo,
        'due_at' => now()->subHour(),
    ]);
    $completedTodayTask = Task::factory()->for($todoList)->done()->create([
        'due_at' => now()->subHour(),
    ]);
    $todayTask = Task::factory()->for($todoList)->create([
        'due_at' => now()->addHour(),
    ]);
    $upcomingTask = Task::factory()->for($todoList)->create([
        'due_at' => now()->addDay(),
    ]);
    $withoutDueDate = Task::factory()->for($todoList)->create([
        'due_at' => null,
    ]);
    $url = "/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks";

    $this->getJson("{$url}?due=overdue")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $overdueTask->id);

    $this->getJson("{$url}?due=today")
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonFragment(['id' => $overdueTask->id])
        ->assertJsonFragment(['id' => $completedTodayTask->id])
        ->assertJsonFragment(['id' => $todayTask->id]);

    $this->getJson("{$url}?due=upcoming")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $upcomingTask->id);

    $this->getJson("{$url}?due=none")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $withoutDueDate->id);
});

it('sorts due dates with null values last in either direction', function (
    string $direction,
    array $expectedIndexes,
) {
    $user = User::factory()->create();
    $todoList = TodoList::factory()->for($user)->create();
    $tasks = collect([
        Task::factory()->for($todoList)->create(['due_at' => now()->addDay()]),
        Task::factory()->for($todoList)->create(['due_at' => now()->addDays(2)]),
        Task::factory()->for($todoList)->create(['due_at' => null]),
    ]);

    $response = $this->getJson(
        "/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks"
        ."?sort=due_at&direction={$direction}",
    )->assertOk();

    foreach ($expectedIndexes as $position => $taskIndex) {
        $response->assertJsonPath("data.{$position}.id", $tasks[$taskIndex]->id);
    }
})->with([
    'ascending' => ['asc', [0, 1, 2]],
    'descending' => ['desc', [1, 0, 2]],
]);

it('sorts priorities in domain order', function (
    string $direction,
    array $expectedIndexes,
) {
    $user = User::factory()->create();
    $todoList = TodoList::factory()->for($user)->create();
    $tasks = collect([
        Task::factory()->for($todoList)->create(['priority' => TaskPriority::Low]),
        Task::factory()->for($todoList)->create(['priority' => TaskPriority::Medium]),
        Task::factory()->for($todoList)->create(['priority' => TaskPriority::High]),
    ]);

    $response = $this->getJson(
        "/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks"
        ."?sort=priority&direction={$direction}",
    )->assertOk();

    foreach ($expectedIndexes as $position => $taskIndex) {
        $response->assertJsonPath("data.{$position}.id", $tasks[$taskIndex]->id);
    }
})->with([
    'ascending' => ['asc', [0, 1, 2]],
    'descending' => ['desc', [2, 1, 0]],
]);

it('validates task list query parameters', function (string $query, string $field) {
    $user = User::factory()->create();
    $todoList = TodoList::factory()->for($user)->create();

    $this->getJson(
        "/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks?{$query}",
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'search is not a string' => ['search[]=term', 'search'],
    'search is too long' => ['search='.str_repeat('a', 121), 'search'],
    'unknown status' => ['status=closed', 'status'],
    'unknown priority' => ['priority=urgent', 'priority'],
    'tag is not an integer' => ['tag_id=tag', 'tag_id'],
    'tag does not exist' => ['tag_id=999999', 'tag_id'],
    'unknown due category' => ['due=week', 'due'],
    'unknown sort' => ['sort=title', 'sort'],
    'unknown direction' => ['direction=sideways', 'direction'],
    'per page is too small' => ['per_page=0', 'per_page'],
    'per page is too large' => ['per_page=101', 'per_page'],
    'page is too small' => ['page=0', 'page'],
]);

it('rejects a tag filter owned by another profile', function () {
    $user = User::factory()->create();
    $todoList = TodoList::factory()->for($user)->create();
    $foreignTag = Tag::factory()->create();

    $this->getJson(
        "/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks?tag_id={$foreignTag->id}",
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('tag_id');
});

it('rejects invalid tags when creating without persisting the task', function () {
    $user = User::factory()->create();
    $todoList = TodoList::factory()->for($user)->create();
    $foreignTag = Tag::factory()->create();
    $url = "/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks";

    foreach ([999999, $foreignTag->id] as $invalidTagId) {
        $this->postJson($url, [
            'title' => 'Не должна сохраниться',
            'tag_ids' => [$invalidTagId],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('tag_ids.0');
    }

    $this->assertDatabaseMissing('tasks', [
        'todo_list_id' => $todoList->id,
        'title' => 'Не должна сохраниться',
    ]);
});

it('does not mutate tasks through another profiles todo list', function (
    string $method,
    array $payload,
) {
    $user = User::factory()->create();
    $foreignList = TodoList::factory()->create();
    $foreignTask = Task::factory()->for($foreignList)->create();
    $suffix = $method === 'POST' ? '' : "/{$foreignTask->id}";

    $this->json(
        $method,
        "/api/users/{$user->id}/todo-lists/{$foreignList->id}/tasks{$suffix}",
        $payload,
    )->assertNotFound();

    expect($foreignTask->fresh())->not->toBeNull()
        ->and($foreignList->tasks()->count())->toBe(1);
})->with([
    'create' => ['POST', ['title' => 'Чужая задача']],
    'update' => ['PATCH', ['title' => 'Изменение']],
    'delete' => ['DELETE', []],
]);

it('deletes task tag assignments with the task', function () {
    $user = User::factory()->create();
    $todoList = TodoList::factory()->for($user)->create();
    $task = Task::factory()->for($todoList)->create();
    $tag = Tag::factory()->for($user)->create();
    $task->tags()->attach($tag);

    $this->deleteJson(
        "/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks/{$task->id}",
    )->assertNoContent();

    $this->assertDatabaseMissing('tasks', ['id' => $task->id]);
    $this->assertDatabaseMissing('task_tag', [
        'task_id' => $task->id,
        'tag_id' => $tag->id,
    ]);
});

it('clears a due date and ignores fields outside the update contract', function () {
    $user = User::factory()->create();
    $todoList = TodoList::factory()->for($user)->create();
    $otherList = TodoList::factory()->for($user)->create();
    $task = Task::factory()->for($todoList)->create([
        'status' => TaskStatus::Todo,
        'due_at' => now()->addDay(),
        'completed_at' => null,
    ]);

    $this->patchJson(
        "/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks/{$task->id}",
        [
            'due_at' => null,
            'todo_list_id' => $otherList->id,
            'completed_at' => now()->toISOString(),
        ],
    )
        ->assertOk()
        ->assertJsonPath('data.todo_list_id', $todoList->id)
        ->assertJsonPath('data.due_at', null)
        ->assertJsonPath('data.completed_at', null);

    $this->assertDatabaseHas('tasks', [
        'id' => $task->id,
        'todo_list_id' => $todoList->id,
        'due_at' => null,
        'completed_at' => null,
    ]);
});

it('validates the tag_ids structure when updating', function (mixed $tagIds, string $field) {
    $user = User::factory()->create();
    $todoList = TodoList::factory()->for($user)->create();
    $task = Task::factory()->for($todoList)->create();

    $this->patchJson(
        "/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks/{$task->id}",
        ['tag_ids' => $tagIds],
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'non-array tag ids' => ['1,2', 'tag_ids'],
    'non-list tag ids' => [['first' => 1], 'tag_ids'],
    'non-integer tag id' => [['1'], 'tag_ids.0'],
    'duplicate tag ids' => [[1, 1], 'tag_ids.1'],
]);

it('uses twenty tasks per page by default', function () {
    $user = User::factory()->create();
    $todoList = TodoList::factory()->for($user)->create();
    Task::factory()->for($todoList)->count(21)->create();

    $this->getJson("/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks")
        ->assertOk()
        ->assertJsonCount(20, 'data')
        ->assertJsonPath('meta.per_page', 20)
        ->assertJsonPath('meta.total', 21)
        ->assertJsonPath('meta.last_page', 2);
});

it('applies status and priority filters independently', function () {
    $user = User::factory()->create();
    $todoList = TodoList::factory()->for($user)->create();
    $todoHigh = Task::factory()->for($todoList)->create([
        'status' => TaskStatus::Todo,
        'priority' => TaskPriority::High,
    ]);
    $todoLow = Task::factory()->for($todoList)->create([
        'status' => TaskStatus::Todo,
        'priority' => TaskPriority::Low,
    ]);
    $doneHigh = Task::factory()->for($todoList)->done()->create([
        'priority' => TaskPriority::High,
    ]);
    $url = "/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks";

    $this->getJson("{$url}?status=todo")
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonFragment(['id' => $todoHigh->id])
        ->assertJsonFragment(['id' => $todoLow->id]);

    $this->getJson("{$url}?priority=high")
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonFragment(['id' => $todoHigh->id])
        ->assertJsonFragment(['id' => $doneHigh->id]);
});

it('uses id as the creation sort tiebreaker', function (
    string $direction,
    array $expectedIndexes,
) {
    $user = User::factory()->create();
    $todoList = TodoList::factory()->for($user)->create();
    $createdAt = now()->subDay();
    $tasks = Task::factory()->for($todoList)->count(3)->create([
        'created_at' => $createdAt,
        'updated_at' => $createdAt,
    ]);

    $response = $this->getJson(
        "/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks"
        ."?sort=created_at&direction={$direction}",
    )->assertOk();

    foreach ($expectedIndexes as $position => $taskIndex) {
        $response->assertJsonPath("data.{$position}.id", $tasks[$taskIndex]->id);
    }
})->with([
    'ascending' => ['asc', [0, 1, 2]],
    'descending' => ['desc', [2, 1, 0]],
]);

it('returns not found for unknown nested task ids', function () {
    $user = User::factory()->create();
    $todoList = TodoList::factory()->for($user)->create();

    $this->getJson("/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks/999999")
        ->assertNotFound();
});

it('returns an empty paginated collection for a list without tasks', function () {
    $user = User::factory()->create();
    $todoList = TodoList::factory()->for($user)->create();

    $this->getJson("/api/users/{$user->id}/todo-lists/{$todoList->id}/tasks")
        ->assertOk()
        ->assertJsonPath('data', [])
        ->assertJsonPath('meta.total', 0);
});
