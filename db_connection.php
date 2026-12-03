<?php

// Read database settings from config.ini
$config = parse_ini_file(__DIR__ . '/config.ini');

// Build the database connection address
$dsn = "mysql:host={$config['DB_HOST']};port={$config['DB_PORT']};dbname={$config['DB_NAME']};charset=utf8mb4";

// Connect to MariaDB
$pdo = new PDO($dsn, $config['DB_USER'], $config['DB_PASS']);

// Report database errors clearly during development
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// to prevent collation errors in string comparisons
$pdo->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');
