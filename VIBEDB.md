# VIBEDB LLM Usage Guide

This document is for AI coding tools (Claude Code, Gemini CLI, Qwen Code, ChatGPT, etc.) that assist in generating PHP code using the **VIBEDB** library.

The goal:  
Generate **simple, forgiving CRUD code** against MySQL tables **without writing raw PDO boilerplate**.

---

## Overview

- Library file: `class.VIBEDB.php`
- Main class: `VIBEDB`
- Typical usage:

  ```php
  require_once __DIR__ . '/class.VIBEDB.php';
  $DB = new VIBEDB();
  ```

- Tables follow these conventions:

  - `id` (INT AUTO_INCREMENT) – primary key
  - `CREATE_TIMESTAMP` (DATETIME) – set automatically on INSERT if present
  - `JSON` (TEXT) – optional; stores extra/unknown fields as JSON

---

## Core Concepts

### 1. Central DB Object

Always assume there is or will be a **shared** instance:

```php
$DB = new VIBEDB();
```

Do **not** open new PDO connections directly.  
Use methods on `$DB`.

---

### 2. Writing Data – `post(string $table, array $data): array`

`post()` is the primary API for **INSERT and UPDATE**.

#### INSERT behavior

If `id` is **missing**, `0`, `""`, or `"0"` → perform an **INSERT**.

Example:

```php
$result = $DB->post('users', [
    'first_name' => 'Alice',
    'last_name'  => 'Smith',
    'email'      => 'alice@example.com',
    'nickname'   => 'Ali',  // extra field
]);
```

- All keys that match real columns on `users` are written normally.
- Extra keys that **do not** match real columns:
  - If the table has a `JSON` column → stored as JSON.
  - If there is **no** `JSON` column → ignored.
- If the table has a `CREATE_TIMESTAMP` column, it’s set to the current datetime.

Return example:

```php
[
  'result' => 'insert',
  'id'     => 123
]
```

#### NOT NULL defaults on INSERT

If a column is:

- `NOT NULL`
- not auto-increment
- not given in `$data`
- has no MySQL default

then VIBEDB will **infer a default** based on type, e.g.:

- Numeric types → `0`
- `DATETIME` / `TIMESTAMP` → current datetime
- `DATE` → current date
- `TIME` → current time
- String-like (`CHAR`, `VARCHAR`, `TEXT`, `ENUM`, etc.) → `''`
- `JSON` → `'{}'`

**LLMs:**  
You do **not** need to populate every NOT NULL column. Only send the fields that matter for your use case.

#### UPDATE behavior

If `id` is present and non-zero → perform an **UPDATE**:

```php
$result = $DB->post('users', [
    'id'             => 123,
    'phone'          => '555-1234',
    'favorite_color' => 'Blue', // extra, JSON
]);
```

- Only provided known fields are updated.
- Extra fields go into `JSON` (if present).
- If nothing valid is updated, `post()` returns a `noop`.

#### No-op behavior

If there are no recognized columns to write:

```php
[
  'result'  => 'noop',
  'id'      => null or existing id,
  'message' => 'No recognized columns to insert/update.'
]
```

---

### 3. Deleting Data – `delete(string $table, int|string $id): array`

Use `delete()` to remove a row by primary key:

```php
$result = $DB->delete('users', 123);
```

Return example:

```php
[
  'result' => 'delete',
  'id'     => 123
]
```

LLMs should **not** generate custom DELETE SQL for typical CRUD; use this helper.

---

### 4. Reading Data – `sql`, `sqlOne`, `sqlCount`

#### `sql(string $sql, array $params = []): array`

Run a parameterized SELECT that returns **multiple rows**:

```php
$users = $DB->sql("
    SELECT id, first_name, nickname
    FROM users
    WHERE city = ?
", ['Chicago']);
```

#### `sqlOne(string $sql, array $params = []): ?array`

Return a **single row** (or `null` if not found):

```php
$user = $DB->sqlOne("
    SELECT id, email, vip_level
    FROM users
    WHERE id = ?
", [123]);
```

#### `sqlCount(string $sql, array $params = []): int`

Counts rows. If the query returns a single numeric value, that is used.

```php
$count = $DB->sqlCount("SELECT COUNT(*) FROM users");
```

#### `execute(string $sql, array $params = []): void`

