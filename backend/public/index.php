<?php

declare(strict_types=1);

/*
 * Front controller: every request is routed through here.
 * Dev server:  php -S localhost:8000 -t public public/index.php
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use App\App;
use App\Config;
use App\Http\Request;

Config::load(dirname(__DIR__) . '/.env');

ini_set('display_errors', '0');   // errors are returned as JSON, never as HTML

App::handle(Request::fromGlobals())->send();
