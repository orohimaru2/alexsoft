BEGIN;

CREATE SCHEMA IF NOT EXISTS softline;

CREATE TABLE IF NOT EXISTS softline.catalog_products (
    id text PRIMARY KEY CHECK (id ~ '^[a-z0-9-]+$'),
    title text NOT NULL,
    category text NOT NULL,
    summary text NOT NULL,
    price_usd numeric(10, 2) NOT NULL CHECK (price_usd >= 0),
    version text NOT NULL,
    platforms text NOT NULL,
    sort_order integer NOT NULL DEFAULT 0,
    published boolean NOT NULL DEFAULT true
);

INSERT INTO softline.catalog_products
    (id, title, category, summary, price_usd, version, platforms, sort_order)
VALUES
    ('vector-ide', 'Vector IDE', 'Разработка', 'Редактор кода с удобной навигацией и встроенным терминалом.', 39, '2.4.0', 'Windows / macOS / Linux', 10),
    ('shield-vault', 'Shield Vault', 'Безопасность', 'Локальное хранилище файлов с инструментами шифрования.', 29, '1.8.2', 'Windows / Linux', 20),
    ('orbit-network', 'Orbit Network', 'Сеть', 'Диагностика соединений и мониторинг сетевой активности.', 49, '3.1.0', 'Windows / macOS', 30),
    ('pixel-forge', 'Pixel Forge', 'Графика', 'Инструменты обработки изображений и пакетного экспорта.', 35, '2.0.1', 'Windows / macOS', 40),
    ('byte-inspector', 'Byte Inspector', 'Разработка', 'Просмотр бинарных данных и анализ структуры файлов.', 25, '1.5.0', 'Windows / Linux', 50),
    ('flow-desk', 'Flow Desk', 'Утилиты', 'Организация задач, заметок и рабочих проектов.', 19, '1.2.0', 'Windows / macOS', 60)
ON CONFLICT (id) DO NOTHING;

COMMIT;
