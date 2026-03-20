PDO Bulk Library — Русская версия
=================================

Инструменты для удобного пакетного (bulk/batch) выполнения вставок и удалений в базу данных с поддержкой операторов ON CONFLICT / ON DUPLICATE KEY / DO NOTHING / INSERT IGNORE, RETURNING и простых математических/конкатенационных выражений.

Содержит вспомогательные классы для работы через PDO.

Поддерживаемые СУБД: PostgreSQL и MySQL (см. раздел ограничений по RETURNING для MySQL).

Установка
---------

**ВНИМАНИЕ:** суффикс `:IS_RAW` позволяет вставлять сырое SQL-выражение без экранирования и параметризации. Используйте `:IS_RAW` только с доверенными, статическими выражениями. Никогда не подставляйте в raw выражения данные от пользователей — это приведёт к SQL-инъекциям.

Установить через composer:

```bash
cd /path/to/yourproject
composer require eltaline/bulk
```

Или поставить локально (используя composer-local.json):

```bash
cd /path/to/yourproject
wget -O composer.json https://raw.githubusercontent.com/eltaline/bulk/master/composer-local.json
composer install
```

Использование этого форка через Composer (VCS)
--------------------------------------------

Этот проект — форк репозитория https://github.com/eltaline/bulk.

Если вы используете этот форк в других проектах и хотите подключать его напрямую через Composer, добавьте запись `repositories` в ваш `composer.json`. Пример (на основе вашего примера):

```json
{
  "description" : "Template for CI projects",
  "repositories": [
	{
	  "type": "vcs",
	  "url": "https://github.com/SanichDev/bulk"
	}
  ],
  "require": {
	"php": ">=8.5.0",
	"ext-pdo": "*",
	"eltaline/bulk": "2.0.0"
  }
}
```

Примечания:
- Имя пакета остаётся `eltaline/bulk` (как указано в метаданных пакета). Запись `repositories` указывает Composer загружать пакет из форка вместо Packagist.
- Рекомендуется фиксировать версию или хеш коммита (`"eltaline/bulk": "2.0.0"` или `"eltaline/bulk": "dev-main#<commit>"`) для воспроизводимости установок.

Установка релиза (v2.0.0)
-------------------------

Релиз `v2.0.0` доступен в этом репозитории. Установить конкретную версию через Composer:

```bash
composer require eltaline/bulk:2.0.0
```

