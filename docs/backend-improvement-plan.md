# План доработок backend

Составлен 2026-11-27 по итогам построчного разбора backend (`docs/backend-walkthrough.md`). Каждый пункт ниже проверен вживую: запросами к работающему API, в `tinker` или в `psql`. Статус пункта отмечается прямо здесь: `- [ ]` → `- [x]`.

Уточнён 2026-11-27 после повторной сверки с кодом: поправлены C1, B1 и B4, изменён порядок этапа 3, B5 перенесён в S6, миграции из этапа 6 — в D10 и D11.

---

## Для агента: начни здесь

### Контекст

ToDoTest — учебный full-stack проект: Laravel 13 / PHP 8.4, Nuxt 3, PostgreSQL 18, всё в Docker Compose. Пользователь раньше писал frontend, сейчас тимлид. На этом проекте он прокачивает **backend**: ему важно не только получить исправление, но и понять, *что* было не так и *почему* решение именно такое.

Backend готов: публичный API и админка, 226 Pest-тестов. Frontend — только каркас. Перед доработками весь backend разобран файл за файлом. Чек-лист разбора, проверенные факты и полный бэклог — в `docs/backend-walkthrough.md`, раздел «Заметки по ходу» особенно полезен.

### Прочитать перед работой

1. `CLAUDE.md` — архитектура и обязательные сопутствующие изменения.
2. `.claude/rules/backend.md` — конвенции кода, шаблон `api-changes`, SchemaSpy.
3. Этот файл целиком.
4. По необходимости — `docs/backend-walkthrough.md` (доказательства и контекст к пунктам) и `backend/docs/api.md` (контракт).

### Как работать с пользователем

- Отвечать по-русски, простым языком. Термин — с определением при первом упоминании. Объяснять на конкретных данных (Анна, Пётр, id=8), а не абстрактно.
- **Один пункт за раз:** объяснить проблему → предложить решение (если вариантов несколько — с рекомендацией) → реализовать → проверить → коротко отчитаться → дождаться подтверждения.
- Проверка пункта: `make lint`, `make test` и живой запрос (`curl` / `tinker`), который показывает «было → стало».
- Тесты к исправлениям писать и чинить по правилам проекта. Но **не разбирать их построчно** с пользователем: он решил не изучать тесты сейчас.
- Коммит и push — **только по команде пользователя**, сразу в `main`, без веток и PR. Сообщения в стиле conventional commits (`fix:`, `refactor:`, `docs:`, `ci:`).
- До первого запуска в проде схему меняем правкой исходных миграций и `make fresh`, а не новыми файлами (решение пользователя от 2026-11-30, подробно — `.claude/rules/backend.md`).
- `backend/.env` правит сам пользователь. Чтение `.env*` запрещено настройками разрешений, и это ожидаемо.
- Пункты этапа 3 («Решения») — **сначала спросить** пользователя, потом делать.
- Изменился JSON-контракт (поле, код ошибки, заголовок, параметр запроса) → новый файл `backend/docs/api-changes/{YYYY-MM-DD}-{slug}.md` + правка `backend/docs/api.md` + типы во `frontend/types/` (по `.claude/rules/backend.md`). Изменилась схема БД → синхронизировать `backend/storage/schemaspy/schemaspy.sql`.
- После каждого пункта отметить его здесь `[x]`.

### Окружение

- `make up` — поднять. Backend: `http://localhost:8000`, frontend: `:3000`, Postgres: `:5434` (пользователь `todo`, пароль `todo`, база `todo_test`).
- Админ: `admin@example.test` / `change-me-before-production` (из `compose.yml`).
- Тесты идут на Postgres в отдельной базе `todo_phpunit` (D8); `make test` создаёт её сам. Рабочая база — `todo_test`.
- Демо-данные создаёт `DemoSeeder` (D3). `make fresh` стирает базу, заполняет её заново и применяет комментарии схемы (D6) — id ниже верны именно после него. `make seed` на непустой базе демо-данные не трогает. Сроки задач считаются от момента запуска сидера.
  - профили: 1 «Анна Смирнова», 2 «Пётр Иванов», 3 «Ольга Кузнецова» (заблокирована);
  - списки: у Анны 1 «Работа и учёба» и 2 «Личные дела» (в архиве), у Петра 3 «Дача», у Ольги 4 «Покупки»;
  - теги: у Анны 1 «Срочно» и 2 «Работа», у Петра 3 «Срочно» и 4 «Магазин»;
  - задачи в списке 1: 1 «Сделать отчёт» (срок через 3 дня), 2 «Подготовить презентацию» (in_progress, high, теги 1 и 2), 3 «Отправить счёт» (low, просрочена), 4 «Созвон с командой» (срок сегодня в 23:00 UTC), 5 «Купить подарок» (done), 6 «Прочитать статью» (low, без срока, с описанием);
  - остальные задачи: 7 «Старая идея» (архивный список 2), 8 «Купить хлеб» и 9 «Полить помидоры» (список 3), 10 «Купить молоко» (список 4).

