-- Настройки оплаты из админки. Пустая таблица не мешает: код берёт значения по умолчанию.

CREATE TABLE IF NOT EXISTS settings (
    name text PRIMARY KEY,
    value text NOT NULL DEFAULT '',
    updated_at timestamptz NOT NULL DEFAULT now()
);
