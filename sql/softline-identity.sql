BEGIN;

ALTER TABLE softline.accounts
    ADD COLUMN IF NOT EXISTS provider text,
    ADD COLUMN IF NOT EXISTS provider_subject text,
    ALTER COLUMN email DROP NOT NULL,
    ALTER COLUMN password_hash DROP NOT NULL;

CREATE UNIQUE INDEX IF NOT EXISTS softline_accounts_external_identity
    ON softline.accounts (provider, provider_subject);

COMMIT;
