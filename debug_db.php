<?php
require 'vendor/autoload.php';
$dotenv = Dotenv\Dotenv::createImmutable(__DIR__);
$dotenv->load();

$app = new App\Core\App();
$sa = new App\Modules\SuperAdmin();

$request = new App\Core\Request();
$request_reflection = new ReflectionClass($request);
$body_prop = $request_reflection->getProperty('body');
$body_prop->setAccessible(true);
$body_prop->setValue($request, [
    'name' => 'elazbay pharma',
    'owner_name' => 'ahmed khalid',
    'owner_email' => 'admin@mrsudani.com',
    'owner_password' => '12345678',
    'plan_id' => 1
]);

try {
    $sa->createPharmacy($request);
} catch (\Throwable $e) {
    echo "EXCEPTION: " . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n";
}