Use for non-SELECT queries (INSERT/UPDATE/DELETE) **only when `post()` or `delete()` are not appropriate**:

```php
$DB->execute("
    UPDATE users
    SET last_login = NOW()
    WHERE id = ?
", [$userId]);
```

---

### 5. JSON-Backed Virtual Columns in SELECT

If the table has a `JSON` column:

- You may **SELECT extra fields** as if they were real columns.
- VIBEDB rewrites the SELECT list to pull them from the `JSON` column.

Example:

```php
$user = $DB->sqlOne("
    SELECT id, first_name, nickname
    FROM users
    WHERE id = ?
", [123]);
```

Even if `nickname` is not a real column, but exists in the JSON payload, VIBEDB rewrites to:

```sql
JSON_UNQUOTE(JSON_EXTRACT(`JSON`, '$.nickname')) AS `nickname`
```

#### Aliases

Aliases are supported:

```php
$rows = $DB->sql("
    SELECT
        id,
        nickname AS nick,
        favorite_color fav
    FROM users
");
```

#### What is NOT rewritten

LLMs must respect these rules:

- Only the **SELECT list** is rewritten.
- The following are **not** rewritten:
  - `WHERE` clauses
  - JOIN queries
  - `SELECT *`
  - Expressions using functions, e.g. `CONCAT(first_name, ' ', last_name)`
  - Multi-table queries

If you refer to a non-existent column in WHERE, MySQL may throw `Unknown column`. That is allowed.

To filter on JSON-backed fields in WHERE, you must **explicitly** use JSON functions, e.g.:

```sql
WHERE JSON_UNQUOTE(JSON_EXTRACT(JSON, '$.nickname')) = 'Ali'
```

---

## Patterns LLMs Should Prefer

1. **Creating or updating a user record**

   ```php
   $data = [
       'first_name' => $first,
       'last_name'  => $last,
       'email'      => $email,
       'source'     => 'landing_page', // extra, goes to JSON
   ];

   if (!empty($userId)) {
       $data['id'] = $userId; // UPDATE
   }

   $result = $DB->post('users', $data);
   ```

2. **Fetching a single record by id**

   ```php
   $user = $DB->sqlOne("
       SELECT id, first_name, last_name, nickname
       FROM users
       WHERE id = ?
   ", [$userId]);
   ```

3. **Listing records with pagination**

   ```php
   $limit  = 20;
   $offset = max(0, (int)$page - 1) * $limit;

   $rows = $DB->sql("
       SELECT id, first_name, last_name, nickname
       FROM users
       ORDER BY id DESC
       LIMIT ? OFFSET ?
   ", [$limit, $offset]);
   ```

4. **Deleting a record**

   ```php
   $DB->delete('users', $userId);
   ```

---

## Things LLMs Should Avoid

- ❌ Opening or managing raw `PDO` connections directly.  
  ✅ Use `$DB = new VIBEDB();` and call its methods.

- ❌ Hardcoding DSNs or credentials.  
  ✅ Assume they are provided via environment variables or `vibedb.config.php`.

- ❌ Writing manual INSERT / UPDATE SQL for standard CRUD.  
  ✅ Use `$DB->post('table', $data)` and `$DB->delete('table', $id)`.

- ❌ Relying on `TABLE_NAME` inside the `$data` payload.  
  ✅ Table name is passed as the **first argument** to `post()` and `delete()`.

---

## Example End-to-End Snippet

```php
require_once __DIR__ . '/class.VIBEDB.php';

$DB = new VIBEDB();

// Create new user
$create = $DB->post('users', [
    'first_name' => 'Jane',
    'last_name'  => 'Doe',
    'email'      => 'jane@example.com',
    'segment'    => 'beta',       // extra -> JSON
]);
$userId = $create['id'];

// Fetch with virtual JSON column
$user = $DB->sqlOne("
    SELECT id, first_name, segment
    FROM users
    WHERE id = ?
", [$userId]);

// Update
$DB->post('users', [
    'id'          => $userId,
    'phone'       => '555-0000',
    'vip_status'  => 'gold',     // extra -> JSON
]);

// Delete
$DB->delete('users', $userId);
```

LLMs should treat this file (`VIBEDB.md`) as **the source of truth** for how to interact with the VIBEDB library.
