# VIBEDB – Simple MySQL Helper for PHP

VIBEDB is a lightweight PHP library that wraps PDO and MySQL with a **simple, forgiving API**, designed for:

- Form-driven apps (HTMX, classic PHP, lightweight APIs)
- Developers who **don’t want to write PDO boilerplate**
- Storing **extra / unknown fields** in a `JSON` column automatically
- Friendly usage by **AI coding tools** (Claude Code, Gemini CLI, Qwen Code, ChatGPT, etc.)

VIBEDB enables rapid development and flexible schemas while remaining safe and predictable.

---

## Features

- ✅ **Single `post()` API** for INSERT & UPDATE: `post(string $table, array $data)`  
- ✅ Automatically sets `CREATE_TIMESTAMP` on insert (if column exists)  
- ✅ Extra fields automatically stored in `JSON` (if table supports it)  
- ✅ **Virtual JSON-backed columns** in SELECT queries  
  - Example: `SELECT nickname FROM users` even if `nickname` is not a real column  
- ✅ Automatically fills missing **NOT NULL** columns on INSERT with inferred defaults  
- ✅ Centralized DB config via environment variables or `vibedb.config.php`  
- ✅ Minimal, dependency-free, framework-agnostic

---

## Requirements

- PHP 8.0+  
- MySQL 5.7+ or MariaDB  
- PDO MySQL extension enabled

---

## Installation

Add these files to your project:

```text
class.VIBEDB.php
vibedb.config.php        # optional but recommended
VIBEDB.md                # optional detailed doc for LLMs
LICENSE                  # Apache 2.0
```

Load the class:

```php
require_once __DIR__ . '/class.VIBEDB.php';
$DB = new VIBEDB();
```

---

## Database Conventions

VIBEDB works best with tables using:

| Column              | Type                  | Description                            |
|---------------------|-----------------------|----------------------------------------|
| `id`                | INT AUTO_INCREMENT    | Primary key                            |
| `CREATE_TIMESTAMP`  | DATETIME              | Set automatically on INSERT            |
| `JSON`              | TEXT                  | Stores unknown/extra fields as JSON    |
| other columns       | any                   | Normal table fields                    |

### Example table

```sql
CREATE TABLE `users` (
  `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `CREATE_TIMESTAMP` DATETIME NOT NULL,
  `JSON`             TEXT NULL,
  `first_name`       VARCHAR(100) NOT NULL,
  `last_name`        VARCHAR(100) NOT NULL,
  `email`            VARCHAR(255) NOT NULL,
  `address`          VARCHAR(255),
  `city`             VARCHAR(100),
  `state`            VARCHAR(50),
  `zip`              VARCHAR(20),
  `phone`            VARCHAR(50),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

---

## Configuration

VIBEDB resolves DB connection settings in this order:

### 1. Environment Variables

Preferred for production:

```bash
export VIBEDB_DSN="mysql:host=localhost;dbname=abbsi_ai;charset=utf8mb4"
export VIBEDB_USER="root"
export VIBEDB_PASS="root"
```

Or specify host/db:

```bash
export VIBEDB_HOST="localhost"
export VIBEDB_DB="abbsi_ai"
export VIBEDB_CHARSET="utf8mb4"
export VIBEDB_USER="root"
export VIBEDB_PASS="root"
```

### 2. vibedb.config.php

Create next to `class.VIBEDB.php`:

```php
<?php
return [
    'dsn'      => 'mysql:host=localhost;dbname=abbsi_ai;charset=utf8mb4',
    'username' => 'root',
    'password' => 'root',
    'options'  => []
];
```

### 3. Fallback

If no env vars or config file are found, VIBEDB defaults to:

```text
mysql:host=localhost;dbname=abbsi_ai;charset=utf8mb4
user: root
pass: root
```

(Recommended only for development.)

---

## Basic Usage

### Create DB object

```php
require_once __DIR__ . '/class.VIBEDB.php';

$DB = new VIBEDB();  // auto loads config
```

---

## Writing Data with `post($table, $data)`

The main write API:

```php
$result = $DB->post('users', [
    'first_name' => 'Alice',
    'last_name'  => 'Smith',
    'email'      => 'alice@example.com',
]);
```

### INSERT

If `id` is **missing**, `0`, `""`, or `"0"` → INSERT.

Unknown keys are stored in the `JSON` column (if present).

```php
$result = $DB->post('users', [
    'first_name' => 'Alice',
    'last_name'  => 'Smith',
    'email'      => 'alice@example.com',

    // Not real columns -> stored in JSON
    'nickname'   => 'Ali',
    'vip_level'  => 'gold',
]);

// $result = ['result' => 'insert', 'id' => <new_id>]
```

