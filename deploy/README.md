# Деплой на сервер

Всё приложение (Vue-фронтенд + Laravel API) запускается одним Docker-контейнером
на [FrankenPHP](https://frankenphp.dev) — это веб-сервер Caddy со встроенным PHP.
Caddy сам выпускает и продлевает HTTPS-сертификат Let's Encrypt, поэтому nginx и
certbot настраивать не нужно.

```
https://ваш-домен/          → Vue-приложение (frontend/dist)
https://ваш-домен/api/...   → Laravel API
```

Фронтенд и API живут на одном домене, поэтому CORS не мешает, а Telegram видит
обычный HTTPS-адрес.

## Что нужно

- VPS с Ubuntu 22.04/24.04 (хватит 1 ГБ RAM), открытые порты 80 и 443.
- Домен или поддомен, A-запись которого указывает на IP сервера.
  Если домена нет, подойдёт бесплатный адрес вида `1-2-3-4.sslip.io`
  (где `1-2-3-4` — IP сервера через дефисы): он уже указывает на ваш IP,
  и сертификат на него выпускается.
- Бот в Telegram и его токен от [@BotFather](https://t.me/BotFather).

Порты 80/443 не должны быть заняты другим веб-сервером (nginx, apache).

## 1. Установить Docker

```bash
curl -fsSL https://get.docker.com | sh
```

## 2. Скачать проект

```bash
git clone -b claude/project-thread-bp83ep https://github.com/Willson0/news_learn.git
cd news_learn
```

Если репозиторий приватный, git попросит логин и пароль: в качестве пароля
используйте Personal Access Token с GitHub (Settings → Developer settings →
Personal access tokens).

## 3. Заполнить настройки

```bash
cp deploy/.env.example deploy/.env
nano deploy/.env
```

Обязательно поменять:

| Переменная | Что указать |
| --- | --- |
| `DOMAIN` | домен без `https://`, например `app.example.ru` |
| `APP_URL`, `FRONTEND_URL` | тот же домен с `https://` |
| `TELEGRAM_BOT_TOKEN` | токен бота от @BotFather |

`APP_KEY` оставьте пустым: он сгенерируется при первом запуске и сохранится.

## 4. Запустить

```bash
docker compose -f deploy/docker-compose.yml up -d --build
```

При первом запуске контейнер создаст базу SQLite, выполнит миграции и заполнит
её демо-данными (отчёты, чаты, пользователь `demo@karta.app` / `password`).

Проверка: откройте `https://ваш-домен/api/ping` — должен вернуться
`{"status":"ok",...}`, а `https://ваш-домен/` должен открыть приложение.

## 5. Подключить к боту

В [@BotFather](https://t.me/BotFather):

1. `/mybots` → ваш бот → **Bot Settings** → **Menu Button** → **Configure menu button**,
   отправьте `https://ваш-домен` и название кнопки. Кнопка появится слева от поля ввода в чате с ботом.
2. По желанию: `/newapp` — создаёт прямую ссылку вида `t.me/ваш_бот/app`,
   указывайте тот же URL.

Открывайте приложение из Telegram: вход через Telegram работает только внутри
него (подпись `initData` проверяется по `TELEGRAM_BOT_TOKEN`).

## Если на сервере уже есть nginx

Когда порты 80/443 уже заняты nginx с другими сайтами, контейнер запускается
только на локальном порту `127.0.0.1:8095`, а HTTPS остаётся за nginx:

```bash
# в deploy/.env поле DOMAIN можно не трогать, APP_URL/FRONTEND_URL = https://ваш-домен
ss -ltnp | grep 8095          # порт должен быть свободен (иначе APP_PORT=... в deploy/.env)
docker compose -f deploy/docker-compose.nginx.yml up -d --build
curl http://127.0.0.1:8095/api/ping
```

В nginx меняется только блок `server` нужного домена: `location /` проксирует на
`http://127.0.0.1:8095` (пример в [nginx-site.conf](nginx-site.conf)). Перед правкой
сделайте копию конфига, после правки — `nginx -t` и только потом
`systemctl reload nginx`. При ошибке в конфиге `nginx -t` это покажет, и
работающие сайты не пострадают.

Для обновления и команд ниже используйте `deploy/docker-compose.nginx.yml`
вместо `deploy/docker-compose.yml`.

## Админ-панель (веб)

Веб-админка открывается по адресу `https://ваш-домен/admin`. Вход логином и паролем,
они не связаны с Telegram-аккаунтами пользователей.

После миграций контейнер создаст учётку владельца `developer`, если в базе ещё
нет владельца и логин свободен. Пароль берётся с `https://pass.wilflw.ru/`, который
выдаёт его только разрешённому исходящему IP сервера. Ожидается пароль одной
строкой или JSON с полем `password`. Пароль должен содержать от 16 символов и
занимать не более 72 байт. Войти можно через `/admin`.

При недоступности сервиса приложение запустится и запишет предупреждение.
Следующий запуск повторит попытку. Существующая учётка владельца сохраняет
текущий пароль. Если логин `developer` уже занят обычным администратором, его
права сохранятся. При необходимости вместо сервиса можно передать пароль
через секрет `PANEL_OWNER_PASSWORD` в окружении контейнера `app`.

Обычную учётку веб-админки можно создать отдельно. Команда запросит пароль.

```bash
docker compose -f deploy/docker-compose.yml exec -w /app/backend app php artisan panel:create ЛОГИН
```

Для push-уведомлений и аналитики в `deploy/.env` нужны:

- `FCM_PROJECT_ID` и `FCM_CREDENTIALS` (путь к JSON сервисного аккаунта Firebase
  внутри контейнера, например `/app/backend/storage/app/fcm.json`); файл должен
  лежать по этому пути внутри контейнера;
- `TBANK_TERMINAL_KEY` и `TBANK_PASSWORD` (Т-Касса) для выставления счетов и автопродления. URL уведомлений в настройках терминала: `https://<домен>/api/tbank/webhook`. `TBANK_MODE=test` для тестового терминала (тестовые карты), `prod` для боевого (по умолчанию).

Главный администратор приложения задан в `backend/config/admin.php` (`root_telegram_id`).
Остальных админов приложения главный добавляет в разделе «Администраторы» админки
или из профиля в приложении.

## Обновление

```bash
cd news_learn
git pull
docker compose -f deploy/docker-compose.yml up -d --build
```

База, загруженные файлы и сертификаты лежат в Docker-томах и при обновлении
сохраняются.

## Полезные команды

```bash
# логи контейнера (то же самое пишется в файл, см. ниже)
docker compose -f deploy/docker-compose.yml logs -f

# файл лога Laravel (внутри контейнера, том storage)
docker compose -f deploy/docker-compose.yml exec app tail -n 200 /app/backend/storage/logs/laravel.log

# artisan внутри контейнера
docker compose -f deploy/docker-compose.yml exec -w /app/backend app php artisan <команда>

# резервная копия базы
docker compose -f deploy/docker-compose.yml cp app:/app/backend/database/data/database.sqlite ./backup.sqlite
```

## Проверка без домена

Чтобы посмотреть сборку по IP без HTTPS, поставьте `DOMAIN=:80` и
`APP_URL`/`FRONTEND_URL=http://IP-сервера`. Внутри Telegram так работать не
будет: Telegram открывает Web App только по HTTPS.
