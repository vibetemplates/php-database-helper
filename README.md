# VIBEDB – Simple MySQL Helper for PHP

VIBEDB is a lightweight PHP library that wraps PDO and MySQL with a **simple, forgiving API**, designed for:

- Form-driven apps (HTMX, classic PHP, lightweight APIs)
- Developers who **don’t want to write PDO boilerplate**
- Storing **extra / unknown fields** in a `JSON` column automatically
- Friendly usage by **AI coding tools** (Claude Code, Gemini CLI, Qwen Code, ChatGPT, etc.)

VIBEDB enables rapid development and flexible schemas while remaining safe and predictable.

---

## Features

- ✅ **Single `post()` API** for INSERT & UPDATE  
- ✅ Automatically sets `CREATE_TIMESTAMP` on insert (if column exists)  
- ✅ Extra fields automatically stored in `JSON` (if table supports it)  
- ✅ **Virtual JSON-backed columns** in SELECT queries  
  - Example: `SELECT nickname FROM users` even if `nickname` is not a real column  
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

```
class.VIBEDB.php
vibedb.config.php        
VIBEDB.md                
LICENSE                  
```

Load the class:

```php
require_once __DIR__ . '/class.VIBEDB.php';
$DB = new VIBEDB();
```

---

## Database Conventions

VIBEDB works best with tables using:

| Column              | Type                  | Description |
|--------------------|-----------------------|-------------|
| `id`               | INT AUTO_INCREMENT    | Primary key |
| `CREATE_TIMESTAMP` | DATETIME              | Set automatically on INSERT |
| `JSON`             | TEXT                  | Stores unknown/extra fields |
| other columns      | any                   | Normal table fields |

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

### Environment Variables

```bash
export VIBEDB_DSN="mysql:host=localhost;dbname=your_database;charset=utf8mb4"
export VIBEDB_USER="your_username"
export VIBEDB_PASS="your_password"
```

Or specify host/db:

```bash
export VIBEDB_HOST="localhost"
export VIBEDB_DB="your_database"
export VIBEDB_CHARSET="utf8mb4"
export VIBEDB_USER="your_username"
export VIBEDB_PASS="your_password"
```

### vibedb.config.php

```php
<?php
return [
    'dsn'      => 'mysql:host=localhost;dbname=your_database;charset=utf8mb4',
    'username' => 'your_username',
    'password' => 'your_password',
    'options'  => []
];
```

---

## Basic Usage

```php
$DB = new VIBEDB();
```

---

## INSERT & UPDATE with `post()`

```php
$data = [
    'TABLE_NAME' => 'users',
    'first_name' => 'Alice',
    'nickname'   => 'Ali',
];

$res = $DB->post($data);
```

### UPDATE

```php
$data = [
    'TABLE_NAME'     => 'users',
    'id'             => 123,
    'favorite_color' => 'Blue',
];

$res = $DB->post($data);
```

---

## Virtual JSON Columns in SELECT

```php
$user = $DB->sqlOne("
    SELECT id, first_name, nickname
    FROM users
    WHERE id = ?
", [123]);
```

Aliases supported:

```php
SELECT id, nickname AS nick, favorite_color fav FROM users;
```

WHERE clauses are **not** rewritten.

---

## Query Functions

```php
$DB->sql();
$DB->sqlOne();
$DB->sqlCount();
$DB->execute();
```

---

## Full CRUD Example

```php
$DB = new VIBEDB();

// INSERT
$id = $DB->post(['TABLE_NAME'=>'users','first_name'=>'John'])['id'];

// READ
$user = $DB->sqlOne("SELECT id, first_name FROM users WHERE id=?",[$id]);

// UPDATE
$DB->post(['TABLE_NAME'=>'users','id'=>$id,'favorite_color'=>'Blue']);

// DELETE
$DB->delete(['TABLE_NAME'=>'users','id'=>$id]);
```

---

## License

Licensed under the Apache License, Version 2.0.  
See the LICENSE file or https://www.apache.org/licenses/LICENSE-2.0