### NOT NULL Defaults on INSERT

If the table has columns that are:

- `NOT NULL`
- **not** auto-increment
- **not** provided in `$data`
- **and** have no MySQL default

VIBEDB will auto-fill them based on column type, for example:

- INT/DECIMAL/NUMERIC/etc → `0`
- `DATETIME`/`TIMESTAMP` → current datetime
- `DATE` → current date
- `TIME` → current time
- `CHAR`/`VARCHAR`/`TEXT`/`ENUM` → `''`
- `JSON` → `'{}'`

This prevents random insert failures from missing `NOT NULL` fields when you don’t care about them.

### UPDATE

If `id` is a non-zero number → UPDATE.

```php
$result = $DB->post('users', [
    'id'             => 123,                // existing id
    'phone'          => '555-987-6543',
    'favorite_color' => 'Blue',            // extra, goes to JSON
]);

// $result = ['result' => 'update', 'id' => 123]
```

### No-Op Protection

If no valid columns are present (and no JSON column for extras), `post()` returns:

```php
[
  'result'  => 'noop',
  'id'      => null or existing id,
  'message' => 'No recognized columns to insert/update.'
]
```

---

## Virtual JSON-Backed Columns in SELECT

If a table has a `JSON` column, you can **select unknown fields as if they were real columns**:

```php
$user = $DB->sqlOne("
    SELECT id, first_name, nickname
    FROM users
    WHERE id = ?
", [123]);
```

If `nickname` exists in the JSON payload, VIBEDB rewrites the query internally to:

```sql
JSON_UNQUOTE(JSON_EXTRACT(`JSON`, '$.nickname')) AS `nickname`
```

### Alias support:

```php
$rows = $DB->sql("
    SELECT
        id,
        nickname AS nick,
        favorite_color fav
    FROM users
");
```

### What is NOT rewritten

- WHERE clauses  
- JOIN queries  
- SELECT *  
- Expressions with functions (e.g. `CONCAT(first_name, ' ', last_name)`)  
- Multi-table queries

If a virtual field appears in the WHERE clause, MySQL may throw `Unknown column` — this is expected behavior.

---

## Query Functions

### `sql()`

Multiple rows:

```php
$rows = $DB->sql("SELECT id, first_name, nickname FROM users WHERE city = ?", ['Chicago']);
```

### `sqlOne()`

Single row:

```php
$user = $DB->sqlOne("SELECT id, email, vip_level FROM users WHERE id = ?", [123]);
```

### `sqlCount()`

```php
$count = $DB->sqlCount("SELECT COUNT(*) FROM users");
```

### `execute()`

Non-SELECT queries:

```php
$DB->execute("UPDATE users SET last_name = ? WHERE id = ?", ['NewName', 123]);
```

---

## Deleting Records with `delete($table, $id)`

```php
$result = $DB->delete('users', 123);

// ['result' => 'delete', 'id' => 123]
```

---

## Full CRUD Example

```php
require_once __DIR__ . '/class.VIBEDB.php';

$DB = new VIBEDB();

// CREATE / INSERT
$createResult = $DB->post('users', [
    'first_name' => 'John',
    'last_name'  => 'Doe',
    'email'      => 'john@example.com',
    'nickname'   => 'JD',       // extra, goes into JSON
]);
$userId = $createResult['id'];

// READ with virtual column
$user = $DB->sqlOne("
    SELECT
        id,
        first_name,
        nickname
    FROM users
    WHERE id = ?
", [$userId]);

// UPDATE
$updateResult = $DB->post('users', [
    'id'             => $userId,
    'phone'          => '555-1234',
    'favorite_color' => 'Blue', // extra, JSON
]);

// DELETE
$deleteResult = $DB->delete('users', $userId);
```

---

## Using VIBEDB with AI Coding Tools

- **Always create the DB object like:**
  ```php
  $DB = new VIBEDB();
  ```
- **Use `$DB->post('table', $data)` for INSERT/UPDATE**
- Treat `$data` like a form/JSON payload: extra keys are fine; they go into JSON.
- In SELECTs, LLMs can safely use virtual fields in the SELECT list:
  ```sql
  SELECT id, nickname, favorite_color FROM users
  ```
- For filtering on virtual fields in WHERE, explicitly use JSON functions:
  ```sql
  JSON_UNQUOTE(JSON_EXTRACT(JSON, '$.field')) = 'value'
  ```

---

## License

Licensed under the **Apache License, Version 2.0**.  
See the `LICENSE` file or:

https://www.apache.org/licenses/LICENSE-2.0

---

## Author

**Edward Honour**  
Creator of VIBEDB  
Chairman & CEO, Kinetic Seas Incorporated
