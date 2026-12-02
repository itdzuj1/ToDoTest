<?php

namespace App\Policies\Concerns;

use App\Models\Admin;
use App\Models\User;

/**
 * Общая предварительная проверка доменных политик: админ может всё, заблокированный профиль — только смотреть.
 * Laravel вызывает before() раньше обычного метода политики: true и false решают сразу,
 * null передаёт решение обычному методу (например, «чья это задача»).
 */
trait HandlesAdminAndBlockedUsers
{
    public function before(User|Admin $actor, string $ability): ?bool
    {
        if ($actor instanceof Admin) {
            return true;
        }

        if ($actor->isBlocked() && ! in_array($ability, ['viewAny', 'view'], true)) {
            return false;
        }

        return null;
    }
}
