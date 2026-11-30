<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Все даты — timestamptz (timestampTz / timestampsTz), как и в 0001_01_01_000000_create_users_table.
        Schema::create('admins', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->timestampsTz();
        });

        Schema::create('todo_lists', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->timestampTz('archived_at')->nullable();
            $table->timestampsTz();

            $table->index(['user_id', 'archived_at']);
        });

        Schema::create('tasks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('todo_list_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            // На Postgres enum() — строковая колонка с CHECK-ограничением (tasks_status_check, tasks_priority_check).
            // Значения записаны явно, а не взяты из TaskStatus/TaskPriority: миграция фиксирует схему на момент
            // написания. Совпадение с enum проверяет tests/Feature/TaskSchemaTest.php.
            $table->enum('status', ['todo', 'in_progress', 'done'])->default('todo');
            $table->enum('priority', ['low', 'medium', 'high'])->default('medium');
            $table->timestampTz('due_at')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampsTz();

            $table->index(['todo_list_id', 'status']);
            $table->index(['todo_list_id', 'priority']);
            $table->index(['todo_list_id', 'due_at']);
        });

        Schema::create('tags', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('normalized_name');
            $table->timestampsTz();

            $table->unique(['user_id', 'normalized_name']);
        });

        Schema::create('task_tag', function (Blueprint $table): void {
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained()->cascadeOnDelete();

            $table->primary(['task_id', 'tag_id']);
            // Postgres не создаёт индекс для внешнего ключа сам, а первичный ключ (task_id, tag_id)
            // не помогает искать по одному tag_id: без индекса удаление тега перебирает всю таблицу.
            $table->index('tag_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('task_tag');
        Schema::dropIfExists('tags');
        Schema::dropIfExists('tasks');
        Schema::dropIfExists('todo_lists');
        Schema::dropIfExists('admins');
    }
};
