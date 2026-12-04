BEGIN;

ALTER TABLE softline.accounts
    ADD COLUMN IF NOT EXISTS balance_cents bigint NOT NULL DEFAULT 0 CHECK (balance_cents >= 0);

ALTER TABLE softline.orders
    ADD COLUMN IF NOT EXISTS kind text NOT NULL DEFAULT 'purchase';

ALTER TABLE softline.orders
    DROP CONSTRAINT IF EXISTS orders_gateway_check,
    DROP CONSTRAINT IF EXISTS orders_kind_gateway_check;

ALTER TABLE softline.orders
    ADD CONSTRAINT orders_kind_gateway_check CHECK (
        (kind = 'purchase' AND gateway IN ('heleket', '2328', 'balance'))
        OR (kind = 'topup' AND gateway IN ('heleket', '2328') AND access_until IS NULL)
    );

COMMIT;
