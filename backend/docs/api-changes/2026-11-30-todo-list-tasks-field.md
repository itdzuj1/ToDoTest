# Поле `tasks` в todo-списке — изменения API

## Затронутые эндпоинты

Все ответы с `TodoListResource`:

- `GET /api/users/{user}/todo-lists`, `POST`, `GET .../{todoList}`, `PATCH .../{todoList}`,
  `PATCH .../archive`, `PATCH .../restore`;
- `PATCH /api/admin/todo-lists/{todoList}/archive`, `PATCH /api/admin/todo-lists/{todoList}/restore`;
- `GET /api/admin/users/{user}` (вложенные `todo_lists`).

## Изменения в ответе

| Поле | Было | Стало | Примечание |
|---|---|---|---|
| `data.tasks` | `Task[]`, описано в `api.md`, фактически не приходило ни разу | — | **удалено** |

Поле появлялось бы только при загруженной связи `tasks`, а её не загружал ни один эндпоинт.

## Изменения в запросе

Нет.

## Breaking changes

Нет: поле не приходило ни в одном реальном ответе.

## Migration notes для фронта

- Из типа `TodoList` удалено `tasks?: Task[]`.
- Задачи списка получать через `api.tasks.list(...)` (`GET .../todo-lists/{todoList}/tasks`, с пагинацией).
