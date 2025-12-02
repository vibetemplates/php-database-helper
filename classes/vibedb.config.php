<?php
// vibedb.config.php
// This file returns an array with DB connection info.

return [
    // Full DSN takes priority if set.
    // Example: 'mysql:host=localhost;dbname=vibe_templates;charset=utf8mb4'
    'dsn'      => 'mysql:host=localhost;dbname=vibe_templates;charset=utf8mb4',

    // Or you could split it out (dsn wins if present)
    'host'     => 'localhost',
    'dbname'   => 'vibe_templates',
    'charset'  => 'utf8mb4',

    'username' => 'vibe_templates',
    'password' => 'TestPassword@1234',

    // Optional PDO options (merged with defaults)
    'options'  => [
        // You can leave this empty; defaults are set in the class.
    ],
];

