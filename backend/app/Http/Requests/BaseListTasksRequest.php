<?php

namespace App\Http\Requests;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Tag;
use App\Support\TaskListParams;
use DateTimeZone;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Общая часть запросов списка задач: фильтры, сортировка, пагинация и сборка TaskListParams.
 * Наследник решает, кто имеет право (authorize()) и теги какого профиля допустимы в tag_id (tagOwnerId()).
 */
abstract class BaseListTasksRequest extends FormRequest
{
    /**
     * @return array<string, list<ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'search' => ['sometimes', 'nullable', 'string', 'max:120'],
            'status' => ['sometimes', 'required', Rule::enum(TaskStatus::class)],
            'priority' => ['sometimes', 'required', Rule::enum(TaskPriority::class)],
            'tag_id' => [
                'sometimes',
                'required',
                'integer',
                // Сравнение с null, а не просто when($id): id 0 тоже должен ограничивать выборку.
                Rule::exists(Tag::class, 'id')->where(
                    fn (Builder $query) => $query->when(
                        $this->tagOwnerId() !== null,
                        fn (Builder $query) => $query->where('user_id', $this->tagOwnerId()),
                    ),
                ),
            ],
            'due' => ['sometimes', 'required', Rule::in(['overdue', 'today', 'upcoming', 'none'])],
            'tz' => ['sometimes', 'required', 'timezone:all'],
            'sort' => ['sometimes', 'required', Rule::in(['created_at', 'due_at', 'priority'])],
            'direction' => ['sometimes', 'required', Rule::in(['asc', 'desc'])],
            'per_page' => ['sometimes', 'required', 'integer', 'between:1,100'],
            'page' => ['sometimes', 'required', 'integer', 'min:1'],
        ];
    }

    public function listParams(): TaskListParams
    {
        return new TaskListParams(
            search: $this->search(),
            status: $this->status(),
            priority: $this->priority(),
            tagId: $this->tagId(),
            due: $this->due(),
            timezone: $this->timezone(),
            sort: $this->sort(),
            direction: $this->direction(),
        );
    }

    public function search(): ?string
    {
        $search = $this->validated('search');

        return is_string($search) && $search !== '' ? $search : null;
    }

    public function status(): ?TaskStatus
    {
        $status = $this->validated('status');

        return is_string($status) ? TaskStatus::from($status) : null;
    }

    public function priority(): ?TaskPriority
    {
        $priority = $this->validated('priority');

        return is_string($priority) ? TaskPriority::from($priority) : null;
    }

    public function tagId(): ?int
    {
        $tagId = $this->validated('tag_id');

        return is_int($tagId) || is_string($tagId) ? (int) $tagId : null;
    }

    public function due(): ?string
    {
        $due = $this->validated('due');

        return is_string($due) ? $due : null;
    }

    public function timezone(): DateTimeZone
    {
        $timezone = $this->validated('tz');

        return new DateTimeZone(is_string($timezone) ? $timezone : 'UTC');
    }

    public function sort(): string
    {
        $sort = $this->validated('sort');

        return is_string($sort) ? $sort : 'created_at';
    }

    public function direction(): string
    {
        $direction = $this->validated('direction');

        return is_string($direction) ? $direction : 'desc';
    }

    public function perPage(): int
    {
        $perPage = $this->validated('per_page');

        return is_int($perPage) || is_string($perPage) ? (int) $perPage : 20;
    }

    /**
     * Профиль, чьи теги допустимы в tag_id; null — тег любого профиля.
     */
    abstract protected function tagOwnerId(): ?int;
}
