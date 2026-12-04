BEGIN;

CREATE TABLE IF NOT EXISTS softline.orders (
    id text PRIMARY KEY CHECK (id ~ '^[0-9a-f]{32}$'),
    account_id bigint NOT NULL REFERENCES softline.accounts(id),
    gateway text NOT NULL CHECK (gateway IN ('heleket', '2328')),
    items jsonb NOT NULL,
    total_cents integer NOT NULL CHECK (total_cents > 0),
    callback_token text NOT NULL,
    invoice_url text,
    provider_id text,
    created_at timestamptz NOT NULL DEFAULT now(),
    paid_at timestamptz,
    access_until timestamptz
);

CREATE INDEX IF NOT EXISTS softline_orders_account ON softline.orders (account_id, created_at DESC);

COMMIT;
