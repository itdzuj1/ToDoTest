<?php

use App\Models\Task;
use App\Models\TodoList;
use App\Models\User;
use Illuminate\Support\Facades\DB;

it('lists active and blocked profiles in normalized name order', function () {
    $secondUser = User::factory()->create([
        'name' => 'Beta',
        'normalized_name' => 'beta',
    ]);
    $firstUser = User::factory()->create([
        'name' => 'Alpha',
        'normalized_name' => 'alpha',
    ]);
    $blockedUser = User::factory()->blocked()->create([
        'name' => 'Blocked',
        'normalized_name' => 'blocked',
    ]);
    $list = TodoList::factory()->for($firstUser)->create();
    Task::factory()->for($list)->count(2)->create();

    $this->getJson('/api/users')
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('data.*.id', [$firstUser->id, $secondUser->id, $blockedUser->id])
        ->assertJsonPath('data.*.is_blocked', [false, false, true])
        ->assertJsonPath('data.0.todo_lists_count', 1)
        ->assertJsonPath('data.0.tasks_count', 2)
        ->assertJsonPath('data.1.todo_lists_count', 0)
        ->assertJsonPath('data.1.tasks_count', 0)
        ->assertJsonMissingPath('data.0.todo_lists');
});

it('returns a blocked profile by its id', function () {
    $user = User::factory()->blocked()->create();

    $this->getJson("/api/users/{$user->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $user->id)
        ->assertJsonPath('data.is_blocked', true)
        ->assertJsonPath('data.todo_lists_count', 0)
        ->assertJsonPath('data.tasks_count', 0)
        ->assertJsonMissingPath('data.todo_lists');
});

it('creates and normalizes a demo profile', function () {
    $this->postJson('/api/users', [
        'name' => '  Анна   Смирнова  ',
        'normalized_name' => 'injected',
        'blocked_at' => now()->toISOString(),
    ])
        ->assertCreated()
        ->assertJsonPath('data.name', 'Анна Смирнова')
        ->assertJsonPath('data.is_blocked', false)
        ->assertJsonPath('data.todo_lists_count', 0)
        ->assertJsonPath('data.tasks_count', 0);

    $this->assertDatabaseHas('users', [
        'name' => 'Анна Смирнова',
        'normalized_name' => 'анна смирнова',
        'blocked_at' => null,
    ]);
});

it('rejects a duplicate profile name without regard to case or spacing', function () {
    User::factory()->create([
        'name' => 'Анна Смирнова',
        'normalized_name' => 'анна смирнова',
    ]);

    $this->postJson('/api/users', [
        'name' => '  АННА   СМИРНОВА ',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('name');

    expect(User::query()->count())->toBe(1);
});

it('validates a demo profile name', function (array $payload) {
    $this->postJson('/api/users', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('name');
})->with([
    'missing name' => [[]],
    'blank name' => [['name' => '   ']],
    'non-string name' => [['name' => ['Анна']]],
    'name over 80 characters' => [['name' => str_repeat('a', 81)]],
]);

it('returns not found for an unknown profile id', function () {
    $this->getJson('/api/users/999999')
        ->assertNotFound();
});

it('turns a unique violation from a concurrent request into a validation error', function () {
    // Гонка: профиль с тем же именем появляется между проверкой в StoreUserRequest и вставкой.
    // void, а не стрелочная функция: false из creating отменил бы вставку.
    User::creating(function (): void {
        DB::table('users')->insert([
            'name' => 'Анна Смирнова',
            'normalized_name' => 'анна смирнова',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    });

    $this->postJson('/api/users', ['name' => 'Анна Смирнова'])
        ->assertUnprocessable()
        ->assertExactJson(['errors' => ['name' => ['A profile with this name already exists.']]]);
});
