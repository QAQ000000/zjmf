<?php

// Dispatches one admin async callback through the real HTTP kernel with an
// empty JSON body. The legacy handlers authenticate their payload with a
// sign/token in the body and terminate with exit("fail") before any business
// handling; a missing signature must take that path, not raise a PHP warning.
require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$endpoint = $argv[1] ?? '';
$request = \Illuminate\Http\Request::create('/admin/'.$endpoint, 'POST', [], [], [],
    ['CONTENT_TYPE' => 'application/json'], '{}');

$controller = (new \ReflectionClass(\App\Http\Controllers\Admin\PublicController::class))
    ->newInstanceWithoutConstructor();
$app->instance(\App\Http\Controllers\Admin\PublicController::class, $controller);

$response = $app->make(\Illuminate\Contracts\Http\Kernel::class)->handle($request);
echo $response->getContent();
