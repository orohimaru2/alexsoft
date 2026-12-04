# PostgreSQL 17 для каталога Softline Studio

Серверная часть требует PHP с расширением `pdo_pgsql`. Браузер запрашивает каталог через `api/catalog.php`. Подключение и пароль доступны только процессу PHP.

1. Создайте базу под приложение или выберите существующую базу PostgreSQL 17.
2. Выполните миграцию от имени владельца схемы. Пример для локальной базы:

   ```powershell
   psql -h localhost -U postgres -d softline -v ON_ERROR_STOP=1 -f sql/softline-catalog.sql
   ```

3. Для отдельной роли приложения выдайте права чтения. Здесь `softline_reader` — заранее созданная роль с возможностью входа.

   ```sql
   GRANT CONNECT ON DATABASE softline TO softline_reader;
   GRANT USAGE ON SCHEMA softline TO softline_reader;
   GRANT SELECT ON softline.catalog_products TO softline_reader;
   ```

4. Задайте в окружении PHP `SOFTLINE_DB_DSN`, `SOFTLINE_DB_USER` и `SOFTLINE_DB_PASSWORD`. Пример DSN для локального сервера: `pgsql:host=localhost;port=5432;dbname=softline;connect_timeout=5`. Для удалённой базы настройте TLS согласно параметрам провайдера.
5. Для локального просмотра из каталога проекта запустите `php -S 127.0.0.1:8000` и откройте `http://127.0.0.1:8000/index.html`. Адрес `/api/catalog.php` должен вернуть JSON со списком программ.

При открытии HTML напрямую или при недоступной базе отображается демонстрационный каталог. Скрипт инициализации добавляет шесть демонстрационных записей. Повторный запуск сохраняет существующие записи с теми же идентификаторами.

## Размещение на VDS с FASTPANEL

Для настройки через файл скопируйте `database.example.php` под именем `database.php` на уровень выше публичной папки и заполните DSN, пользователя и пароль. Например, для сайта в `/var/www/softline/data/www/shop.example` файл будет лежать в `/var/www/softline/data/www/database.php`. Файл должен быть доступен для чтения процессу PHP сайта. При использовании файла пропустите шаг 4. Если задана переменная `SOFTLINE_DB_DSN`, API берёт все параметры подключения из окружения.

1. В карточке сайта откройте **Settings → Backend**, выберите **PHP** и обработчик **PHP-FPM**. Для выбранной версии PHP включите модуль `pdo_pgsql` в разделе **PHP** панели. В поле **Файл приложения** укажите `index.php index.html`, чтобы SEO-настройки отдавались в исходном HTML главной страницы.
2. В публичный каталог сайта загрузите `index.html`, `rule.html`, `privacy.html`, `robots.txt` и `api/catalog.php`, сохранив папку `api`. SQL-файл загрузите отдельно, за пределами публичного каталога. Перед загрузкой `sitemap.xml` укажите в нём публичный HTTPS-адрес сайта и добавьте ссылку на карту в `robots.txt`.
3. На VDS проверьте версию самого сервера базы данных:

   ```sh
   sudo -u postgres psql -c 'SHOW server_version;'
   ```

   Создайте базу и роль чтения, примените миграцию и выдайте права по инструкции выше. Если PostgreSQL установлен на том же VDS, используйте адрес `127.0.0.1` и порт нужного кластера.
4. В карточке сайта в разделе **Settings → Backend → Environment** задайте `SOFTLINE_DB_DSN`, `SOFTLINE_DB_USER` и `SOFTLINE_DB_PASSWORD`. Пример DSN при стандартном порте: `pgsql:host=127.0.0.1;port=5432;dbname=softline;connect_timeout=5`.
5. После сохранения настроек откройте `/api/catalog.php` на домене сайта. После применения миграции ответ должен быть HTTP 200 с шестью демотоварами. HTTP 503 означает, что нужно проверить расширение PHP, параметры подключения и права роли. Затем откройте каталог и убедитесь, что он загружается без сообщения о недоступной базе.

