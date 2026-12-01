<?php
require 'vendor/autoload.php';
$dotenv = Dotenv\Dotenv::createImmutable(__DIR__);
$dotenv->load();
$app = new App\Core\App();
$sa = new App\Modules\SuperAdmin();
try {
    $sa->subscriptions(new App\Core\Request());
} catch (\Throwable $e) {
    echo $e->getMessage() . "\n" . $e->getTraceAsString() . "\n";
}
