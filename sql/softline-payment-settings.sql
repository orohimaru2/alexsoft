BEGIN;

CREATE SCHEMA IF NOT EXISTS softline;

CREATE TABLE IF NOT EXISTS softline.payment_settings (
    name text PRIMARY KEY,
    ciphertext text NOT NULL,
    updated_at timestamptz NOT NULL DEFAULT now()
);

COMMIT;
