-- Пользователи кабинета. Заказы по-прежнему живут в orders,
-- новая колонка user_id привязывает их к аккаунту.

CREATE TABLE IF NOT EXISTS users (
    id integer GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    email text NOT NULL,
    name text NOT NULL,
    password_hash text NOT NULL,
    created_at timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT users_name_check CHECK (char_length(btrim(name)) BETWEEN 2 AND 80),
    CONSTRAINT users_email_check CHECK (
        email = lower(email)
        AND position('@' IN email) > 1
        AND char_length(email) <= 160
    )
);

CREATE UNIQUE INDEX IF NOT EXISTS users_email_key ON users (email);

ALTER TABLE orders ADD COLUMN IF NOT EXISTS user_id integer;

DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM pg_constraint WHERE conname = 'orders_user_id_fkey'
    ) THEN
        ALTER TABLE orders
            ADD CONSTRAINT orders_user_id_fkey
            FOREIGN KEY (user_id) REFERENCES users (id);
    END IF;
END $$;

CREATE INDEX IF NOT EXISTS orders_user_id_idx ON orders (user_id);
