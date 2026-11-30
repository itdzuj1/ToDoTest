# Поля задачи в публичных и админских ответах — изменения API

## Затронутые эндпоинты

Публичные:

- `GET /api/users/{user}/todo-lists/{todoList}/tasks`
- `POST /api/users/{user}/todo-lists/{todoList}/tasks`
- `GET /api/users/{user}/todo-lists/{todoList}/tasks/{task}`
- `PATCH /api/users/{user}/todo-lists/{todoList}/tasks/{task}`

Админские:

- `GET /api/admin/tasks`
- `GET /api/admin/todo-lists/{todoList}/tasks`
- `PATCH /api/admin/tasks/{task}`

## Изменения в ответе

Раньше `TaskResource` добавлял `user_id`, `user_name` и `is_list_archived`, если связь `todoList`
оказывалась загружена. Её подгружали в том числе проверка прав и валидация тегов, поэтому набор
полей зависел от эндпоинта и даже от тела запроса.

| Ответ | Поле | Было | Стало | Примечание |
|---|---|---|---|---|
| публичный `GET .../tasks/{task}` | `user_id`, `is_list_archived` | присутствовали | — | **удалено**, в `api.md` не были описаны |
| остальные публичные ответы задачи | `user_id`, `user_name`, `is_list_archived` | — | — | без изменений |
| `GET /api/admin/tasks` | `user_id`, `user_name`, `is_list_archived` | всегда | всегда | без изменений |
| `GET /api/admin/todo-lists/{todoList}/tasks` | `user_id`, `user_name`, `is_list_archived` | — | всегда | **добавлено** |
| `PATCH /api/admin/tasks/{task}` | `user_id`, `is_list_archived` | только если в теле был `tag_ids` | всегда | стало постоянным |
| `PATCH /api/admin/tasks/{task}` | `user_name` | — | всегда | **добавлено** |

Админские ответы задачи собираются отдельным ресурсом `Admin\TaskResource`.

## Изменения в запросе

Нет.

## Breaking changes

- Публичный `GET .../tasks/{task}` больше не отдаёт `user_id` и `is_list_archived`. Поля не были
  частью контракта (`2026-08-07-admin-tasks-index.md` прямо обещал, что публичные эндпоинты их не отдают).

## Migration notes для фронта

- Из типа `Task` удалены необязательные `user_id`, `user_name`, `is_list_archived`.
- Новый тип `AdminTask extends Task` с этими полями как обязательными. Его возвращают
  `api.admin.tasks.list`, `listByTodoList` и `update`.
