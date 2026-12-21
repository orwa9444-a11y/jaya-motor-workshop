<?php
// Copy this file to config.php and edit it. config.php is ignored by git.
return [
    'db' => [
        'driver' => 'mysql',          // 'mysql' for XAMPP / MySQL / MariaDB
        'host'   => '127.0.0.1',
        'port'   => 3306,
        'name'   => 'cwsts',
        'user'   => 'root',           // XAMPP default
        'pass'   => '',               // XAMPP default is an empty password
        'path'   => __DIR__ . '/database/test.sqlite', // only used when driver is 'sqlite' (automated tests)
    ],
    'slots'    => ['09:00','10:00','11:00','12:00','14:00','15:00','16:00','17:00'],
    'bays'     => 3,
];
