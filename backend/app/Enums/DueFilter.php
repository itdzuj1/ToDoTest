<?php

namespace App\Enums;

use App\Enums\Concerns\ComparesCases;

/** Категория срока в фильтре списка задач (параметр due). */
enum DueFilter: string
{
    use ComparesCases;

    case Overdue = 'overdue';
    case Today = 'today';
    case Upcoming = 'upcoming';
    case None = 'none';
}
