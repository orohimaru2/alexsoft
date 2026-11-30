-- Первый администратор SoftHub.
-- Почта: admin@softhub.local
-- Пароль: Admin12345
-- Повторный запуск ничего не меняет, если администратор уже есть.

INSERT INTO users (email, name, password_hash, role)
SELECT
    'admin@softhub.local',
    'Администратор',
    '$2y$12$91LVsuMPhnGQCCWrmhTCOefg4sCsNoiSVKeDK5qo9J9MS5t1QSQs6',
    'admin'
WHERE NOT EXISTS (
    SELECT 1 FROM users WHERE role = 'admin'
);
