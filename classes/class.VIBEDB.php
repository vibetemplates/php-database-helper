<?php

class VIBEDB
{
    /** @var PDO|null */
    protected $dbh = null;

    /** @var array<string, array<string, array>> Cache of table columns */
    protected $tableColumns = [];

    // Default conventions
    protected string $idColumn             = 'id';
    protected string $createTimestampField = 'CREATE_TIMESTAMP';
    protected string $jsonField            = 'JSON';

    // Connection config
    protected bool $configLoaded = false;
    protected ?string $dsn       = null;
    protected ?string $dbUser    = null;
    protected ?string $dbPass    = null;
    /** @var array<string,mixed> */
    protected array $dbOptions   = [];

    /**
     * Optionally inject an existing PDO.
     * If no PDO is given, the class will load configuration
     * from env / vibedb.config.php / fallback.
     */
    public function __construct(?PDO $pdo = null)
    {
        if ($pdo instanceof PDO) {
            $this->dbh = $pdo;
        }
    }

    /**
     * Load connection config from:
     *   1) Environment variables
     *   2) vibedb.config.php (next to this file)
     *   3) leave empty (connect() will use hard-coded fallback)
     */
    protected function loadConfig(): void
    {
        if ($this->configLoaded) {
            return;
        }
        $this->configLoaded = true;

        // ---------- 1) ENVIRONMENT VARIABLES ----------
        $envDsn = getenv('VIBEDB_DSN');
        if ($envDsn !== false && $envDsn !== '') {
            $this->dsn    = $envDsn;
            $this->dbUser = getenv('VIBEDB_USER') ?: null;
            $this->dbPass = getenv('VIBEDB_PASS') ?: null;
        } else {
            $envHost    = getenv('VIBEDB_HOST');
            $envDb      = getenv('VIBEDB_DB');
            $envCharset = getenv('VIBEDB_CHARSET') ?: 'utf8mb4';

            if ($envHost && $envDb) {
                $this->dsn    = "mysql:host={$envHost};dbname={$envDb};charset={$envCharset}";
                $this->dbUser = getenv('VIBEDB_USER') ?: null;
                $this->dbPass = getenv('VIBEDB_PASS') ?: null;
            }
        }

        // ---------- 2) vibedb.config.php ----------
        if ($this->dsn === null) {
            $configFile = __DIR__ . '/vibedb.config.php';
            if (is_file($configFile) && is_readable($configFile)) {
                $config = require $configFile;
                if (is_array($config)) {
                    if (!empty($config['dsn'])) {
                        $this->dsn = $config['dsn'];
                    } else {
                        $host    = $config['host']    ?? null;
                        $dbname  = $config['dbname']  ?? null;
                        $charset = $config['charset'] ?? 'utf8mb4';
                        if ($host && $dbname) {
                            $this->dsn = "mysql:host={$host};dbname={$dbname};charset={$charset}";
                        }
                    }

                    $this->dbUser = $config['username'] ?? $this->dbUser;
                    $this->dbPass = $config['password'] ?? $this->dbPass;

                    if (!empty($config['options']) && is_array($config['options'])) {
                        $this->dbOptions = $config['options'] + $this->dbOptions;
                    }
                }
            }
        }
    }

    /**
     * Lazily connect if not already connected.
     */
    public function connect(): PDO
    {
        if ($this->dbh instanceof PDO) {
            return $this->dbh;
        }

        $this->loadConfig();

        $defaultOptions = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];
        $options = $this->dbOptions + $defaultOptions;

        if ($this->dsn !== null) {
            $this->dbh = new PDO(
                $this->dsn,
                $this->dbUser ?? '',
                $this->dbPass ?? '',
                $options
            );
            return $this->dbh;
        }

        // ---------- Hard-coded fallback (used only if no config found) ----------
        $fallbackDsn      = "mysql:host=localhost;dbname=abbsi_ai;charset=utf8mb4";
        $fallbackUser     = "root";
        $fallbackPassword = "root";