**Вход админа из shell** (cookie и CSRF):
```bash
J=/tmp/admin.jar; B=http://localhost:8000/api/admin
xsrf() { python3 -c "import sys,urllib.parse;[print(urllib.parse.unquote(l.split()[-1])) for l in open(sys.argv[1]) if 'XSRF-TOKEN' in l]" $J; }
curl -s -c $J -b $J $B/csrf-cookie -o /dev/null
curl -s -c $J -b $J -X POST $B/login -H 'Accept: application/json' -H 'Content-Type: application/json' \
  -H "X-XSRF-TOKEN: $(xsrf)" -d '{"email":"admin@example.test","password":"change-me-before-production"}'
curl -s -b $J $B/tasks -H 'Accept: application/json'
```

**Подводные камни окружения** (на них уже наступали):
- shell — zsh: адрес с `?` брать в кавычки, иначе zsh примет его за шаблон файлов; `$VAR` с несколькими аргументами не разбивается на слова;
- кириллицу в query-параметрах URL-кодировать, иначе curl не отправит запрос (`HTTP 000`);
- `tinker` сам даёт моделям короткие имена, поэтому `User::class` там равно `'User'`. Для `::class` писать полное имя `App\Models\User`;
- `php artisan test --filter=UserApiTest` ищет подстроку и захватит `AdminUserApiTest`. Один файл: `php artisan test tests/Feature/UserApiTest.php`;
- после удаления или переименования PHP-класса выполнить `docker compose exec backend composer dump-autoload --optimize`: `vendor` лежит в Docker-томе с оптимизированной картой классов, и она продолжает указывать на старый файл (после удаления `UserPolicy` tinker выдавал `include(...UserPolicy.php): Failed to open stream`). В CI карта собирается заново;
- `gh` не установлен. Репозиторий публичный, поэтому статусы GitHub Actions читаются без входа через публичный API (текст логов — только в браузере):
  ```bash
  R=https://api.github.com/repos/itdzuj1/ToDoTest/actions
  curl -s "$R/runs?per_page=3" | python3 -c "import sys,json;[print(r['id'],r['status'],r['conclusion'],r['head_sha'][:7],r['display_title']) for r in json.load(sys.stdin)['workflow_runs']]"
  curl -s "$R/runs/<id>/jobs" | python3 -c "import sys,json;[print(j['name'],j['conclusion'],[(s['name'],s['conclusion']) for s in j['steps']]) for j in json.load(sys.stdin)['jobs']]"
  ```

---

## Этап 1. CI на GitHub Actions

Решение пользователя от 2026-11-27: проект живёт только на GitHub, CI переносим туда. Делать первым: все следующие правки будут проверяться автоматически.

- [x] **C1. Перенести CI из GitLab в GitHub Actions**
  - **Проблема.** `origin` — `github.com/itdzuj1/ToDoTest`, а пайплайн описан только в `.gitlab-ci.yml`; `.github/workflows` нет. При push не запускается ни одна проверка, хотя `PROJECT_HANDOFF.md` требует lint, анализ, тесты и сборку в CI. Вдобавок образ `composer:2` из старого пайплайна сейчас на PHP **8.5.13**, а Docker-образ backend — на **8.4.26**.
  - **Решение.** Workflow `.github/workflows/ci.yml`: запуск на push в `main`, на pull_request и вручную; два независимых задания:
    - `backend`: PHP **8.4** (`shivammathur/setup-php`, расширения `mbstring`, `pdo_sqlite`, `pdo_pgsql`), кэш composer, `composer install`, `touch .env`, затем `composer format:test`, `composer analyse`, `composer test`;
    - `frontend`: Node из `frontend/.nvmrc`, кэш npm, `npm ci`, затем `npm run lint`, `npm run format:check`, `npm run typecheck`, `npm run test:run`, `npm run build`.

    Сопутствующее:
    - `frontend/.nvmrc` исправлен с `22.22.2` на `24.18` — как в Docker-образе и `docs/dependencies.md`; CI берёт версию из него.
    - `touch .env` в CI обязателен. Без файла phpdotenv на каждом Feature-тесте пытается его прочитать, и Pest печатает 179 предупреждений при коде выхода 0 — запуск «зелёный, но шумный». Значения тестам не нужны, их задаёт `phpunit.xml`; с пустым `.env` прогон чистый.
    - `make lint` дополнен `npm run format:check` (Prettier): раньше его не запускала ни одна make-цель, и локальная проверка расходилась с CI.
    - `.gitlab-ci.yml` удалён, раздел 15 в `docs/frontend-implementation-plan.md` обновлён.
    - Версии actions сверены 2026-11-27 по GitHub API и README: `actions/checkout@v7`, `actions/setup-node@v7`, `actions/cache@v6`, `shivammathur/setup-php@v2`.

    e2e и Postgres в CI — отдельные решения, см. D8.
  - **Проверка.** Перед push: `make lint`, `make test` и `actionlint` для синтаксиса workflow. После push — зелёный запуск в GitHub Actions; статусы читать командой из «Подводных камней окружения».

