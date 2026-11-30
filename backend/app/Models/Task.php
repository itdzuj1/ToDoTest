<?php

namespace App\Models;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Support\TaskListParams;
use Carbon\CarbonImmutable;
use Database\Factories\TaskFactory;
use DateTimeZone;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use InvalidArgumentException;

/**
 * @property TaskStatus $status
 * @property TaskPriority $priority
 * @property CarbonImmutable|null $due_at
 * @property CarbonImmutable|null $completed_at
 */
#[Fillable(['todo_list_id', 'title', 'description', 'priority', 'due_at'])]
final class Task extends Model
{
    /** @use HasFactory<TaskFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<TodoList, $this>
     */
    public function todoList(): BelongsTo
    {
        return $this->belongsTo(TodoList::class);
    }

    /**
     * @return BelongsToMany<Tag, $this>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'task_tag');
    }

    public function changeStatus(TaskStatus $status): void
    {
        $this->forceFill([
            'status' => $status,
            'completed_at' => $status->is(TaskStatus::Done) ? ($this->completed_at ?? now()) : null,
        ])->saveOrFail();
    }

    /**
     * Правило «просрочена» для одной загруженной задачи. То же правило для выборок — скоуп overdue().
     */
    public function isOverdue(): bool
    {
        return $this->due_at !== null
            && $this->due_at->isPast()
            && $this->status->isNot(TaskStatus::Done);
    }

    /**
     * Фильтры и сортировка списка задач: одна реализация для публичного и админских эндпоинтов.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function filterAndSort(Builder $query, TaskListParams $params): void
    {
        $query
            ->when($params->search, fn (Builder $query, string $search) => $query->search($search))
            ->when($params->status, fn (Builder $query, TaskStatus $status) => $query->where('status', $status))
            ->when($params->priority, fn (Builder $query, TaskPriority $priority) => $query->where('priority', $priority))
            ->when($params->tagId, fn (Builder $query, int $tagId) => $query->whereRelation('tags', 'tags.id', $tagId))
            ->when($params->due, fn (Builder $query, string $due) => $query->dueCategory($due, $params->timezone))
            ->orderForList($params->sort, $params->direction);
    }

    /**
     * Поиск по названию и описанию. Скобки обязательны: без них OR вышел бы за пределы
     * остальных условий, например за пределы выбранного списка задач.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function search(Builder $query, string $term): void
    {
        $query->where(fn (Builder $query) => $query
            ->whereLike('title', "%{$term}%")
            ->orWhereLike('description', "%{$term}%"));
    }

    /**
     * Правило «просрочена» для выборок. То же правило для одной задачи — isOverdue().
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function overdue(Builder $query): void
    {
        $query
            ->whereNotNull('due_at')
            ->where('due_at', '<', now())
            ->where('status', '!=', TaskStatus::Done);
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function dueCategory(Builder $query, string $due, DateTimeZone $timezone): void
    {
        // Границы дня считаются в поясе клиента, а в запрос передаются в UTC:
        // query builder пишет дату без пояса, и Postgres читает её в поясе сессии (UTC).
        $clientNow = now($timezone);

        match ($due) {
            'overdue' => $query->overdue(),
            'today' => $query->whereBetween('due_at', [
                $clientNow->copy()->startOfDay()->utc(),
                $clientNow->copy()->endOfDay()->utc(),
            ]),
            'upcoming' => $query->where('due_at', '>', $clientNow->copy()->endOfDay()->utc()),
            'none' => $query->whereNull('due_at'),
            default => throw new InvalidArgumentException("Unknown due category [{$due}]."),
        };
    }

    /**
     * Без срока — всегда в конце; приоритет — в доменном порядке high → medium → low,
     * а не по алфавиту. Последний ключ — id: порядок стабилен при одинаковых значениях.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function orderForList(Builder $query, string $sort, string $direction): void
    {
        match ($sort) {
            'due_at' => $query
                ->orderByRaw('CASE WHEN due_at IS NULL THEN 1 ELSE 0 END ASC')
                ->orderBy('due_at', $direction),
            'priority' => $query->orderByRaw($direction === 'asc'
                ? "CASE priority WHEN 'low' THEN 1 WHEN 'medium' THEN 2 WHEN 'high' THEN 3 ELSE 4 END ASC"
                : "CASE priority WHEN 'low' THEN 1 WHEN 'medium' THEN 2 WHEN 'high' THEN 3 ELSE 0 END DESC"),
            'created_at' => $query->orderBy('created_at', $direction),
            default => throw new InvalidArgumentException("Unknown task sort [{$sort}]."),
        };

        $query->orderBy('id', $direction);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => TaskStatus::class,
            'priority' => TaskPriority::class,
            'due_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
        ];
    }
}