[Настройки сайта FASTPANEL](https://kb.fastpanel.direct/sites/site-settings/) · [Управление модулями PHP](https://kb.fastpanel.direct/php/settings/)

## Аккаунты и первый администратор

1. Примените миграцию `sql/softline-accounts.sql` от имени владельца базы. Роли подключения PHP из конфига нужны дополнительные права. Здесь `softline_reader` — имя той же роли, которая уже читает каталог:

   ```sql
   GRANT SELECT, INSERT ON softline.accounts TO softline_reader;
   GRANT UPDATE (role) ON softline.accounts TO softline_reader;
   GRANT USAGE ON SEQUENCE softline.accounts_id_seq TO softline_reader;
   ```

2. Добавьте в публичную папку `account.php`, `admin.php`, `admin-setup.php`, `accounts.css` и папку `includes`. Обновите `index.html`, `api/catalog.php` и обе страницы правил. На VDS открывайте формы по HTTPS.
3. Сгенерируйте случайный ключ командой `openssl rand -hex 32`. Укажите его в `admin_setup_key` в серверном `database.php` или в переменной `SOFTLINE_ADMIN_SETUP_KEY` в FASTPANEL.
4. Откройте `/admin-setup.php` на домене сайта, введите ключ, почту и пароль администратора. После создания аккаунта уберите ключ из серверной конфигурации. База допускает одну учётную запись с ролью администратора.
5. Войдите через `/account.php` и откройте `/admin.php`. Обычная регистрация присваивает роль «Пользователь». Администратор может переключать пользователей между ролями «Пользователь» и «Клиент».

### Платёжные шлюзы

Раздел `/admin.php?view=payments` доступен администратору после входа. Для обновления загрузите `admin.php`, `accounts.css`, `includes/payment-gateways.php` и `includes/payment-settings.php`.

1. Примените `sql/softline-payment-settings.sql` от имени владельца базы. Роли PHP выдайте права на новую таблицу. Замените `softline_reader`, если в конфиге указано другое имя:

   ```sql
   GRANT SELECT, INSERT, UPDATE ON softline.payment_settings TO softline_reader;
   ```

2. Убедитесь, что обработчику PHP доступен Sodium или OpenSSL с AES-256-GCM. Приложение использует Sodium при его наличии, иначе выбирает OpenSSL. Включите HTTPS и перенаправление HTTP на HTTPS в настройках сайта.
3. Сгенерируйте ключ командой `openssl rand -hex 32`. Добавьте в **Backend → Environment** строку `SOFTLINE_PAYMENT_SETTINGS_KEY=значение`, подставив результат команды. Держите резервную копию ключа отдельно от дампа базы. Для доступа к ранее зашифрованным данным нужен исходный ключ.
4. Откройте платёжные шлюзы и заполните реквизиты. Пустое поле оставляет прежнее значение. Заполненные поля хранятся в PostgreSQL в зашифрованном виде и отображаются только как «Сохранено в базе». Статус «Задано на сервере» относится к реквизитам, которые были настроены через окружение.

### Покупка и скачивание

1. Примените `sql/softline-orders.sql` после миграций каталога и аккаунтов. Роли PHP выдайте права `GRANT SELECT, INSERT, UPDATE ON softline.orders TO softline_reader;`.
2. Загрузите `checkout.php`, `download.php`, `api/order-payment.php`, `includes/checkout.php` и обновлённые `includes/payment-settings.php`, `admin.php`, `account.php`, `index.html`, `accounts.css` и `privacy.html`. Включите PHP cURL и HTTPS.
3. В окружении сайта задайте `SOFTLINE_CHECKOUT_URL` — публичный HTTPS-адрес этого развёртывания без завершающего слеша — и `SOFTLINE_DOWNLOAD_DIR` — абсолютный путь к закрытой папке файлов **вне публичных каталогов**. Дайте PHP права чтения. Файл для каждого продаваемого товара должен называться `идентификатор-из-каталога.zip`. Товары без файла недоступны для оплаты.
4. Заполните реквизиты одного или обоих криптошлюзов в админке. После создания заказа покупатель открывает счёт, а приложение сверяет статус и сумму через API провайдера при уведомлении или ручной проверке статуса. Ссылка на скачивание появляется в личном кабинете после подтверждения. С этого момента отсчитывается год. Установленный софт должен самостоятельно проверять действие лицензии, если это нужно продукту.

Telegram Stars пока доступен только для хранения токена. Для покупки через Telegram нужен отдельный поток со стоимостью в XTR и обработкой событий бота.

### Товары и файлы приложения

1. Примените `sql/softline-product-editor.sql` до выкладки кода. Выдайте роли, которой PHP подключается к базе, права записи в каталог. Если роль называется иначе, замените `softline_reader`:

   ```sql
   GRANT INSERT ON softline.catalog_products TO softline_reader;
   GRANT UPDATE (title, category, summary, description, price_usd, version, platforms, published, download_key, images)
       ON softline.catalog_products TO softline_reader;
   ```

2. Убедитесь, что папка `SOFTLINE_DOWNLOAD_DIR` находится вне публичных каталогов и доступна PHP сайта для чтения и записи. Включите расширение PHP `zip`. Для больших файлов согласуйте `upload_max_filesize`, `post_max_size` и лимит размера запроса веб-сервера. Код принимает ZIP до 250 МБ и до пяти изображений по 8 МБ.
3. Загрузите `products.php`, `includes/product-editor.php`, `includes/product-files.php` и `api/product-image.php`. Обновите `admin.php`, `settings.php`, `accounts.css`, `index.html`, `api/catalog.php`, `includes/checkout.php`, `checkout.php` и `download.php`. При использовании Git-развёртывания обновите серверную копию скрипта.
4. В админке откройте **Товары**, заполните карточку, добавьте изображения и ZIP, включите публикацию. ZIP выдаётся только по подтверждённому заказу его владельцу. При замене ZIP новые заказы получают новую версию, а уже созданные заказы сохраняют ссылку на свою версию. Храните старые архивы и резервные копии вместе с базой заказов.

## Настройки сайта и вход

Перед публикацией файлов с настройками примените `sql/softline-identity.sql`. Нужны ранее созданная таблица `softline.payment_settings`, ключ `SOFTLINE_PAYMENT_SETTINGS_KEY`, PHP cURL и OpenSSL для входа. Укажите базовый HTTPS-адрес в `SOFTLINE_AUTH_URL`. Если эта переменная пуста, используется `SOFTLINE_CHECKOUT_URL`.

- В админке откройте **Настройки сайта**. Можно изменить название, разрешить регистрацию и включить один из способов CAPTCHA для форм входа и регистрации по почте. Для Google создайте ключи **reCAPTCHA v2 Checkbox**, для Cloudflare — ключи Turnstile. Зарегистрируйте публичное имя хоста у провайдера. CAPTCHA выключена по умолчанию.
- В Google Cloud создайте клиент OAuth типа **Web application**, включите нужную аудиторию и добавьте точный Redirect URI: `https://ВАШ-ДОМЕН/auth.php?provider=google&step=callback`.
- В BotFather откройте **Login Widget**, получите Client ID и Client Secret, оставьте подпись **RS256** и добавьте в Allowed URLs точный Redirect URI: `https://ВАШ-ДОМЕН/auth.php?provider=telegram&step=callback`. Используйте ключи Telegram Login, отдельные от токена бота для Stars.
- Введите реквизиты в админке. При первом входе через провайдера создаётся отдельный аккаунт с ролью «Пользователь», если регистрация открыта. Существующие аккаунты по почте автоматически не связываются с социальным входом. Если нужно аварийно выключить CAPTCHA через PostgreSQL, удалите строку `SITE_CAPTCHA` из `softline.payment_settings` при условии, что одноимённая переменная окружения не задана.

Файлы для выкладки: `settings.php`, `auth.php`, `api/site-info.php`, `includes/site-settings.php`, `includes/social-login.php`, обновлённые `includes/accounts.php`, `includes/payment-settings.php`, `admin.php`, `account.php`, `index.html`, `accounts.css` и `privacy.html`. Если используется автообновление, замените также отдельную серверную копию `deploy/update-site.sh`.

## SEO главной страницы

Загрузите `index.php`, `index.html`, `sitemap.php`, `settings.php`, `accounts.css` и `includes/site-seo.php`. Для SEO-полей используется существующая таблица настроек. В FASTPANEL укажите `index.php` первым в поле **Файл приложения**, затем заполните **Настройки сайта → SEO**.

В каноническом URL укажите публичный HTTPS-адрес главной страницы. Чтобы поисковики обходили один адрес, настройте перенаправление старого `/index.html` на главный URL после проверки PHP-варианта. Используйте адрес `/sitemap.php` на своём домене для Search Console и строки `Sitemap:` в серверном `robots.txt`. Статический `sitemap.xml` остаётся шаблоном.

## Обновление из GitHub по кнопке

Раздел **Обновления сайта** показывает установленный коммит ветки `main`. Проверка и развёртывание запускаются администратором по кнопке **Обновить из GitHub**.

1. На VDS клонируйте `https://github.com/orohimaru2/alexsoft.git` **вне публичной папки сайта**. Для приватного репозитория используйте SSH-ключ развёртывания с доступом только на чтение и заранее настройте проверку ключа хоста GitHub.
2. Загрузите `admin.php` и `includes/deployment.php` в публичную папку. Обновите копию `deploy/update-site.sh` в закрытой папке сервера. В **Backend → Environment** сайта добавьте фактические абсолютные пути:

   ```text
   SOFTLINE_DEPLOY_SCRIPT=/home/deploy/update-site.sh
   SOFTLINE_DEPLOY_REPO=/home/deploy/alexsoft
   ```

3. Проверьте, что процесс PHP сайта может прочитать скрипт, записать изменения в клон и публичную папку, а также создать файлы состояния и журнала в её родительской папке. Для приватного репозитория SSH-доступ должен работать от имени того же пользователя. Нужны `proc_open` в PHP, Bash, Git, rsync, flock, timeout и PHP CLI совместимой версии. Запуск от root запрещён.
4. Если старое задание уже добавлено в cron, удалите только строку запуска `update-site.sh`. Проверьте кнопку в админке. Команда ограничена 45 секундами. Журнал сохраняется рядом с публичной папкой как `.<имя-папки-сайта>.deployment.log`.

Скрипт копирует только перечисленные в нём файлы приложения и проверяет синтаксис PHP до копирования. `database.php`, файлы загрузок, `robots.txt` и `sitemap.xml` остаются под управлением сервера. SQL-миграции проверяйте и применяйте отдельно перед выпуском кода, который их требует.

Если форма показывает «Первичная настройка недоступна», PHP не получил ключ длиной не менее 32 символов. В FASTPANEL задайте `SOFTLINE_ADMIN_SETUP_KEY` в **Настройки сайта → Backend → Environment** и сохраните настройки. Если указываете ключ в файле, проверьте, что `database.php` находится на уровень выше папки сайта и доступен для чтения процессу PHP. Непустая переменная `SOFTLINE_ADMIN_SETUP_KEY` имеет приоритет. Если переменная отсутствует или пуста, используется ключ из файла. Причина отказа записывается в журнал PHP без значения ключа.
