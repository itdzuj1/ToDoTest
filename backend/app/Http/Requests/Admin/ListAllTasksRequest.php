<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\BaseListTasksRequest;
use App\Models\Admin;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

final class ListAllTasksRequest extends BaseListTasksRequest
{
    public function authorize(): bool
    {
        return $this->user('admin') instanceof Admin;
    }

    /**
     * @return array<string, list<ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'user_id' => ['sometimes', 'required', 'integer', Rule::exists(User::class, 'id')],
            'list_archived' => ['sometimes', 'required', 'boolean'],
        ];
    }

    public function userId(): ?int
    {
        $userId = $this->validated('user_id');

        return is_int($userId) || is_string($userId) ? (int) $userId : null;
    }

    public function listArchived(): ?bool
    {
        if (! array_key_exists('list_archived', $this->validated())) {
            return null;
        }

        return (bool) $this->validated('list_archived');
    }

    /**
     * Если передан user_id — только теги этого профиля, иначе тег любого профиля.
     * Читается сырой ввод: правила собираются до проверки user_id.
     */
    protected function tagOwnerId(): ?int
    {
        $userId = $this->input('user_id');

        return is_int($userId) || (is_string($userId) && $userId !== '') ? (int) $userId : null;
    }

    protected function prepareForValidation(): void
    {
        // В query-строке булево значение приходит текстом, а правило `boolean` не принимает "true"/"false".
        $listArchived = match ($this->input('list_archived')) {
            'true' => true,
            'false' => false,
            default => null,
        };

        if ($listArchived !== null) {
            $this->merge(['list_archived' => $listArchived]);
        }
    }
}
