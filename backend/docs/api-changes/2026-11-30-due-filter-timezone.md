# Часовой пояс для фильтров срока — изменения API

## Затронутые эндпоинты

- `GET /api/users/{user}/todo-lists/{todoList}/tasks`
- `GET /api/admin/todo-lists/{todoList}/tasks`
- `GET /api/admin/tasks`

## Изменения в ответе

Набор полей не меняется. Меняется состав выборки при `due=today` и `due=upcoming`, если передан `tz`.

## Изменения в запросе

| Параметр | Было | Стало | Примечание |
|---|---|---|---|
| `tz` | — | IANA-название пояса, по умолчанию `UTC` | **добавлено**; `MSK`, `+03:00` и неверный регистр — HTTP 422 |
| `due=today` | текущий день по UTC | текущий день в поясе `tz` | |
| `due=upcoming` | после конца текущего дня по UTC | после конца текущего дня в поясе `tz` | |
| `due=overdue` | срок раньше текущего момента | без изменений | момент времени от пояса не зависит |

Пример: сейчас 24.11 12:00 UTC, срок задачи — 24.11 23:00 UTC (в Москве это уже 25.11 02:00).
Без `tz` задача попадает в `today`; с `tz=Europe/Moscow` — в `upcoming`.

## Breaking changes

Нет: без `tz` поведение прежнее (UTC).

## Migration notes для фронта

- Передавать `tz` в списках задач: `Intl.DateTimeFormat().resolvedOptions().timeZone`.
- В `TaskListParams` и `AdminTasksParams` добавлено `tz?: string`.
