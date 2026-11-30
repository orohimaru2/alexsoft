-- Оплата через 2328.io. Ключ выдаётся только после статуса paid или overpaid.

ALTER TABLE orders DROP CONSTRAINT IF EXISTS orders_status_check;
ALTER TABLE orders
    ADD CONSTRAINT orders_status_check
    CHECK (status IN ('pending', 'issued', 'cancelled'));

CREATE TABLE IF NOT EXISTS payments (
    id integer GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    order_id integer NOT NULL UNIQUE REFERENCES orders (id) ON DELETE CASCADE,
    provider text NOT NULL DEFAULT '2328',
    uuid text,
    order_ref text NOT NULL UNIQUE,
    amount numeric(12, 2) NOT NULL CHECK (amount > 0),
    currency text NOT NULL,
    pay_url text,
    tg_url text,
    status text NOT NULL DEFAULT 'check',
    created_at timestamptz NOT NULL DEFAULT now(),
    paid_at timestamptz
);

CREATE UNIQUE INDEX IF NOT EXISTS payments_uuid_key ON payments (uuid) WHERE uuid IS NOT NULL AND uuid <> '';
