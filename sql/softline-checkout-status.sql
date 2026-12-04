BEGIN;

ALTER TABLE softline.orders
    ADD COLUMN IF NOT EXISTS payment_state text NOT NULL DEFAULT 'waiting'
        CHECK (payment_state IN ('waiting', 'confirming', 'partial', 'review', 'closed'));

COMMIT;
