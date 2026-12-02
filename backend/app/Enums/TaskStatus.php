<?php

namespace App\Enums;

use App\Enums\Concerns\ComparesCases;

enum TaskStatus: string
{
    use ComparesCases;

    case Todo = 'todo';
    case InProgress = 'in_progress';
    case Done = 'done';
}
