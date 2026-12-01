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
    'name' => 'elazbay pharma 2',
    'owner_name' => 'ahmed khalid',
    'owner_email' => 'admin2@mrsudani.com',
    'owner_password' => '12345678',
    'plan_id' => 1
]);

try {
    ob_start();
    $sa->createPharmacy($request);
    $out = ob_get_clean();
    echo "OUTPUT:\n" . $out;
} catch (\Throwable $e) {
    echo "EXCEPTION: " . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n";
}
