<?php
$config = require 'config/app.php';
require 'app/Core/Database.php';
$db = App\Core\Database::getInstance($config['db']);
try {
    print_r($db->rows('SELECT e.*, br.name AS branch_name, u.name AS user_name FROM expenses e LEFT JOIN branches br ON br.id = e.branch_id LEFT JOIN users u ON u.id = e.user_id WHERE e.pharmacy_id = 1'));
} catch (\Throwable $t) {
    echo $t->getMessage();
}
