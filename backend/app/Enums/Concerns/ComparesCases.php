<?php

namespace App\Enums\Concerns;

/**
 * Сравнение значений enum методами вместо === и in_array (правило проекта).
 * self внутри трейта — это enum, который его подключил: TaskStatus::is() принимает только TaskStatus.
 */
trait ComparesCases
{
    public function is(self $case): bool
    {
        return $this === $case;
    }

    public function isNot(self $case): bool
    {
        return ! $this->is($case);
    }

    /**
     * @param  array<self>  $cases
     */
    public function inArray(array $cases): bool
    {
        return in_array($this, $cases, true);
    }
}
