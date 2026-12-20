<?php
/* =====================================================================
   DATABASE SETTINGS  -  change these to match your MySQL / MariaDB server.
   XAMPP / WAMP default: user "root" with an EMPTY password (already set below).
   The database and all tables are created automatically on the first page load.
   (Or import database.sql by hand in phpMyAdmin.)
   ===================================================================== */
function EKTA_DB() {
    $pass = getenv('EKTA_DB_PASS');
    return [
        'host' => getenv('EKTA_DB_HOST') ?: '127.0.0.1',
        'port' => getenv('EKTA_DB_PORT') ?: '3306',
        'name' => getenv('EKTA_DB_NAME') ?: 'hireswipe',
        'user' => getenv('EKTA_DB_USER') ?: 'root',
        'pass' => $pass === false ? '' : $pass,
    ];
}