        $this->dbh = new PDO($fallbackDsn, $fallbackUser, $fallbackPassword, $options);
        return $this->dbh;
    }

    /* ------------------------------------------------------------------
     *  Helper: safe identifier quoting
     * ------------------------------------------------------------------ */

    protected function quoteIdentifier(string $name): string
    {
        if (!preg_match('/^[A-Za-z0-9_]+$/', $name)) {
            throw new InvalidArgumentException("Invalid identifier: {$name}");
        }
        return "`{$name}`";
    }

    /* ------------------------------------------------------------------
     *  Schema helpers
     * ------------------------------------------------------------------ */

    protected function getTableColumns(string $table): array
    {
        if (isset($this->tableColumns[$table])) {
            return $this->tableColumns[$table];
        }

        $db  = $this->connect();
        $sql = "SHOW FULL COLUMNS FROM " . $this->quoteIdentifier($table);
        $stmt = $db->query($sql);
        $cols = [];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $cols[$row['Field']] = $row;
        }

        $this->tableColumns[$table] = $cols;

        return $cols;
    }

    public function isTableColumn(string $table_name, string $column_name): bool
    {
        $cols = $this->getTableColumns($table_name);
        return isset($cols[$column_name]);
    }

    public function get_columns(string $table_name): array
    {
        return array_keys($this->getTableColumns($table_name));
    }

    public function get_cols(string $table_name): array
    {
        return array_values($this->getTableColumns($table_name));
    }

    public function columns(string $table_name): array
    {
        return $this->get_columns($table_name);
    }

    /* ------------------------------------------------------------------
     *  SELECT-list rewriting for JSON-backed "virtual" columns
     * ------------------------------------------------------------------ */

    /**
     * Split a SELECT list into expressions by commas not inside parentheses.
     */
    protected function splitSelectList(string $selectPart): array
    {
        $exprs   = [];
        $current = '';
        $depth   = 0;
        $len     = strlen($selectPart);

        for ($i = 0; $i < $len; $i++) {
            $ch = $selectPart[$i];

            if ($ch === '(') {
                $depth++;
            } elseif ($ch === ')') {
                if ($depth > 0) {
                    $depth--;
                }
            } elseif ($ch === ',' && $depth === 0) {
                $trimmed = trim($current);
                if ($trimmed !== '') {
                    $exprs[] = $trimmed;
                }
                $current = '';
                continue;
            }

            $current .= $ch;
        }

        $trimmed = trim($current);
        if ($trimmed !== '') {
            $exprs[] = $trimmed;
        }

        return $exprs;
    }

    /**
     * If the query is a simple SELECT from a single table and it includes
     * columns that are not real table columns, but the table has a JSON column,
     * rewrite those columns to be:
     *
     *   JSON_UNQUOTE(JSON_EXTRACT(`JSON`, '$.col')) AS `col` (or alias)
     *
     * Rules:
     *  - Only touch the SELECT list, never the WHERE clause.
     *  - If all selected columns are real columns, return the original SQL.
     *  - If parsing fails or query is complex (joins, multiple tables), return original SQL.
     *  - Aliases are supported, e.g. "nickname AS nick" or "u.nick nick".
     */
    protected function rewriteSelectForJson(string $sql): string
    {
        if (!preg_match('/^\s*SELECT\s+/i', $sql)) {
            return $sql;
        }

        $pattern = '/^\s*SELECT\s+(.*?)\s+FROM\s+(.+?)(\s+WHERE|\s+GROUP|\s+ORDER|\s+LIMIT|$)/is';

        $self   = $this;
        $result = preg_replace_callback(
            $pattern,
            function (array $m) use ($self) {
                $selectPart = trim($m[1]);
                $fromPart   = trim($m[2]);
                $tail       = $m[3];

                // Don't handle complex FROMs (joins, multiple tables)
                $fromLower = strtolower($fromPart);
                if (strpos($fromLower, ' join ') !== false || strpos($fromPart, ',') !== false) {
                    return $m[0];
                }

                // Extract base table name (before any alias)
                $fromTokens = preg_split('/\s+/', $fromPart);
                if (!$fromTokens || !isset($fromTokens[0])) {
                    return $m[0];
                }
                $tableToken = $fromTokens[0];
                $tableName  = trim($tableToken, '`"');

                try {
                    $columnsMeta = $self->getTableColumns($tableName);
                } catch (\Throwable $e) {
                    return $m[0];
                }

                $tableCols  = array_keys($columnsMeta);
                $hasJsonCol = in_array($self->jsonField, $tableCols, true);

                if (!$hasJsonCol) {
                    return $m[0];
                }

                // If they use *, we stay out of the way.
                if (strpos($selectPart, '*') !== false) {
                    return $m[0];
                }

                $rawCols      = $self->splitSelectList($selectPart);
                $rewritten    = [];
                $needsRewrite = false;

                foreach ($rawCols as $expr) {
                    $originalExpr = $expr;
                    $exprTrim     = trim($expr);
                    $base         = $exprTrim;
                    $aliasToken   = null;

                    // Pattern 1: "expr AS alias"
                    if (preg_match('/^(.+?)\s+AS\s+([A-Za-z0-9_`"]+)$/i', $exprTrim, $am)) {
                        $base       = trim($am[1]);
                        $aliasToken = $am[2];
                    }
                    // Pattern 2: "expr alias"
                    elseif (preg_match('/^([A-Za-z0-9_`.]+)\s+([A-Za-z0-9_`"]+)$/', $exprTrim, $am)) {
                        $base       = trim($am[1]);
                        $aliasToken = $am[2];
                    }

                    // If base contains parentheses (functions, etc.), don't touch it.
                    if (strpos($base, '(') !== false || strpos($base, ')') !== false) {
                        $rewritten[] = $originalExpr;
                        continue;
                    }

                    // Strip table prefix: t.col, `t`.`col`
                    $baseNoTable = preg_replace('/^.+\./', '', $base);
                    $colName     = trim($baseNoTable, '`"');

                    if ($colName === '' || !preg_match('/^[A-Za-z0-9_]+$/', $colName)) {
                        $rewritten[] = $originalExpr;
                        continue;
                    }

                    // Real column? Keep as-is.
                    if (in_array($colName, $tableCols, true)) {
                        $rewritten[] = $originalExpr;
                        continue;
                    }

                    // Unknown column + JSON column exists => JSON-backed virtual column
                    $needsRewrite = true;

                    $aliasName = $aliasToken ? trim($aliasToken, '`"') : $colName;

                    $jsonExpr = "JSON_UNQUOTE(JSON_EXTRACT(" .
                                $self->quoteIdentifier($self->jsonField) .
                                ", '$." . $colName . "')) AS " .
                                $self->quoteIdentifier($aliasName);

                    $rewritten[] = $jsonExpr;
                }

                if (!$needsRewrite) {
                    // All columns are real, no need to touch the SQL.
                    return $m[0];
                }

                $newSelectPart = implode(', ', $rewritten);

                return 'SELECT ' . $newSelectPart . ' FROM ' . $fromPart . $tail;
            },
            $sql,
            1
        );

        return is_string($result) ? $result : $sql;
    }

    /* ------------------------------------------------------------------
     *  Query wrappers
     * ------------------------------------------------------------------ */

    /**
     * Perform a query and return all rows as an associative array.
     * Supports JSON-backed virtual columns in SELECT list.
     */
    public function sql(string $s = "", array $params = []): array
    {
        if ($s === "") {
            return [];
        }

        $s = $this->rewriteSelectForJson($s);

        $db   = $this->connect();
        $stmt = $db->prepare($s);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Backwards-compatible name for bound queries.
     */
    public function sqlBind(string $s = "", $val = null): array
    {
        $params = [];
        if ($val !== null && !is_array($val)) {
            $params = [$val];
        } elseif (is_array($val)) {
            $params = $val;
        }

        return $this->sql($s, $params);
    }

    /**
     * Return a single row (or null) from a query.
     * Supports JSON-backed virtual columns in SELECT list.
     */
    public function sqlOne(string $s = "", array $params = []): ?array
    {
        if ($s === "") {
            return null;
        }

        $s = $this->rewriteSelectForJson($s);

        $db   = $this->connect();
        $stmt = $db->prepare($s);
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    /**
     * Return a count from a query.
     * If query already selects COUNT(*), we return that, otherwise we count rows.
     * Also supports JSON-backed virtual columns in SELECT list if applicable.
     */
    public function sqlCount(string $s = "", array $params = []): int
    {
        if ($s === "") {
            return 0;
        }

        $s = $this->rewriteSelectForJson($s);

        $db   = $this->connect();
        $stmt = $db->prepare($s);
        $stmt->execute($params);
        $results = $stmt->fetchAll(PDO::FETCH_NUM);

        if (count($results) === 0) {
            return 0;
        }

        if (count($results[0]) === 1 && is_numeric($results[0][0])) {
            return (int)$results[0][0];
        }

        return count($results);
    }

    /**
     * Execute a statement that does not return results.
     * (No JSON rewriting needed for non-SELECT queries.)
     */
    public function execute(string $s, array $params = []): void
    {
        if ($s === "") {
            return;
        }
        $db   = $this->connect();
        $stmt = $db->prepare($s);
        $stmt->execute($params);
    }

    public function executeBind(string $s, $val = null): void
    {
        $params = [];
        if ($val !== null && !is_array($val)) {
            $params = [$val];
        } elseif (is_array($val)) {
            $params = $val;
        }

        $this->execute($s, $params);
    }

    /* ------------------------------------------------------------------
     *  post() and delete() – main CRUD helpers
     * ------------------------------------------------------------------ */

    /**
     * $DB->post($POST)
     *
     * $POST:
     *  [
     *      'TABLE_NAME' => 'my_table',
     *      'id'         => 0 or missing for insert, or existing id for update,
     *      'col1'       => 'val1',
     *      'col2'       => 'val2',
     *      ...
     *  ]
     *
     * Behavior:
     *  - If id is 0/empty/missing  => INSERT
     *  - Else                      => UPDATE
     *  - Unknown columns are serialized into JSON field (if present on table)
     *  - CREATE_TIMESTAMP is auto-set on INSERT if present on table
     */
    public function post(array $POST): array
    {
        if (!isset($POST['TABLE_NAME']) || trim($POST['TABLE_NAME']) === '') {
            return ['result' => 'error', 'message' => 'Missing TABLE_NAME'];
        }

        $table = $POST['TABLE_NAME'];
        unset($POST['TABLE_NAME']);

        $id = $POST[$this->idColumn] ?? 0;
        unset($POST[$this->idColumn]);

        $isInsert = empty($id) || $id === "0" || $id === 0;

        $columnsMeta = $this->getTableColumns($table);
        $tableCols   = array_keys($columnsMeta);

        $hasCreateTs = in_array($this->createTimestampField, $tableCols, true);
        $hasJsonCol  = in_array($this->jsonField, $tableCols, true);

        $knownFields = [];
        $extraFields = [];

        foreach ($POST as $key => $value) {
            if ($key === $this->createTimestampField || $key === $this->jsonField) {
                continue;
            }

            if (in_array($key, $tableCols, true)) {
                $knownFields[$key] = $value;
            } else {
                if ($hasJsonCol) {
                    $extraFields[$key] = $value;
                }
            }
        }

        if (empty($knownFields) && (empty($extraFields) || !$hasJsonCol)) {
            return [
                'result'  => 'noop',
                'id'      => $isInsert ? null : $id,
                'message' => 'No recognized columns to insert/update.'
            ];
        }

        $db = $this->connect();

        if ($isInsert) {
            // -------------------------- INSERT ------------------------------
            $columns      = [];
            $placeholders = [];
            $params       = [];

            if ($hasCreateTs) {
                $columns[]      = $this->createTimestampField;
                $placeholders[] = ':' . $this->createTimestampField;
                $params[':' . $this->createTimestampField] = date('Y-m-d H:i:s');
            }

            foreach ($knownFields as $col => $val) {
                $columns[]      = $col;
                $ph             = ':' . $col;
                $placeholders[] = $ph;
                $params[$ph]    = $val;
            }

            if ($hasJsonCol && !empty($extraFields)) {
                $columns[]      = $this->jsonField;
                $placeholders[] = ':' . $this->jsonField;
                $params[':' . $this->jsonField] = json_encode(
                    $extraFields,
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                );
            }

            $quotedCols = array_map([$this, 'quoteIdentifier'], $columns);
            $sql        = "INSERT INTO " . $this->quoteIdentifier($table) .
                          " (" . implode(', ', $quotedCols) . ") " .
                          "VALUES (" . implode(', ', $placeholders) . ")";

            $stmt = $db->prepare($sql);
            $stmt->execute($params);

            $newId = (int)$db->lastInsertId();

            return [
                'result' => 'insert',
                'id'     => $newId,
            ];
        } else {
            // -------------------------- UPDATE ------------------------------
            if (!ctype_digit((string)$id)) {
                return [
                    'result'  => 'error',
                    'message' => 'Invalid id supplied for update.'
                ];
            }

            $sets   = [];
            $params = [];

            foreach ($knownFields as $col => $val) {
                $ph       = ':' . $col;
                $sets[]   = $this->quoteIdentifier($col) . " = " . $ph;
                $params[$ph] = $val;
            }

            if ($hasJsonCol && !empty($extraFields)) {
                $sets[] = $this->quoteIdentifier($this->jsonField) . " = :" . $this->jsonField;
                $params[':' . $this->jsonField] = json_encode(
                    $extraFields,
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                );
            }

            if (empty($sets)) {
                return [
                    'result'  => 'noop',
                    'id'      => $id,
                    'message' => 'No recognized columns to update.'
                ];
            }

            $params[':id'] = (int)$id;

            $sql = "UPDATE " . $this->quoteIdentifier($table) .
                   " SET " . implode(', ', $sets) .
                   " WHERE " . $this->quoteIdentifier($this->idColumn) . " = :id";

            $stmt = $db->prepare($sql);
            $stmt->execute($params);

            return [
                'result' => 'update',
                'id'     => (int)$id,
            ];
        }
    }

    /**
     * Delete a record given TABLE_NAME and id in a $POST-style array.
     *
     * $DB->delete(['TABLE_NAME' => 'my_table', 'id' => 123]);
     */
    public function delete(array $POST): array
    {
        if (!isset($POST['TABLE_NAME']) || trim($POST['TABLE_NAME']) === '') {
            return ['result' => 'error', 'message' => 'Missing TABLE_NAME'];
        }
        if (!isset($POST[$this->idColumn]) || trim((string)$POST[$this->idColumn]) === '') {
            return ['result' => 'error', 'message' => 'Missing id'];
        }

        $table = $POST['TABLE_NAME'];
        $id    = $POST[$this->idColumn];

        if (!ctype_digit((string)$id)) {
            return ['result' => 'error', 'message' => 'Invalid id'];
        }

        $db   = $this->connect();
        $sql  = "DELETE FROM " . $this->quoteIdentifier($table) .
                " WHERE " . $this->quoteIdentifier($this->idColumn) . " = :id";
        $stmt = $db->prepare($sql);
        $stmt->execute([':id' => (int)$id]);

        return [
            'result' => 'delete',
            'id'     => (int)$id,
        ];
    }
}
