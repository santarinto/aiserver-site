# aiserver-site

Лёгкая read-only веб-панель: статус и статистика self-hosted
инференс-сервера на одном экране.

## Требования

- PHP 8.5 с расширениями `ctype` и `iconv`
- Composer 2

## Установка и запуск

```sh
composer install
cp .env.example .env.local
# на хосте задайте APP_ENV=prod и случайный APP_SECRET в .env.local
php -S 127.0.0.1:8000 -t public
```

Страница панели: <http://127.0.0.1:8000/>. Проверка состояния:
<http://127.0.0.1:8000/healthz> (`{"status":"ok"}`).

## Тесты

```sh
composer test
```

## Консоль Symfony

```sh
bin/console about
bin/console debug:router
```

## Переменные окружения

Значения по умолчанию лежат в `.env`. Локальные и производственные значения
храните в `.env.local` (файл в `.gitignore`), пример — в `.env.example`.

- `APP_ENV` — окружение (`dev`, `test`, `prod`)
- `APP_SECRET` — случайная строка для подписи, задайте на хосте
- `APP_SHARE_DIR` — каталог общих файлов приложения
- `DEFAULT_URI` — базовый URL для генерации ссылок вне HTTP-запроса
- `AI_API_BASE_URL` — базовый URL локального API источников (по умолчанию loopback)
- `AI_API_TOKEN` — Bearer-токен для `/v1/status`; хранится только на хосте и не попадает в ответы

## Контракт снимка

`GET /api/dashboard/snapshot` отдаёт JSON-снимок состояния панели. Контракт
версионирован полем `schema_version` (сейчас `1`). Новая несовместимая форма
требует увеличения версии.

Пример:

```json
{
  "schema_version": 1,
  "generated_at": "2026-12-20T04:00:00Z",
  "status": "degraded",
  "blocks": {
    "engine": {
      "status": "ok",
      "fetched_at": "2026-12-20T03:59:59Z",
      "errors": [],
      "data": {
        "model": "qwen4"
      }
    },
    "stats": {
      "status": "unknown",
      "fetched_at": null,
      "errors": [
        {
          "source": "clickhouse",
          "code": "not_configured",
          "message": "Statistics source is not configured"
        }
      ],
      "data": null
    }
  }
}
```

Корневые поля:

- `schema_version` — версия формы снимка;
- `generated_at` — время сборки снимка, UTC в формате RFC 3339 (`...Z`);
- `status` — агрегированный статус: `ok`, если все блоки `ok`; `unknown`,
  если блоков нет или все блоки `unknown`; иначе `degraded`;
- `blocks` — объект с блоками по именам. Блоки `engine`, `benchmarks`,
  `health` и `status` наполняются адаптерами источников; `stats` и `hardware`
  пока зарезервированы и возвращаются как `unknown`.

Форма каждого блока одинаковая:

- `status` — `ok`, `degraded`, `unknown` или `stale`;
- `fetched_at` — время последнего успешного получения данных блока в UTC
  (RFC 3339, `...Z`) или `null`, если данных ещё не было;
- `errors` — список ошибок блока; пустой список `[]`, если ошибок нет.
  Элемент ошибки: `{"source": "...", "code": "..." | null, "message": "..."}`;
- `data` — объект с данными блока или `null`, если пригодных данных нет.

Значения статусов:

- `ok` — данные актуальны;
- `degraded` — данные есть, но часть полей или источников недоступна;
- `unknown` — данных нет, источник ещё не подключён или не ответил;
- `stale` — показаны последние успешные данные, которые устарели.

Null-семантика:

- отсутствующее значение метрики передаётся как JSON `null`, а не `0`, `""`
  или пропуск ключа (например, `quant: null`);
- `null` в `data` означает отсутствие пригодных данных у блока;
- `fetched_at: null` означает, что блок ещё ни разу не получал данные;
- `errors[].code` может быть `null`, если источник не дал код ошибки;
- ключи `status`, `fetched_at`, `errors` и `data` присутствуют в блоке всегда.

Контракт проверяется тестами на фикстурах из `tests/Fixtures/snapshot/`
(`ok.json`, `degraded.json`, `unknown.json`).

## Адаптеры источников

Адаптеры ходят в локальный API через `AI_API_BASE_URL` и не выпускают
исключения наружу. Каждый источник заполняет свой блок независимо; ошибка или
таймаут одного источника не мешает остальным.

| Источник | Блок | Таймаут |
|---|---|---|
| `GET /status/api` | `engine` | 1.5 с |
| `GET /bench/api` | `benchmarks` | 3.0 с |
| `GET /v1/health` | `health` | 2.0 с |
| `GET /v1/status` (Bearer `AI_API_TOKEN`) | `status` | 2.0 с |

При успешном ответе блок получает `status: ok`, время `fetched_at` и JSON
ответа в `data`. При сбое блок получает `status: unknown`, `data: null`,
`fetched_at: null` и ошибку с кодом:

- `timeout` — истёк таймаут запроса;
- `unavailable` — соединение не установлено или источник недоступен;
- `invalid_json` — ответ не является валидным JSON-объектом;
- `http_<код>` — источник ответил не `200`;
- `unexpected` — прочая ошибка клиента.

Тесты адаптеров используют фикстуры реальных ответов из
`tests/Fixtures/sources/`, включая qwen4 и деградацию.
