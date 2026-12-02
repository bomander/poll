<?php

// Webbrotens index.php (public_html/enkat/index.php). Registrets deploymotor
// kopierar filen dit vid varje release (release.public_index). Releasen som
// körs är den som apps/enkat/current pekar på, två steg upp från webbroten.

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

$appPath = dirname(__DIR__, 2).'/apps/enkat/current';

if (file_exists($maintenance = $appPath.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $appPath.'/vendor/autoload.php';

/** @var Application $app */
$app = require_once $appPath.'/bootstrap/app.php';

$app->handleRequest(Request::capture());
