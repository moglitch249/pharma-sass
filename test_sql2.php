<?php
require 'vendor/autoload.php';
$dotenv = Dotenv\Dotenv::createImmutable(__DIR__);
$dotenv->load();

try {
    $cfg = require "config/app.php";
    $db = $cfg["db"];
    $pdo = new PDO("mysql:host={$db['host']};dbname={$db['name']}", $db['user'], $db['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec("START TRANSACTION");
    $pdo->prepare("INSERT INTO pharmacies (name, slug, status) VALUES (?,?,?)")->execute(["Test", "test-slug-".time(), "active"]);
    $pid = $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO roles (pharmacy_id, name, description, is_system) VALUES (?,?,?,?)")->execute([$pid, "owner", "desc", 1]);
    $rid = $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO branches (pharmacy_id, name, is_active) VALUES (?,?,?)")->execute([$pid, "Branch", 1]);
    $pdo->prepare("INSERT INTO users (pharmacy_id, role_id, name, email, password_hash, status) VALUES (?,?,?,?,?,?)")->execute([$pid, $rid, "Name", "email".time()."@x.com", "hash", "active"]);
    $pdo->prepare("INSERT INTO subscriptions (pharmacy_id, plan_id, starts_at, ends_at, status) VALUES (?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP + INTERVAL 1 YEAR, ?)")->execute([$pid, 1, "active"]);
    $pdo->exec("ROLLBACK");
    echo "SUCCESS\n";
} catch (Throwable $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
}