---

## Этап 2. Баги — ломают поведение или контракт

- [x] **B1. `ApiExceptionRenderer`: неверный код 403, потерянные заголовки, 500 вне формата**
  - **Проблема.**
    1. `Illuminate\Foundation\Exceptions\Handler::render()` вызывает `prepareException()` **до** наших render-callback'ов и подменяет исключения: `AuthorizationException` → `AccessDeniedHttpException`, `ModelNotFoundException` → `NotFoundHttpException`, `TokenMismatchException` → `HttpException(419)`. Поэтому ветки `backend/app/Support/ApiExceptionRenderer.php:25-27` никогда не срабатывают. 404 и 419 получают правильный `code` случайно, через `httpError()`, а для 403 там ветки нет. В итоге **каждый 403** отдаёт `{"code":"http_error"}` вместо обещанного в `api.md` `forbidden`. Проверено на `POST /api/users/3/todo-lists` от заблокированной Ольги.
    2. Рендерер собирает новый `response()->json(...)` и теряет `$exception->getHeaders()`. 429 на входе админа приходит без `Retry-After` и `X-RateLimit-*`, 405 — без `Allow`.
    3. Неизвестное исключение (`default => null`, строка 30) уходит в стандартный JSON Laravel: при `APP_DEBUG=true` — `{message, exception, file, line, trace}`, без debug — `{"message":"Server Error"}`. Нет `code`.
  - **Решение.** Маппинг по HTTP-статусу (добавить `403 => forbidden`), мёртвые ветки убрать. Для `HttpExceptionInterface` переносить заголовки в ответ. Для неизвестных исключений отдавать `{code: "server_error", message: ...}` (500); логирование Laravel при этом сохраняется. Добавить `Retry-After` в `exposed_headers` в `backend/config/cors.php:9`: без этого браузер не даст фронту на `:3000` прочитать заголовок, даже если сервер его пришлёт.

    Два уточнения:
    - `Illuminate\Http\Exceptions\HttpResponseException` пропускать мимо рендерера (`return null`). `Handler::render()` разворачивает его в готовый ответ уже **после** render-callback'ов, поэтому ветка «неизвестное → 500» подменила бы этот ответ на 500.
    - При `APP_DEBUG=true` ответ `server_error` дополняется объектом `debug` (класс, сообщение, файл, строка). Trace в ответ не кладём: он есть в `storage/logs/laravel.log`.
  - **Контракт.** Меняется: `code` у 403, новые заголовки, новый код `server_error`. Нужны `api-changes` и `api.md`. Во `frontend/types` коды не перечислены (`ApiErrorBody.code: string`), правка там не нужна.
  - **Проверка.** Тесты, которые проверяют **`code` в теле**, а не только статус: 401, 403, 404, 405, 419, 429, 500 (у 422 — формат `{errors}`), а у 429 — `Retry-After`. Сейчас тело проверяется только для 401 и 429, поэтому баг и не пойман. 419 обычным запросом в тесте не получить: CSRF в тестах отключён (см. «Что известно»). Поэтому 419 и 500 проверять прямым вызовом обработчика исключений или тестовым маршрутом, который бросает нужное исключение. Плюс живой `curl` на 403 и 429.
  - **Итог (2026-11-30).** Рендерер переписан на маппинг по статусу, 13 тестов в `backend/tests/Feature/ApiErrorContractTest.php`, контракт описан в `backend/docs/api-changes/2026-11-30-api-error-contract.md` и `api.md`.

- [x] **B2. `list_archived=true` → 422, а фронт отправит именно `"true"`**
  - **Проблема.** Правило `boolean` (`backend/app/Http/Requests/Admin/ListAllTasksRequest.php:47`) принимает `true/false/1/0/"1"/"0"`, но не строки `"true"`/`"false"`, а в query всё приходит строками. Фронт описывает параметр как `list_archived?: boolean` (`frontend/services/api/admin.ts:36`), а `buildQuery` делает `String(value)` (`frontend/services/api/client.ts:115`). Итог: `?list_archived=true`, и чип «Архивные списки» в админке всегда получит 422. `api.md` пишет «boolean; `true` — только архивные» и этим подталкивает к ошибке. При этом `2026-08-07-admin-tasks-index.md` верно велит слать `=1`.
  - **Решение (выбрать с пользователем).**
    - (а) backend принимает и `true`/`false`, и `1`/`0`: нормализация в `prepareForValidation()` или `Rule::in([...])` + аксессор через `$this->boolean()`. Это надёжно для любого клиента. **Рекомендация.**
    - (б) frontend сериализует boolean как `1`/`0` в `buildQuery`.

    В обоих случаях поправить формулировку в `api.md`.
  - **Контракт.** При (а) параметр расширяется, это не breaking, но нужен `api-changes`.
  - **Проверка.** `?list_archived=true` и `?list_archived=1` дают одно и то же; тест на оба варианта.
  - **Итог (2026-11-30).** Выбран вариант (а): `ListAllTasksRequest::prepareForValidation()` превращает строки `true` / `false` в boolean, остальные значения по-прежнему отклоняет правило `boolean`. Контракт — `backend/docs/api-changes/2026-11-30-admin-tasks-list-archived.md`.

