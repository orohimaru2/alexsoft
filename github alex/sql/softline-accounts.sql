BEGIN;

CREATE SCHEMA IF NOT EXISTS softline;

CREATE TABLE IF NOT EXISTS softline.accounts (
    id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    email text NOT NULL UNIQUE CHECK (email = lower(email)),
    password_hash text NOT NULL,
    role text NOT NULL DEFAULT 'user' CHECK (role IN ('user', 'client', 'admin')),
    created_at timestamptz NOT NULL DEFAULT now()
);

CREATE UNIQUE INDEX IF NOT EXISTS softline_single_admin
    ON softline.accounts (role) WHERE role = 'admin';

COMMIT;
