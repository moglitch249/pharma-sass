<?php
require 'vendor/autoload.php';
$dotenv = Dotenv\Dotenv::createImmutable(__DIR__);
$dotenv->load();
$cfg = require 'config/app.php';
$db = $cfg['db'];
$dsn = sprintf('mysql:host=%s;port=%s;dbname=%s', $db['host'], $db['port'], $db['name']);
$pdo = new PDO($dsn, $db['user'], $db['password']);

$stmt = $pdo->query('DESCRIBE subscription_plans');
print_r($stmt->fetchAll(PDO::FETCH_ASSOC));

$stmt = $pdo->query('SELECT * FROM subscription_plans');
print_r($stmt->fetchAll(PDO::FETCH_ASSOC));
