# Changelog

## [1.3.0] — 2026-03-20

Совместимость с PHP 8.5, исправления безопасности, улучшение качества кода.

### Критические исправления (PHP 8.5)

- **Объявлены свойства `$fstyle` и `$sstyle`** в классе `BulkDB` — устранён deprecated-warning по динамическим свойствам (PHP 8.2+, ошибка в PHP 9.0)
- **Инициализирована переменная `$ufields`** перед циклом построения update-выражений — устранён warning `Undefined variable`
- **Инициализирована переменная `$result`** в методах `queue()`, `queuearray()`, `flush()` — устранён warning при отсутствии RETURNING
- **Удалены избыточные проверки** `is_int()` / `is_string()` — мёртвый код при `strict_types=1`

### Безопасность

- **SQL-инъекция через разделитель конкатенации** (`$edl`): добавлено экранирование `'` → `''` через `str_replace()`
- **Экранирование кавычек в именах полей** в `addQuotes()`: PostgreSQL экранирует `"` → `""`, MySQL экранирует `` ` `` → ` `` ``

### Изменения с нарушением совместимости (Breaking Changes)

- **MySQL: миграция с `VALUES()` на алиасный синтаксис** — `MSLInsUpd` теперь генерирует `... AS new ON DUPLICATE KEY UPDATE col = new.col`. **Требуется MySQL >= 8.0.19**
- **Минимальная версия PHP повышена до 8.0** (ранее 7.1)
- Удалены неиспользуемые свойства `$result` и `$ccl` из `BulkDB`
- Методы `queue()` и `queuearray()` теперь возвращают `array|bool`, метод `flush()` — `?array`

### Улучшения архитектуры

- Замена хардкода имён классов (`$this->ccl === 'PDOBulk\Db\PSLInsUpd'`) на `instanceof`
- Добавлен абстрактный метод `getQuoteChar()` вместо `preg_match('#PSL#')` для определения символа кавычек
- Замена `strpos()` на `str_contains()` в `addQuotes()`
- Удалены бессмысленные конкатенации с пустыми строками во всех `getQuery()`

### Инфраструктура

- Добавлен `.gitignore` (`.idea/`, `vendor/`, `composer.lock`, `.phpunit.cache`)
- Добавлены `require` и `require-dev` секции в `composer.json`
- PHPUnit: `phpunit.xml.dist` + `tests/QueryGenerationTest.php` (18 тестов, 21 assertion)
- PHPStan: `phpstan.neon` level 5 — 0 ошибок
- GitHub Actions CI: `.github/workflows/ci.yml` — матрица PHP 8.0–8.4