- [x] **B3. Списки, созданные в одну секунду, приходят в случайном порядке**
  - **Проблема.** `backend/app/Http/Controllers/TodoListController.php:20` сортирует `latest()` (`ORDER BY created_at DESC`) без второго ключа, а `created_at` хранится с точностью до секунды (`timestamp(0)`). Вживую при разборе список, созданный позже, пришёл вторым. В демо-данных списки Анны 1 и 2 созданы в одну секунду — проверять на них. У пользователей и задач второй ключ по `id` есть.
  - **Решение.** `->latest()->orderByDesc('id')`.
  - **Проверка.** Тест: два списка с одинаковым `created_at` → новый (больший id) первым.
  - **Итог (2026-11-30).** Добавлен второй ключ `orderByDesc('id')`; без него новый тест падает и на SQLite. Вживую: когда оба списка Анны активны, ответ был `1, 2`, стал `2, 1`. Порядок описан в `api.md` и `backend/docs/api-changes/2026-11-30-todo-lists-order.md`.

- [x] **B4. Набор полей в ответе задачи зависит от побочных эффектов**
  - **Проблема.** `TaskResource` (`backend/app/Http/Resources/TaskResource.php:27`) добавляет `is_list_archived`, `user_id` и `user_name`, если связь `todoList` оказалась загружена. А загружается она не только там, где это задумано (`with(['tags', 'todoList.user'])` в `GET /api/admin/tasks`), но и как побочный эффект проверок:
    1. Публичный `GET /api/users/{u}/todo-lists/{l}/tasks/{t}` отдаёт лишние `is_list_archived` и `user_id`, а список задач и ответ `PATCH` той же задачи — нет. Причина: `TaskPolicy::view()` (`backend/app/Policies/TaskPolicy.php:32`) читает `$task->todoList` и тем самым подгружает связь. Документ `2026-08-07-admin-tasks-index.md` прямо утверждает, что публичные эндпоинты этих полей не отдают.
    2. Админский `PATCH /api/admin/tasks/{task}` отдаёт разный набор полей в зависимости от тела запроса. Проверено на задаче 2: `{"title": ...}` → без этих полей; `{"tag_ids":[1,2]}` → с `user_id` и `is_list_archived`, но без `user_name`. Причина: `Admin/UpdateTaskRequest::taskOwnerId()` делает `loadMissing('todoList')` только при проверке `tag_ids.*`.
    3. Админский `GET /api/admin/todo-lists/{todoList}/tasks` этих полей не отдаёт совсем, а `GET /api/admin/tasks` отдаёт все три.
  - **Решение.** Убрать зависимость набора полей от `relationLoaded`: публичные ответы не содержат `user_id` / `user_name` / `is_list_archived` никогда, админские — по явному правилу. Выбрать с пользователем:
    - как разделить: отдельный `Admin\TaskResource` с тремя полями (**рекомендация** — у админки свой контракт) или явный флаг у общего ресурса;
    - какие админские ответы отдают эти поля: все ответы с задачей (**рекомендация**, единообразно) или только `GET /api/admin/tasks`, как сейчас записано в `api.md`.

    Править одну политику недостаточно: это лечит только случай 1. После правки ресурса политика может проверять владельца любым способом — см. R3.
  - **Контракт.** Из публичного `show` уходят незадокументированные поля; набор полей админских ответов становится постоянным. Нужны `api-changes`, `api.md` и `frontend/types`.
  - **Проверка.** Тесты: публичные `show` / `index` / `PATCH` задачи — без `user_id`, `user_name`, `is_list_archived`; админский `PATCH` отдаёт один и тот же набор полей с `tag_ids` и без них; `GET /api/admin/tasks` — с тремя полями.
  - **Итог (2026-11-30).** Выбраны рекомендованные варианты: отдельный `App\Http\Resources\Admin\TaskResource` (поля публичного ресурса + три админских), и эти поля есть во всех трёх админских ответах с задачей. Публичный `TaskResource` больше не смотрит на `relationLoaded`. Админский контроллер везде грузит `todoList.user` заранее: число SQL-запросов не зависит от числа задач (список задач одного списка — 6 запросов, из них 2 новых). Фронт: тип `AdminTask`. Контракт — `backend/docs/api-changes/2026-11-30-task-resource-fields.md`.

---

## Этап 3. Решения — сначала спросить пользователя

Каждый пункт: вопрос, варианты и рекомендация. После решения он превращается в задачу и идёт по общему порядку работы.

