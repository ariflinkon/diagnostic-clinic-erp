<?php

/*
 * Goes to public_html/diagnostic/index.php. The application stays outside the web root, in the folder diagnostic-app beside public_html.
 */

use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

$app = getenv('DIAGNOSTIC_APP') ?: dirname(__DIR__, 2).'/diagnostic-app';

if (file_exists($maintenance = $app.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $app.'/vendor/autoload.php';

(require_once $app.'/bootstrap/app.php')->handleRequest(Request::capture());
