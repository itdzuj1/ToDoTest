# Формат ошибок API — изменения API

## Затронутые эндпоинты

- Все `api/*` — ответы с ошибками. Успешные ответы не менялись.

## Изменения в ответе

| Поле / ответ | Было | Стало | Примечание |
|---|---|---|---|
| `code` при HTTP 403 | `http_error` | `forbidden` | исправление: `api.md` всегда обещал `forbidden` |
| тело HTTP 500 | стандартный JSON Laravel: `{message}` или `{message, exception, file, line, trace}` | `{code: "server_error", message}` | **добавлен** код `server_error` |
| `debug` в теле HTTP 500 | — | object `{exception, message, file, line}` | только при `APP_DEBUG=true` |
| заголовок `Allow` при HTTP 405 | — | список допустимых методов | **добавлено** |
| заголовки `Retry-After`, `X-RateLimit-Limit`, `X-RateLimit-Remaining`, `X-RateLimit-Reset` при HTTP 429 | — | значения лимита | **добавлено** |
| `Access-Control-Expose-Headers` | — | `Retry-After` | браузер отдаёт заголовок коду фронта |

Коды `unauthenticated`, `not_found`, `method_not_allowed`, `csrf_token_mismatch`, `too_many_requests`,
`http_error` и формат 422 `{errors}` не менялись.

## Изменения в запросе

Нет.

## Breaking changes

- HTTP 403: `code` меняется с `http_error` на `forbidden`. Клиент, который сравнивал `code` с `http_error`,
  чтобы распознать отказ в доступе, должен перейти на `forbidden` или на проверку статуса.
- HTTP 500: поля `exception`, `file`, `line`, `trace` больше не приходят на верхнем уровне тела.

## Migration notes для фронта

- `ApiError.isForbidden` проверяет статус, правок не требует. Типы во `frontend/types` не меняются:
  `ApiErrorBody.code` остаётся `string`.
- После HTTP 429 можно прочитать `Retry-After` (секунды) и показать «повторите через N секунд».
- `server_error` показывать как общую ошибку. Объект `debug` существует только для локальной разработки:
  в интерфейс не выводить и на его наличие не опираться.
