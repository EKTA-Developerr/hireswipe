<?php
/* Regenerates database.sql  (schema + industries + sample data).   Run:  php tools/make_sample_sql.php
   The sample data is the same as seed_demo.php. Copy demo_assets/* into uploads/ by opening seed_demo.php once,
   or just import this file and then open seed_demo.php (it is safe to run twice). */
chdir(__DIR__ . '/..');
require 'config.php';
require 'seed_lib.php';
$q = fn($v) => $v === null ? 'NULL' : "'" . str_replace(["\\", "'"], ["\\\\", "''"], (string)$v) . "'";
$out = "-- HireSwipe database (MySQL / MariaDB): tables + industries list + sample data.\n"
     . "-- The app also creates the tables by itself on first page load, so importing is optional.\n"
     . "-- Sample logins (password demo123): employer@demo.local, employer2@demo.local, both@demo.local, demo1@demo.local ... demo8@demo.local\n"
     . "-- Sample pictures / logos / CV live in demo_assets/ - open seed_demo.php once to copy them into uploads/.\n"
     . "CREATE DATABASE IF NOT EXISTS hireswipe CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;\nUSE hireswipe;\nSET NAMES utf8mb4;\n\n";
foreach (db_schema() as $s) $out .= $s . ";\n\n";
foreach (INDUSTRY_LIST() as $n) $out .= 'INSERT IGNORE INTO industries (name) VALUES (' . $q($n) . ");\n";
$out .= "\n";
$spec = db_spec(); $demo = demo_dataset();
foreach ($demo as $t => $rows) {
    foreach ($rows as $r) {
        $cols = $spec[$t]['map']($r, null); $cols['data'] = json_encode($r, EKTA_JSON);
        $out .= "INSERT IGNORE INTO $t (" . implode(', ', array_keys($cols)) . ') VALUES (' . implode(', ', array_map($q, $cols)) . ");\n";
    }
    $out .= "\n";
}
file_put_contents('database.sql', $out);
echo "database.sql written (" . strlen($out) . " bytes)\n";