Если вы используете форк (https://github.com/SanichDev/bulk) вместо Packagist, добавьте запись `repositories` и затем требуйте нужную версию:

```json
{
  "repositories": [
	{ "type": "vcs", "url": "https://github.com/SanichDev/bulk" }
  ],
  "require": {
	"eltaline/bulk": "2.0.0"
  }
}
```

Информация о релизе
-------------------

Релиз v2.0.0 доступен по адресу: https://github.com/SanichDev/bulk/releases/tag/v2.0.0


Требования
-----------

Библиотека требует PHP 8.0 или новее.

Safe PDO initialization (Безопасная инициализация PDO)
----------------------------------------------------

Рекомендуется включать режим исключений и отключать эмуляцию подготовленных выражений:

```php
$pdo = new PDO('pgsql:host=localhost;dbname=test', 'user', 'pass');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
```

Recommended operations per query (Рассчёт рекомендуемого operationsPerQuery)
-----------------------------------------------------------------------------

Можно получить безопасную верхнюю границу для `operationsPerQuery` с помощью хелпера:

```php
use PDOBulk\Db\BulkDB;

$columns = 10; // число колонок в одной записи
$recommended = BulkDB::recommendedOperations($columns);
echo "Recommended max operations per query for {$columns} columns: {$recommended}\n";
```

Хелпер использует лимит PDO на параметры (65535) и возвращает `floor(65535 / $columns)`.

Пример для вашей таблицы
-------------------------

Предположим, что таблица `users` имеет колонки, используемые при вставке:

```
id, name, class, age, height, weight
```

6 колонок → `floor(65535 / 6) = 10922`.

Практически рекомендуется выбрать более консервативное значение (например, 1000) и протестировать его с учётом `memory_limit` и `max_allowed_packet`.

Обзор пакета
------------

Пакет содержит набор хелперов:

- PgSQL: `PSLIns`, `PSLInsNth`, `PSLInsUpd`, `PSLDel`.
- MySQL: `MSLIns`, `MSLInsNth`, `MSLInsUpd`, `MSLDel`.

Эти классы работают поверх `PDO` и позволяют ускорить вставку/удаление строк за счёт выполнения нескольких операций в одном SQL-запросе.

Тестовая схема таблицы
----------------------

Создайте тестовую таблицу для PostgreSQL/MySQL:

```sql
CREATE TABLE tablename (id integer NOT NULL, name varchar(128), class varchar(128), age integer, height integer, weight integer, PRIMARY KEY(id,name));
```

Описание важных функций
-----------------------

Функция `flush()` важна: её нужно вызывать в конце работы с очередью, чтобы записать оставшийся буфер.

```php
$ins->flush(); // Записать последний неполный буфер
```

Функции добавления в очередь `queue()` и `queuearray()` используются внутри одного цикла (не смешивайте их параллельно).

```php
$ins->queue(...); // Добавляет значения в буфер; когда буфер достигает размера, происходит запись
$ins->queuearray([...]); // То же, но принимает массив значений одной строки
```

Опциональные счётчики
---------------------

Можно получить статистику:

```php
$tot = $ins->getTotalOperations();
$aff = $ins->getAffectedRows();
```

Функции сброса
--------------

```php
$ins->reset(); // Сбросить только счётчики
$ins->resetbuf(); // Сбросить только буфер
$ins->resetall(); // Сбросить и буфер, и счётчики
```

PSLIns & MSLIns
---------------

Классы реализуют простую bulk-вставку и поддерживают `RETURNING` (если СУБД поддерживает).

Конструктор принимает:

- объект `PDO`
- количество вставок в одном bulk-запросе (`operationsPerQuery`)
- имя таблицы
- массив колонок для вставки
- (опционально) параметры для RETURNING и fetch-mode

PSLInsNth & MSLInsNth
---------------------

Реализуют вставку без ошибок дубликатов: ON CONFLICT DO NOTHING (Postgres) / INSERT IGNORE (MySQL). Поддерживают RETURNING.

PSLInsUpd & MSLInsUpd
---------------------

Реализуют bulk-insert с ON CONFLICT DO UPDATE / ON DUPLICATE KEY UPDATE и поддерживают простые математические операторы `+ - * /` и оператор конкатенации `|` (с разделителем).

Формат использования (пример):

```php
$ins = new PSLInsUpd($pdo, 1000, 'users', ['id','name','class','age','height','weight'], ['id','name'], ['class|class|;','weight+weight']);
```

PSLDel & MSLDel
---------------

Реализуют bulk-delete по значениям колонок. Поддерживают RETURNING (если СУБД поддерживает).

Начало работы (пример)
---------------------

```php
include(__DIR__ . '/vendor/autoload.php');

use PDOBulk\Db\PSLIns;
use PDOBulk\Db\PSLInsNth;
use PDOBulk\Db\PSLInsUpd;
use PDOBulk\Db\PSLDel;
use PDOBulk\Db\MSLIns;
use PDOBulk\Db\MSLInsNth;
use PDOBulk\Db\MSLInsUpd;
use PDOBulk\Db\MSLDel;

$pdo = new PDO(...);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);

$data = array();

$data[] = ['1', 'Mark', 'Soldier' , '24', '175', '85'];
$data[] = ['2', 'Steve', 'Engineer', '36', '190', '95'];
$data[] = ['3', 'Clara', 'Sniper', '18', '180', '57'];
```

Транзакции
----------

Можно использовать транзакции для ускорения bulk-операций:

```php
$pdo->beginTransaction(); // Перед циклом с queue() или queuearray()
$pdo->commit(); // После
```

И пример с try/catch и rollback:

```php
$pdo->beginTransaction();
try {
	foreach (...) {
		$ins->queue(...);
		//$ins->queuearray(...);
	}
	$ins->flush();
	$pdo->commit();
} catch (Exception $e) {
	$pdo->rollBack();
	throw $e;
}
```

Простые операции (пример)
-------------------------

Примеры создания объектов:

```php
$ins = new PSLIns($pdo, 1000, 'users', ['id', 'name', 'class', 'age', 'height', 'weight']);
$ins = new MSLIns($pdo, 1000, 'users', ['id', 'name', 'class', 'age', 'height', 'weight']);
```

Advanced operations (math/concat)
--------------------------------

Поддерживаются операторы `+ - * /` и конкатенация `|` с указанием разделителя `;` в формате `column|column|;`.

Returning operations
--------------------

Классы поддерживают RETURNING для получения вставленных/удалённых строк (если СУБД поддерживает RETURNING). Последний аргумент конструктора — режим fetch для PDO.

RAW SQL
-------

Для передачи некавертизируемых (raw) выражений используйте суффикс `:IS_RAW` в имени поля. Пример:

```php
$ins = new PSLInsUpd($pdo, 1, 'users', ['id', 'name', 'class', 'age', 'height', 'weight'], ['id','COALESCE(name, \'test\'):IS_RAW'], ['name']);
/*
  Prepared sql:
  INSERT INTO users ("id", "name", "class", "age", "height", "weight") VALUES (?, ?, ?, ?, ?, ?)
  ON CONFLICT ("id", COALESCE(name, 'test')) DO UPDATE name = EXCLUDED."name"
*/
```

ПРЕДУПРЕЖДЕНИЕ: `:IS_RAW` вставляет выражение без экранирования — используйте только с доверенными выражениями.

Performance tips (Советы по производительности)
----------------------------------------------

Для максимальной производительности:

- оборачивайте операции в транзакцию
- отключайте эмуляцию подготовленных выражений (`PDO::ATTR_EMULATE_PREPARES=false`)

Эти два совета вместе могут дать заметный прирост пропускной способности.

Рекомендации
-----------

При использовании транзакций не забывайте использовать try/catch с rollback:

```php
try {
	// ... queue/flush
} catch (Exception $e) {
	$pdo->rollBack();
	throw $e;
}
```

Limitations (Ограничения)
-------------------------

Будьте осторожны при увеличении `operationsPerQuery` — можно столкнуться с ограничениями:

$ins = new PSL...($pdo, **1000**, 'tablename', ['columnname']);

Рекомендуемое практическое значение: 100–1000 операций на запрос (в зависимости от окружения).

- PHP `memory_limit`
- MySQL `max_allowed_packet`
- PDO имеет ограничение в 65535 параметров на один prepared statement, что ограничивает `operationsPerQuery` как `floor(65535 / number_of_columns)`.

Пример: при 10 колонках на строку теоретический максимум `floor(65535 / 10) = 6553`. Практически стоит брать меньше и тестировать.

END


