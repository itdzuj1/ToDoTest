<?php

namespace App\Enums;

use App\Enums\Concerns\ComparesCases;

/** Какие профили показывать в админке (параметр filter). */
enum UserFilter: string
{
    use ComparesCases;

    case Active = 'active';
    case Blocked = 'blocked';
    case All = 'all';
}
