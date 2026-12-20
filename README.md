# aiserver-site

Лёгкая read-only веб-панель для `ai.lan.santarinto.com`: статус и статистика
инференс-сервера на одном экране. План работ описан в [BACKLOG.md](BACKLOG.md).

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
