<?php
// example_users.php

// CREATE TABLE `users` (
//  `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
//  `CREATE_TIMESTAMP` DATETIME NOT NULL,
//  `JSON`             TEXT NULL,
//  `first_name`       VARCHAR(100) NOT NULL,
//  `last_name`        VARCHAR(100) NOT NULL,
//  `email`            VARCHAR(255) NOT NULL,
//  `address`          VARCHAR(255) NULL,
//  `city`             VARCHAR(100) NULL,
//  `state`            VARCHAR(50)  NULL,
//  `zip`              VARCHAR(20)  NULL,
//  `phone`            VARCHAR(50)  NULL,
//  PRIMARY KEY (`id`)
//) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

// Turn on error reporting for demo purposes
ini_set('display_errors', 1);
error_reporting(E_ALL);

// Include your VIBEDB class
require_once __DIR__ . '/class.VIBEDB.php';

// Create DB object (it will read env/vibedb.config.php/fallback)
$DB = new VIBEDB();

echo "<pre>";

// ---------------------------------------------------------------------
// 1. INSERT a new user
// ---------------------------------------------------------------------

$insertPost = [
    'TABLE_NAME' => 'users',
    'first_name' => 'John',
    'last_name'  => 'Doe',
    'email'      => 'john.doe@example.com',
    'address'    => '123 Main St',
    'city'       => 'Chicago',
    'state'      => 'IL',
    'zip'        => '60601',
    'phone'      => '555-123-4567',

    // This field does NOT exist in the table, so it will go into JSON
    'preferred_contact_method' => 'email',
];

$insertResult = $DB->post($insertPost);

echo "INSERT result:\n";
print_r($insertResult);

if ($insertResult['result'] !== 'insert') {
    echo "Insert failed or no-op, stopping.\n";
    exit;
}

$userId = $insertResult['id'];
echo "New user ID: {$userId}\n\n";

// ---------------------------------------------------------------------
// 2. UPDATE the same user
// ---------------------------------------------------------------------

$updatePost = [
    'TABLE_NAME' => 'users',
    'id'         => $userId,           // Non-zero id => UPDATE
    'first_name' => 'Johnathan',       // Change first name
    'phone'      => '555-987-6543',    // Change phone

    // Another unknown field to demonstrate JSON update
    'favorite_color' => 'Blue',
];

$updateResult = $DB->post($updatePost);

echo "UPDATE result:\n";
print_r($updateResult);
echo "\n";

// ---------------------------------------------------------------------
// 3. QUERY: get a single user by id
// ---------------------------------------------------------------------

$sql  = "SELECT * FROM users WHERE id = ?";
$user = $DB->sqlOne($sql, [$userId]);

echo "Queried user (sqlOne):\n";
print_r($user);
echo "\n";

if (!empty($user['JSON'])) {
    echo "Decoded JSON column:\n";
    $jsonData = json_decode($user['JSON'], true);
    print_r($jsonData);
    echo "\n";
}

// ---------------------------------------------------------------------
// 4. QUERY: get all users
// ---------------------------------------------------------------------

$allUsers = $DB->sql("SELECT * FROM users ORDER BY id DESC");

echo "All users (sql):\n";
foreach ($allUsers as $u) {
    echo "ID {$u['id']}: {$u['first_name']} {$u['last_name']} ({$u['email']})\n";
}
echo "\n";

// ---------------------------------------------------------------------
// 5. DELETE the user
// ---------------------------------------------------------------------

$deletePost = [
    'TABLE_NAME' => 'users',
    'id'         => $userId,
];

$deleteResult = $DB->delete($deletePost);

echo "DELETE result:\n";
print_r($deleteResult);
echo "\n";

// Verify delete
$deletedUser = $DB->sqlOne("SELECT * FROM users WHERE id = ?", [$userId]);
echo "User after delete (should be null):\n";
var_dump($deletedUser);

echo "</pre>";

