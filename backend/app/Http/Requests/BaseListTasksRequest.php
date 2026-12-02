<?php

namespace App\Http\Requests;

use App\Enums\DueFilter;
use App\Enums\SortDirection;
use App\Enums\TaskPriority;
use App\Enums\TaskSort;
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
            'due' => ['sometimes', 'required', Rule::enum(DueFilter::class)],
            'tz' => ['sometimes', 'required', 'timezone:all'],
            'sort' => ['sometimes', 'required', Rule::enum(TaskSort::class)],
            'direction' => ['sometimes', 'required', Rule::enum(SortDirection::class)],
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

    public function due(): ?DueFilter
    {
        $due = $this->validated('due');

        return is_string($due) ? DueFilter::from($due) : null;
    }

    public function timezone(): DateTimeZone
    {
        $timezone = $this->validated('tz');

        return new DateTimeZone(is_string($timezone) ? $timezone : 'UTC');
    }

    public function sort(): TaskSort
    {
        $sort = $this->validated('sort');

        return is_string($sort) ? TaskSort::from($sort) : TaskSort::CreatedAt;
    }

    public function direction(): SortDirection
    {
        $direction = $this->validated('direction');

        return is_string($direction) ? SortDirection::from($direction) : SortDirection::Desc;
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
