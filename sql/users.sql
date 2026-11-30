-- Пользователи кабинета. Заказы по-прежнему живут в orders,
-- новая колонка user_id привязывает их к аккаунту.

CREATE TABLE IF NOT EXISTS users (
    id integer GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    email text NOT NULL,
    name text NOT NULL,
    password_hash text NOT NULL,
    role text NOT NULL DEFAULT 'client',
    created_at timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT users_role_check CHECK (role IN ('client', 'admin')),
    CONSTRAINT users_name_check CHECK (char_length(btrim(name)) BETWEEN 2 AND 80),
    CONSTRAINT users_email_check CHECK (
        email = lower(email)
        AND position('@' IN email) > 1
        AND char_length(email) <= 160
    )
);

CREATE UNIQUE INDEX IF NOT EXISTS users_email_key ON users (email);

ALTER TABLE users ADD COLUMN IF NOT EXISTS role text NOT NULL DEFAULT 'client';

DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM pg_constraint WHERE conname = 'users_role_check'
    ) THEN
        ALTER TABLE users
            ADD CONSTRAINT users_role_check
            CHECK (role IN ('client', 'admin'));
    END IF;
END $$;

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
