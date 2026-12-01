<?php
require_once 'vendor/autoload.php';
$dotenv = Dotenv\Dotenv::createImmutable(__DIR__);
$dotenv->load();
$cfg = require 'config/app.php';
$db = $cfg['db'];
$dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $db['host'], $db['port'], $db['name']);
$pdo = new PDO($dsn, $db['user'], $db['password'], $db['options']);

$stmt = $pdo->query("SELECT p.name FROM permissions p JOIN role_permissions rp ON rp.permission_id = p.id WHERE rp.role_id = 1");
$perms = $stmt->fetchAll(PDO::FETCH_COLUMN);
print_r($perms);
