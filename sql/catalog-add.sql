-- Категория «Фото» и три программы. Повторный запуск ничего не дублирует.

INSERT INTO categories (slug, name, icon, blurb, sort_order)
SELECT 'photo', 'Фото', '📸', 'Снимки, цвет и каталоги кадров.', 8
WHERE NOT EXISTS (SELECT 1 FROM categories WHERE slug = 'photo');

INSERT INTO products (
    category_id, slug, name, developer, summary, description, icon, accent,
    rating, review_count, tag, license_kind, platforms, version, featured
)
SELECT c.id, 'lensroom', 'LensRoom', 'Northframe',
    'Каталог снимков, цвет и пакетный экспорт для фотографа.',
    'Каталог снимков, цвет и пакетный экспорт для фотографа.',
    '📸', 'rose', 0, 0, 'new', 'perpetual', ARRAY['Windows'], '1.0', false
FROM categories c
WHERE c.slug = 'photo'
  AND NOT EXISTS (SELECT 1 FROM products WHERE slug = 'lensroom');

INSERT INTO plans (product_id, code, name, price, old_price, period, seats, perks, is_default)
SELECT p.id, 'personal', 'Личная', 2190.00, 2990.00, 'once', 1, ARRAY['Один ключ'], true
FROM products p
WHERE p.slug = 'lensroom'
  AND NOT EXISTS (SELECT 1 FROM plans WHERE product_id = p.id AND code = 'personal');

INSERT INTO products (
    category_id, slug, name, developer, summary, description, icon, accent,
    rating, review_count, tag, license_kind, platforms, version, featured
)
SELECT c.id, 'motiondesk', 'MotionDesk', 'Aleo Lab',
    'Нарезка роликов, субтитры и экспорт для короткого видео.',
    'Нарезка роликов, субтитры и экспорт для короткого видео.',
    '🎬', 'amber', 0, 0, 'sale', 'perpetual', ARRAY['Windows'], '1.0', false
FROM categories c
WHERE c.slug = 'video'
  AND NOT EXISTS (SELECT 1 FROM products WHERE slug = 'motiondesk');

INSERT INTO plans (product_id, code, name, price, old_price, period, seats, perks, is_default)
SELECT p.id, 'personal', 'Личная', 2590.00, 3490.00, 'once', 1, ARRAY['Один ключ'], true
FROM products p
WHERE p.slug = 'motiondesk'
  AND NOT EXISTS (SELECT 1 FROM plans WHERE product_id = p.id AND code = 'personal');

INSERT INTO products (
    category_id, slug, name, developer, summary, description, icon, accent,
    rating, review_count, tag, license_kind, platforms, version, featured
)
SELECT c.id, 'keyguard', 'KeyGuard', 'Harbor Soft',
    'Хранилище паролей команды с общим доступом на год.',
    'Хранилище паролей команды с общим доступом на год.',
    '🛡️', 'violet', 0, 0, 'new', 'subscription', ARRAY['Windows'], '1.0', false
FROM categories c
WHERE c.slug = 'security'
  AND NOT EXISTS (SELECT 1 FROM products WHERE slug = 'keyguard');

INSERT INTO plans (product_id, code, name, price, old_price, period, seats, perks, is_default)
SELECT p.id, 'personal', 'Год', 1290.00, NULL, 'year', 1, ARRAY['Один ключ'], true
FROM products p
WHERE p.slug = 'keyguard'
  AND NOT EXISTS (SELECT 1 FROM plans WHERE product_id = p.id AND code = 'personal');
