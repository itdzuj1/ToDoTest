<?php

namespace App\Enums;

use App\Enums\Concerns\ComparesCases;

/** Какие списки показывать (параметр filter у списков профиля). */
enum TodoListFilter: string
{
    use ComparesCases;

    case Active = 'active';
    case Archived = 'archived';
    case All = 'all';
}