D8 решён первым (тесты на Postgres), поэтому D7 и S4 больше не требуют веток по драйверу базы.

- [x] **D8. Тесты на SQLite или Postgres.** Решено 2026-11-30: тесты идут на Postgres — локально и в CI.
  - **Почему.** SQLite расходится с рабочей базой. Пробный тест «поиск `ОТЧЁТ` находит „Сделать отчёт“» на SQLite падал (0 найдено вместо 1), на Postgres проходил. D7 (CHECK-ограничения) и S4 (экранирование `LIKE`) на SQLite пришлось бы подгонять ветками по драйверу. Цена — время прогона: около 2,5 с на SQLite против 5,4 с на Postgres.
  - **Как устроено.**
    - Отдельная база `todo_phpunit` на том же сервере Postgres; имя нарочно не похоже на рабочую `todo_test`. `phpunit.xml` форсирует `DB_CONNECTION=pgsql` и `DB_DATABASE=todo_phpunit` (пары `<env force>` + `<server>`, как раньше для SQLite); хост и учётные данные берутся из окружения.
    - Предохранитель в `backend/tests/TestCase.php`: если тесты направлены не в `todo_phpunit`, прогон останавливается с `RuntimeException` до того, как `RefreshDatabase` что-то сотрёт.
    - `make test-db` создаёт базу, если её нет (повторный запуск ничего не делает); `make test` вызывает его сам.
    - CI: в задании `backend` Postgres 18.4 подключён как сервис (`services: postgres`), переменные `DB_*` заданы на уровне задания.
    - Добавлен тест на поиск по кириллице без учёта регистра.
  - **e2e в CI — отложено.** Сейчас e2e-тест один и проверяет только каркас, а запуск в CI требует установки браузера и поднятого backend. Вернуться, когда на фронте появится первый настоящий пользовательский сценарий.
