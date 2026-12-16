<?php
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
define('LARAVEL_START', microtime(true));
if (file_exists($m = __DIR__.'/storyboard/storage/framework/maintenance.php')) { require $m; }
require __DIR__.'/storyboard/vendor/autoload.php';
$app = require_once __DIR__.'/storyboard/bootstrap/app.php';
$app->handleRequest(Request::capture());
