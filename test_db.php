<?php
$cfg = require 'config/app.php';
$pdo = new PDO($cfg['db']['dsn'], $cfg['db']['user'], $cfg['db']['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$stmt = $pdo->query("SELECT table_name FROM information_schema.tables WHERE table_schema='public'");
print_r($stmt->fetchAll(PDO::FETCH_COLUMN));