- [x] **D3. Сидер демо-данных.** Сделано 2026-11-27. `DemoSeeder` создаёт три профиля (один заблокирован), четыре списка (один в архиве), четыре тега и десять задач во всех статусах, с разными сроками и приоритетами. `DatabaseSeeder` вызывает его только в окружении `local`. Сидер заполняет только пустую таблицу профилей: у задач нет естественного уникального ключа, и повторный запуск дал бы дубли; при пропуске он печатает предупреждение. Данные создаются через связи и доменные методы (`block()`, `archive()`, `changeStatus()`), а не фабриками: Faker — dev-зависимость и даёт случайные значения, а здесь нужны одни и те же записи с известными id. Добавлена цель `make fresh` (`migrate:fresh --seed`).
- [x] **D1. Заблокированные на экране выбора профиля.** Сделано 2026-11-30, вариант «отдавать всех». `GET /api/users` больше не фильтрует по `blocked_at`: заблокированные приходят в общем порядке по имени с `is_blocked: true`, как требует состояние карточки blocked в `docs/screens.md`. Вживую: было «Анна, Пётр», стало «Анна, Ольга (заблокирована), Пётр». Контракт — `backend/docs/api-changes/2026-11-30-profiles-list-blocked.md`.
- [x] **D2. «Сегодня» для `due=today` / `due=upcoming`.** Сделано 2026-11-30, вариант «параметр `tz`». Списки задач (публичный и оба админских) принимают `tz` — IANA-пояс клиента, по умолчанию `UTC`; правило `timezone:all` отвергает `MSK`, `+03:00` и неверный регистр. Границы дня считаются в поясе клиента и переводятся в UTC перед запросом: query builder пишет дату без пояса, и без `->utc()` фильтр сдвигался бы на разницу поясов (проверено: без перевода тест падает). `overdue` от пояса не зависит. Вживую: «Созвон с командой» (сегодня 23:00 UTC) без `tz` — в `today`, с `tz=Europe/Moscow` — в `upcoming`. Фронт: `tz?: string` в `TaskListParams` и `AdminTasksParams`. Контракт — `backend/docs/api-changes/2026-11-30-due-filter-timezone.md`. Логика границ пока повторена в двух контроллерах — сведётся в R1.
- [x] **D4. `UserPolicy`.** Удалена 2026-11-30. Создана в `24dd5db` и ни разу не вызывалась, а её `before()` запрещал заблокированному даже `view` (в tinker: Ольга не может смотреть свой профиль — `false`), вопреки `api.md`. Профилям правила доступа не нужны: публичные `index`/`show` открыты по контракту, админские эндпоинты закрыты `auth:admin`. Доступ заблокированного профиля по прямому id уже проверяет `UserApiTest` («returns a blocked profile by its id»).
- [x] **D5. Поле `tasks` в `TodoListResource`.** Убрано 2026-11-30. Связь `tasks` у списка нигде не загружалась, поле не приходило ни в одном ответе, но было описано в `api.md` и типах фронта. Опасность — тот же механизм `whenLoaded`, что в B4: код, загрузивший задачи для своих целей, вывалил бы их в ответ без пагинации. Тест проверяет, что поля нет даже при загруженной связи. Контракт — `backend/docs/api-changes/2026-11-30-todo-list-tasks-field.md`.
- [x] **D6. `schemaspy.sql`.** Сделано 2026-11-30, вариант «make-цель». `make schema-comments` применяет файл к рабочей базе, её вызывают `make migrate` и `make fresh` (комментарии в базе теперь есть: `obj_description('tasks')` — «Задачи внутри todo-списков»). `SchemaCommentsTest` применяет файл к тестовой базе и требует описание у каждой таблицы и колонки, кроме `created_at`/`updated_at` и служебных таблиц Laravel: забытое описание или комментарий к несуществующему объекту ломает тесты (проверено удалением строки). HTML-схему через образ SchemaSpy не подключали — при желании отдельная make-цель. Альтернатива на будущее: писать описания прямо в миграциях (`->comment()`), тогда отдельный файл не нужен.
- [x] **D7. CHECK-ограничения для `tasks.status` / `tasks.priority`.** Сделано 2026-11-30, вариант «CHECK в миграции». Было: база принимала `status = 'whatever'`, после чего весь список задач отдавал 500 (`ValueError` в enum-cast) — проверено в транзакции с откатом. Стало: колонки `status` и `priority` в исходной миграции `2026_07_26_120000_create_todo_domain_tables` объявлены через `$table->enum(...)` — на Postgres это `varchar(255)` с ограничениями `tasks_status_check` и `tasks_priority_check`, база отвергает такую строку сама (SQLSTATE 23514). Значения в миграции записаны явно, а не читаются из enum: иначе после запуска в проде новый case попал бы в свежие базы тестов, но не в боевую; совпадение с enum проверяет `TaskSchemaTest` — если добавить case в enum без миграции, тест падает (проверено). `schemaspy.sql` дополнен `COMMENT ON CONSTRAINT`.
- [x] **D9. `final` для моделей.** Сделано 2026-11-30: все пять моделей `final`, как требует правило проекта. Наследования от моделей и их моков нет, Laravel создаёт модели через `new static`, это с `final` работает; PHPStan и тесты зелёные. Правило уточнено в `.claude/rules/backend.md`: `final` распространяется и на Eloquent-модели.
- [x] **D10. Единый тип времени.** Сделано 2026-11-30: `timestamps()` → `timestampsTz()` в исходных миграциях, все даты схемы теперь `timestamptz`. Рекомендация изменилась: раньше переход требовал отдельной миграции с конвертацией данных, а после решения править исходные миграции до запуска в проде он стоит одной правки и `make fresh`. Формат дат в API не изменился (`2026-11-30T14:03:55.000000Z`). Правило добавлено в `.claude/rules/backend.md`.
- [x] **D11. Индекс `task_tag(tag_id)`.** Сделано 2026-11-30: `$table->index('tag_id')` в исходной миграции `2026_07_26_120000_create_todo_domain_tables`. Из пяти внешних ключей схемы только у `task_tag.tag_id` не было индекса: Postgres не создаёт его для внешнего ключа сам. Замер на 60 000 связей (транзакция с откатом в `todo_phpunit`): поиск связей одного тега — `Seq Scan` с отбрасыванием 59 400 строк → `Bitmap Index Scan` по новому индексу; каскад при удалении тега — 1,17 мс → 0,22 мс. `schemaspy.sql` дополнен `COMMENT ON INDEX`.

---

## Этап 4. Рефакторинг дублирования

Самая учебная часть. Контракт API меняться не должен: после каждого пункта все тесты зелёные без правок ожиданий.

