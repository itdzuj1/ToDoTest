<?php

namespace App\Enums;

use App\Enums\Concerns\ComparesCases;

enum TaskPriority: string
{
    use ComparesCases;

    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';
}
