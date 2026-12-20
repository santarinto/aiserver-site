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
php -S localhost:8000 -t public
```

Страница панели: <http://localhost:8000/>. Проверка состояния:
<http://localhost:8000/healthz> (`{"status":"ok"}`).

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
- `CLICKHOUSE_URL`, `CLICKHOUSE_USER`, `CLICKHOUSE_PASSWORD` — доступ к существующему ClickHouse; заполняются только в локальном `.env.local` на хосте
- `CLIENT_RULES_FILE` — путь к локальным правилам разметки клиентов; в репозитории лежит только `config/client_rules.example.php`, реальный `config/client_rules.local.php` игнорируется git
- `BENCH_DATABASE_URL` — URL/DSN источника бенчмарков (Postgres `speedbench`); заполняется только в локальном `.env.local`, в публичных файлах пустой плейсхолдер
- `BENCH_ALIASES_FILE` — путь к локальным алиасам сопоставления моделей с замерами; в репозитории только `config/bench_aliases.example.php`, реальный `config/bench_aliases.local.php` игнорируется git
- `MODEL_PARAMS_FILE` — путь к локальному маппингу параметров моделей для колонки «Параметры»; в репозитории только `config/model_params.example.php`, реальный `config/model_params.local.php` игнорируется git

## Страница скорости инференса

Корень `/` отдаёт одну read-only страницу с двумя таблицами: сверху
агентская разработка (`agent`), снизу чат (`chat`). Обе таблицы видны сразу,
отсортированы по объёму выданных токенов и показывают скорость декодирования
по моделям за 1 час, 24 часа, 30 дней и всё время. API остаётся обратно
совместимым и принимает фильтр:

```text
GET /api/inference/speed?filter=all|agent|chat
```

Пример ответа:

```json
{
  "status": "ok",
  "generated_at": "2026-12-20T01:12:27Z",
  "filter": "chat",
  "periods": ["1h", "24h", "30d", "all"],
  "models": [
    {
      "model": "qwen4-fast-sm75",
      "parameters_b": 35.0,
      "periods": {
        "1h": {"decode_tps": 144.6, "requests": 1, "tokens": 116},
        "24h": {"decode_tps": 168.89, "requests": 76, "tokens": 15000},
        "30d": {"decode_tps": 168.89, "requests": 76, "tokens": 15000},
        "all": {"decode_tps": 168.89, "requests": 76, "tokens": 15000}
      },
      "benchmark": {
        "decode_tps": 68.0,
        "context": "32k",
        "prompt_tokens": 34470
      }
    }
  ],
  "errors": []
}
```

Правила расчёта:

- средняя скорость — взвешенная по сгенерированным токенам
  (`sum(tokens) / sum(time)`), рядом отдаётся число запросов и токенов;
- модели сортируются по убыванию суммарного объёма выданных токенов за всё
  время (`all.tokens`), при равенстве — по числу запросов и имени; в таблице
  отдельные колонки «Запросов» и «Токенов» за всё время (токены в формате
  `1.64M` / `110k`);
- окна скользящие от текущего UTC: 1 час, 24 часа, 30 дней и всё время;
  в интерфейсе время расчёта показывается в `Europe/Moscow`;
- источник — ClickHouse: `stats.requests` (прокси-трафик с `decode_tps`) и
  `localmind.chat_history` (`/v1/chat`, `tokens_per_sec` / `predicted_ms`);
  выбираются только метрические колонки, без текстов запросов и ответов;
- для `chat_history` учитываются только ответы с `predicted_n >= 32`; для
  `stats.requests` — успешные ответы с положительным `decode_tps`;
- фильтр `ignore` (синтетика и служебные проверки) исключается из всех
  фильтров, включая `all`; `chat` — не-игнорируемые вызовы чатового гейта,
  `agent` — остальной реальный рабочий трафик, `all` — `agent + chat`;
- реальные списки клиентов и шаблоны лежат в локальном
  `config/client_rules.local.php` (не коммитится), пример структуры —
  `config/client_rules.example.php`;
- при недоступном ClickHouse API отвечает `status: "error"`, `models: []` и
  `errors[]`, не подменяя отсутствие данных нулями; успешный отчёт кэшируется
  на 60 секунд;
- `benchmark` — тестовая скорость decode tok/s (тёплая медиана замеров) для
  самого большого доступного контекстного промта: приоритетно `32k`, иначе
  другой доступный контекст с явной подписью `context` (`4k`, `16k`, `short`,
  `100k`), при отсутствии замера — `null`/прочерк;
- источник тестовых замеров — Postgres-схема `speedbench`
  (`speedbench.prompt_results` + `speedbench.prompts`); старый `/bench/api`
  отдаёт только старую схему `bench` без 32k-корзин. Сопоставление runtime-модели
  с моделью стенда задаётся локальными алиасами; недоступность источника
  бенчмарков не ломает основную таблицу (у моделей просто остаётся прочерк);
- `parameters_b` — число параметров модели в миллиардах для колонки
  «Параметры» (`35B`, `74B`, `9B`, прочерк при отсутствии данных). Источники по
  приоритету: локальный маппинг `MODEL_PARAMS_FILE` (`config/model_params.local.php`
  на хосте), метаданные Postgres `speedbench.models.total_params_b` через
  алиасы, разбор имени модели (`35B`, `74B`, `9B` и т.п.); если значение не
  найдено — `null`/прочерк.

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
