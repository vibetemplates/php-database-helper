<?php
// example_users.php
//
// Example usage of VIBEDB with a `users` table:
//
// CREATE TABLE `users` (
//   `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
//   `CREATE_TIMESTAMP` DATETIME NOT NULL,
//   `JSON`             TEXT NULL,
//   `first_name`       VARCHAR(100) NOT NULL,
//   `last_name`        VARCHAR(100) NOT NULL,
//   `email`            VARCHAR(255) NOT NULL,
//   `address`          VARCHAR(255),
//   `city`             VARCHAR(100),
//   `state`            VARCHAR(50),
//   `zip`              VARCHAR(20),
//   `phone`            VARCHAR(50),
//   PRIMARY KEY (`id`)
// ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

require_once __DIR__ . '/class.VIBEDB.php';

$DB = new VIBEDB();

// 1. INSERT a new user
$insertResult = $DB->post('users', [
    'first_name' => 'Alice',
    'last_name'  => 'Smith',
    'email'      => 'alice@example.com',
    'address'    => '123 Main St',
    'city'       => 'Chicago',
    'state'      => 'IL',
    'zip'        => '60601',
    'phone'      => '555-111-2222',

    // Extra fields (will be stored in JSON column)
    'nickname'   => 'Ali',
    'vip_level'  => 'gold',
]);

$newUserId = $insertResult['id'] ?? null;

echo "Inserted user id: " . $newUserId . PHP_EOL;

// 2. UPDATE the user
$updateResult = $DB->post('users', [
    'id'         => $newUserId,
    'phone'      => '555-999-0000',
    'vip_level'  => 'platinum', // stays in JSON
]);

echo "Updated user id: " . $updateResult['id'] . PHP_EOL;

// 3. QUERY users (including virtual JSON columns)
$rows = $DB->sql("
    SELECT
        id,
        first_name,
        last_name,
        nickname,      -- virtual column from JSON
        vip_level      -- virtual column from JSON
    FROM users
    ORDER BY id DESC
    LIMIT 10
");

echo "\nLast 10 users:\n";
foreach ($rows as $row) {
    echo sprintf(
        "[%d] %s %s (nickname: %s, vip: %s)\n",
        $row['id'],
        $row['first_name'],
        $row['last_name'],
        $row['nickname'] ?? '',
        $row['vip_level'] ?? ''
    );
}

// 4. Get a single user
$user = $DB->sqlOne("
    SELECT id, first_name, last_name, nickname
    FROM users
    WHERE id = ?
", [$newUserId]);

echo "\nSingle user:\n";
print_r($user);

// 5. DELETE the user
$deleteResult = $DB->delete('users', $newUserId);

echo "\nDeleted user id: " . $deleteResult['id'] . PHP_EOL;
