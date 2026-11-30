<?php

namespace App\Support;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use DateTimeZone;

/**
 * Фильтры и сортировка списка задач, общие для публичного и админских эндпоинтов.
 * Собирается в FormRequest из проверенных параметров и передаётся в скоуп Task::filterAndSort().
 */
final readonly class TaskListParams
{
    public function __construct(
        public ?string $search,
        public ?TaskStatus $status,
        public ?TaskPriority $priority,
        public ?int $tagId,
        public ?string $due,
        public DateTimeZone $timezone,
        public string $sort,
        public string $direction,
    ) {}
}
