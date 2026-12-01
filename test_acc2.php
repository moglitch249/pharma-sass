<?php
require 'app/Core/App.php';
require 'app/Core/Database.php';
require 'app/Core/Auth.php';
require 'app/Core/Request.php';
require 'app/Core/Response.php';
require 'app/Modules/Accounting.php';

$cfg = require 'config/app.php';
\App\Core\Database::init($cfg['db']);
$_SESSION['tenant'] = ['id' => 1];

$req = new \App\Core\Request();
$acc = new \App\Modules\Accounting();
$acc->getAccounts($req);
