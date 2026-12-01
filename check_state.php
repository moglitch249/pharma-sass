<?php
require 'vendor/autoload.php';
$dotenv = Dotenv\Dotenv::createImmutable(__DIR__);
$dotenv->load();

$cfg = require 'config/app.php';
$db = $cfg['db'];
$pdo = new PDO("mysql:host={$db['host']};dbname={$db['name']}", $db['user'], $db['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

$stmt = $pdo->query('SELECT * FROM users WHERE email = "admin@mrsudani.com"');
print_r($stmt->fetchAll(PDO::FETCH_ASSOC));

$stmt = $pdo->query("SELECT * FROM pharmacies WHERE slug LIKE 'elazbay%'");
print_r($stmt->fetchAll(PDO::FETCH_ASSOC));
