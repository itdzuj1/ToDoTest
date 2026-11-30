<?php

namespace Database\Seeders;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Tag;
use App\Models\TodoList;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class DemoSeeder extends Seeder
{
    public function run(): void
    {
        // У задач нет естественного уникального ключа, поэтому повторный запуск создал бы дубли.
        if (User::query()->exists()) {
            $this->command->warn('Demo data skipped: profiles already exist. Run "make fresh" to rebuild the database.');

            return;
        }

        DB::transaction(function (): void {
            $this->seedAnna();
            $this->seedPetr();
            $this->seedBlockedOlga();
        });
    }

    private function seedAnna(): void
    {
        $now = CarbonImmutable::now();
        $anna = $this->profile('Анна Смирнова');

        $work = $anna->todoLists()->create(['title' => 'Работа и учёба']);
        $personal = $anna->todoLists()->create(['title' => 'Личные дела']);

        $urgent = $this->tag($anna, 'Срочно');
        $job = $this->tag($anna, 'Работа');

        $this->task($work, 'Сделать отчёт', dueAt: $now->addDays(3)->setTime(9, 0), tags: [$job]);
        $this->task(
            $work,
            'Подготовить презентацию',
            TaskStatus::InProgress,
            TaskPriority::High,
            dueAt: $now->addDays(2)->setTime(15, 0),
            tags: [$urgent, $job],
        );
        $this->task($work, 'Отправить счёт', priority: TaskPriority::Low, dueAt: $now->subDays(2)->setTime(12, 0), tags: [$urgent]);
        // 23:00 UTC — в Москве уже следующий день: пример для фильтра «сегодня».
        $this->task($work, 'Созвон с командой', dueAt: $now->setTime(23, 0), tags: [$job]);
        $this->task($work, 'Купить подарок', TaskStatus::Done, dueAt: $now->subDay()->setTime(18, 0));
        $this->task(
            $work,
            'Прочитать статью',
            priority: TaskPriority::Low,
            description: 'Разобрать статью про очереди в Laravel.',
        );

        $this->task($personal, 'Старая идея');
        $personal->archive();
    }

    private function seedPetr(): void
    {
        $petr = $this->profile('Пётр Иванов');
        $dacha = $petr->todoLists()->create(['title' => 'Дача']);

        $urgent = $this->tag($petr, 'Срочно');
        $shop = $this->tag($petr, 'Магазин');

        $this->task($dacha, 'Купить хлеб', tags: [$shop]);
        $this->task(
            $dacha,
            'Полить помидоры',
            TaskStatus::InProgress,
            TaskPriority::High,
            dueAt: CarbonImmutable::now()->addDay()->setTime(8, 0),
            tags: [$urgent],
        );
    }

    private function seedBlockedOlga(): void
    {
        $olga = $this->profile('Ольга Кузнецова');
        $shopping = $olga->todoLists()->create(['title' => 'Покупки']);

        $this->task($shopping, 'Купить молоко');
        $olga->block();
    }

    private function profile(string $name): User
    {
        return User::query()->create([
            'name' => $name,
            'normalized_name' => Str::lower($name),
        ]);
    }

    private function tag(User $user, string $name): Tag
    {
        return $user->tags()->create([
            'name' => $name,
            'normalized_name' => Str::lower($name),
        ]);
    }

    /**
     * @param  list<Tag>  $tags
     */
    private function task(
        TodoList $todoList,
        string $title,
        TaskStatus $status = TaskStatus::Todo,
        TaskPriority $priority = TaskPriority::Medium,
        ?CarbonImmutable $dueAt = null,
        ?string $description = null,
        array $tags = [],
    ): void {
        $task = $todoList->tasks()->create([
            'title' => $title,
            'description' => $description,
            'priority' => $priority,
            'due_at' => $dueAt,
        ]);

        $task->changeStatus($status);
        $task->tags()->attach(array_map(fn (Tag $tag): int => $tag->id, $tags));
    }
}
