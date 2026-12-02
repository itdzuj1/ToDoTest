<?php

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;

it('compares a case with is() and isNot()', function () {
    expect(TaskStatus::Done->is(TaskStatus::Done))->toBeTrue()
        ->and(TaskStatus::Done->is(TaskStatus::Todo))->toBeFalse()
        ->and(TaskStatus::Done->isNot(TaskStatus::Todo))->toBeTrue()
        ->and(TaskStatus::Done->isNot(TaskStatus::Done))->toBeFalse()
        ->and(TaskPriority::High->is(TaskPriority::High))->toBeTrue()
        ->and(TaskPriority::High->isNot(TaskPriority::Low))->toBeTrue();
});

it('finds a case in a list with inArray()', function () {
    expect(TaskStatus::InProgress->inArray([TaskStatus::Todo, TaskStatus::InProgress]))->toBeTrue()
        ->and(TaskStatus::Done->inArray([TaskStatus::Todo, TaskStatus::InProgress]))->toBeFalse()
        ->and(TaskPriority::Low->inArray([]))->toBeFalse();
});

it('does not treat a case and its backing value as equal', function () {
    expect(TaskStatus::Done->inArray(['done']))->toBeFalse();
});

it('rejects a case of another enum at the type level', function () {
    expect(fn () => TaskStatus::Done->is(TaskPriority::High))->toThrow(TypeError::class);
});
