<?php

namespace App\Enums;

use App\Enums\Concerns\ComparesCases;

/** Направление сортировки (параметр direction). */
enum SortDirection: string
{
    use ComparesCases;

    case Asc = 'asc';
    case Desc = 'desc';
}