- [x] **R1. Фильтры и сортировка задач — одна реализация.** Сделано 2026-11-30. В `Task` скоупы через `#[Scope]`: `filterAndSort(TaskListParams)` собирает фильтры через `when()`, а частные правила лежат в `search()`, `overdue()`, `dueCategory()` и `orderForList()`. Параметры списка передаются одним объектом `App\Support\TaskListParams` (readonly), его собирает `listParams()` в каждом из трёх FormRequest'ов списков (объединится в R2) — вместо 9 позиционных параметров `applyTaskFilters()`, который удалён. Правило «просрочена» теперь в двух местах рядом в `Task`: `overdue()` для выборок (им пользуется и дашборд) и `isOverdue()` для одной задачи. `whereHas` → `whereRelation` в `indexAll`. Неизвестные `due`/`sort` дают исключение, а не тихий пропуск (до R5, где строки станут enum). Проверка рефакторинга: слепок SQL и хэшей ответов для 15 запросов (публичные и админские списки с разными фильтрами, дашборд) до и после — идентичны; тесты не менялись. Контроллеры задач: публичный 190 → 122 строки, админский 193 → 91.
- [x] **R2. Шесть FormRequest'ов задач.** Сделано 2026-12-01. Два абстрактных базовых класса: `BaseListTasksRequest` (правила списка, аксессоры, `listParams()`) и `BaseSaveTaskRequest` (правила полей задачи, обрезка `title`, аксессоры `status()`, `priority()`, `dueAt()`, `tagIds()`). Наследники оставили себе только `authorize()` и `tagOwnerId()` — обязательный абстрактный метод «чьи теги допустимы»; `StoreTaskRequest` дополнительно делает `title` обязательным, `ListAllTasksRequest` добавляет `user_id` и `list_archived`. Шесть файлов: 789 строк → 213, плюс 239 строк в двух базовых классах. Общее тело `update()` двух контроллеров вынесено в Action `App\Actions\UpdateTask::handle(Task, BaseSaveTaskRequest)`. Проверка: слепок 24 запросов записи и списков (создание, правка публичная и админская, ошибки валидации, чужие теги, архив, заблокированный профиль) в транзакции с откатом — ответы идентичны; единственное отличие в SQL — в `GET /admin/tasks` проверки `tag_id` и `user_id` поменялись местами, потому что правила `ListAllTasksRequest` дописываются после общих. Слепок 15 запросов чтения из R1 — идентичен. Тесты не менялись.
- [x] **R3. Политики.** Сделано 2026-12-01. Одинаковый `before()` трёх политик вынесен в трейт `App\Policies\Concerns\HandlesAdminAndBlockedUsers`: общий тип и обязательные методы здесь не нужны, поэтому трейт, а не базовый класс (в отличие от R2). В `TaskPolicy` правило «владелец и список не в архиве» записано один раз — `ownsActiveList()`, его используют `create`, `update`, `delete`; запрос `exists` с `whereNull('archived_at')` заменён чтением списка из базы (`currentList()` → `$task->todoList()->firstOrFail()`) и `TodoList::isArchived()` — число запросов то же. Почему не `$task->todoList`: загруженная связь запоминается в объекте задачи, и после архивации списка через другую переменную политика смотрела бы на устаревшую копию — это поймал `TodoDomainTest` (строка 97), тест не меняли. Наблюдение: админские эндпоинты политики не вызывают (их пропускают `auth:admin` и `instanceof Admin` в FormRequest), ветка «админ → true» срабатывает только в `TodoDomainTest`; оставлена как правило из `CLAUDE.md` и страховка. Проверка: слепок 24 запросов записи до (через `git stash`) и после — ответы идентичны, SQL-запросов 109 и 109: пять `exists` стали пятью загрузками списка по id; тесты не менялись.
- [x] **R4. Enum.** Сделано 2026-12-02. Методы `is` / `isNot` / `inArray` вынесены в трейт `App\Enums\Concerns\ComparesCases`, `TaskStatus` и `TaskPriority` подключают его через `use`. Выбора «трейт или базовый класс» здесь нет: enum в PHP не может наследовать класс, общий код с реализацией в него попадает только трейтом. `self` в трейте означает подключивший его enum, поэтому `TaskStatus::Done->is(TaskPriority::High)` — `TypeError`. Добавлен первый настоящий unit-тест `tests/Unit/EnumComparisonTest.php` (без базы и Laravel, 0,03 с), заглушка `tests/Unit/ExampleTest.php` удалена.
- [x] **R5. Строки → enum в параметрах запросов.** Сделано 2026-12-02. Новые enum в `app/Enums` (все с `ComparesCases`): `DueFilter`, `TaskSort`, `SortDirection`, `TodoListFilter`, `UserFilter` — имена совпадают с типами фронта, где они есть. Правила `Rule::in([...])` → `Rule::enum(...)` (текст ошибки у Laravel тот же), аксессоры возвращают enum, `TaskListParams` типизирован enum'ами. `match` в скоупах `dueCategory()` и `orderForList()` и в контроллерах списков и профилей перебирает все значения enum — ветки `default => throw` из R1 убраны, полноту проверяет PHPStan. `->value` остался только там, где нужна строка: направление в `orderBy()`. Проверка: слепки 28 запросов чтения (включая фильтры списков и профилей и неверные значения) и 24 запросов записи до и после — SQL и ответы идентичны байт в байт.
- [ ] **R6. Нормализация имени** (squish + lower) повторяется в `StoreUserRequest`, `StoreTagRequest`, `UpdateTagRequest`, `UserFactory`, `TagFactory` и `DemoSeeder` (в двух последних только lower), а поиск в `Admin/UserController.php:21` — через `mb_strtolower` → один хелпер. Второе условие поиска (по `normalized_name` с `mb_strtolower`) было нужно только ради SQLite; после D8 его можно убрать, проверив тестом с кириллицей.
- [ ] **R7. Конфликт уникальности.** Ловить `Illuminate\Database\UniqueConstraintViolationException` вместо ручной проверки SQLSTATE `['23000', '23505']` (`backend/app/Http/Controllers/UserController.php:36`, `backend/app/Http/Controllers/TagController.php:81`). Проверено: Postgres бросает именно его. А `23000` в SQLite означает любое нарушение целостности, не только дубль.

---

## Этап 5. Защита от тихих ошибок и дыры в тестах

