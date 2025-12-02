# `VIBEDB` PHP Library — Documentation for LLM Coding Tools

**Version:** 2.0  
**Author:** Edward Honour  

## Purpose

`VIBEDB` is a lightweight MySQL helper class for PHP that:

- Centralizes DB connection config (env vars or `vibedb.config.php`).
- Provides a **simple CRUD API** so developers don’t need to know PDO internals.
- Handles **extra/unknown fields via a JSON column**.
- Adds **virtual JSON-backed columns in SELECT queries**:
  - You can write `SELECT nickname FROM users` even if `nickname` is not a real column,
    as long as the table has a `JSON` column and the data was written via `post()`.

The primary goals:

- **Simple to use**: `$DB->post($POST)` for insert/update.
- **Forgiving**: unknown fields are stored in JSON automatically.
- **LLM-friendly API** for tools like Claude Code, Gemini CLI, Qwen Code, etc.

---

## Table Conventions

Tables that work best with this library should include:

| Column              | Type                    | Description                                           |
|---------------------|-------------------------|-------------------------------------------------------|
| `id`                | `INT AUTO_INCREMENT`    | Primary key. Required.                                |
| `CREATE_TIMESTAMP`  | `DATETIME`              | Automatically set on INSERT (if column exists).       |
| `JSON`              | `TEXT`                  | Optional. Stores any extra/unknown fields as JSON.    |
| other columns       | any                     | Actual DB columns.                                    |

Example:

```sql
CREATE TABLE `users` (
  `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `CREATE_TIMESTAMP` DATETIME NOT NULL,
  `JSON`             TEXT NULL,
  `first_name`       VARCHAR(100) NOT NULL,
  `last_name`        VARCHAR(100) NOT NULL,
  `email`            VARCHAR(255) NOT NULL,
  `address`          VARCHAR(255) NULL,
  `city`             VARCHAR(100) NULL,
  `state`            VARCHAR(50)  NULL,
  `zip`              VARCHAR(20)  NULL,
  `phone`            VARCHAR(50)  NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

