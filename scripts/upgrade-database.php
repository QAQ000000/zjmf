#!/usr/bin/env php
<?php

use Symfony\Component\Console\Input\ArgvInput;

define('LARAVEL_START', microtime(true));
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$arguments = $argv;
array_splice($arguments, 1, 0, ['zjmf:upgrade-database']);
exit($app->handleCommand(new ArgvInput($arguments)));