- [ ] **S1. Молчаливый `fill()`.** Поля не из `#[Fillable]` отбрасываются без ошибки (`$user->fill(['blocked_at' => now()])` ничего не делает). Включить `Model::preventSilentlyDiscardingAttributes()` хотя бы для local/testing — правило проекта «никаких тихих ошибок».
- [ ] **S2. Внешние ключи в `#[Fillable]`.** `user_id` у `TodoList` и `Tag`, `todo_list_id` у `Task` (`backend/app/Models/Task.php:21`) не нужны: записи создаются только через связь, а она ставит ключ сама. Фабрики белый список обходят. В `update` списка от подмены `user_id` сейчас спасает только `validated()`.
- [ ] **S3. «Молчаливый 0» в счётчиках.** `(int) ($this->todo_lists_count ?? 0)` (`backend/app/Http/Resources/UserResource.php:22`, то же в `TodoListResource`): если забыть `withCount`/`loadCount`, клиент получит правдоподобный 0 вместо ошибки.
- [ ] **S4. Спецсимволы `LIKE` в поиске.** `%` и `_` из запроса работают как шаблоны: `?search=_` вернул все задачи. SQL-инъекции нет, но поиск ведёт себя неожиданно. Экранировать. Тесты идут на Postgres (D8): там `\` в `LIKE` экранирует по умолчанию, отдельный `ESCAPE` не нужен.
- [ ] **S5. Дыры в тестах.**
  - Если убрать `is_string` из `StoreUserRequest::prepareForValidation()`, тесты остаются зелёными, а `POST {"name": 123}` создаёт пользователя «123». Добавить в датасет `'numeric name' => [['name' => 123]]`.
  - Ветка `catch` для гонки в `UserController::store` не покрыта.
  - `tests/Unit`: методы enum покрыты unit-тестом в R4; `Task::isOverdue()` по-прежнему проверяется только Feature-тестами с базой.
- [ ] **S6. У модели `Task` нет значений по умолчанию** (бывший B5: сейчас ничего не ломает, это защита от будущей ошибки)
  - **Проблема.** Значения по умолчанию `status = 'todo'` и `priority = 'medium'` живут только в базе. После `$list->tasks()->create(['title' => ...])` в объекте `status === null`, хотя в базе `'todo'`: Laravel после вставки строку не перечитывает. Любой код, который вызовет `isOverdue()` сразу после такого `create()`, упадёт на `null->isNot()`. Контроллер обходит это (`backend/app/Http/Controllers/TaskController.php:116-117`), но платит лишним запросом: `INSERT` без статуса, затем `UPDATE` из `changeStatus()`.
  - **Решение.** `protected $attributes = ['status' => 'todo', 'priority' => 'medium']` в `backend/app/Models/Task.php`. По желанию — собрать `store()` в один `INSERT`: статус и `completed_at` задать до сохранения.
  - **Проверка.** Тест/tinker: `create()` → `status` равен `TaskStatus::Todo` без `refresh()`; журнал SQL `store` — без лишнего `UPDATE`.

---

## Этап 6. Стиль и мусор — одной пачкой

- [ ] `DashboardController`: константа `RecentChangesLimit` → `RECENT_CHANGES_LIMIT` (PSR-1); поле `sort_at` — копия `updated_at`, сортировать прямо по `updated_at` и убрать финальный `map`. При одинаковом `updated_at` порядок `recent_changes` случайный (секундная точность, как в B3) — добавить второй ключ сортировки. По желанию — собрать `recent_changes` одним SQL через `UNION ALL`.
- [x] `ListTodoListsRequest::filter()` читает `validated()`, как остальные — сделано попутно в R5.
- [ ] В миграции `0001_01_01_000000_create_users_table` closure без `: void` — привести к стилю доменной миграции.
- [ ] Лишний `Hash::make` в `backend/database/seeders/AdminSeeder.php:27`: cast `hashed` у модели и так хэширует.
- [ ] `backend/routes/console.php` — неиспользуемая команда `inspire` из шаблона.
- [ ] Неиспользуемые подключения в `backend/config/database.php` (`mysql`, `mariadb`, `sqlsrv`, `redis`).
- [ ] Предупреждение eslint `vue/html-self-closing` в `frontend/components/ui/UiInput.vue:19` (`npx eslint --fix`).

---

## Что известно, но не требует правки

- Админ-эндпоинты проверяют права дважды: middleware `auth:admin` и `authorize()` в FormRequest. Это страховка, оставить.
- Целостность «тег и задача одного владельца» в `task_tag` держит только валидация `tag_ids.*`. Внешним ключом такое не выразить — валидацию не обходить.
- `AdminSeeder` (`firstOrCreate`) не обновит пароль, если поменять `ADMIN_PASSWORD` в `compose.yml`. Сидер создаёт админа, но не управляет им.
- В тестах CSRF не проверяется вообще (`PreventRequestForgery::runningUnitTests()`), только вживую.
