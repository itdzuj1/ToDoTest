<?php

namespace App\Enums;

use App\Enums\Concerns\ComparesCases;

/** Поле сортировки списка задач (параметр sort). */
enum TaskSort: string
{
    use ComparesCases;

    case CreatedAt = 'created_at';
    case DueAt = 'due_at';
    case Priority = 'priority';
}
