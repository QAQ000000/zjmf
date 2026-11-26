<?php

// Only dummy credentials are accepted by this loopback integration fixture.
$path = '/'.ltrim(explode('?', $_SERVER['REQUEST_URI'], 2)[0], '/');
if ($path === '/__ready') {
    echo 'credential-upstream-fixture';
    return;
}

header('Content-Type: application/json');
if ($path === '/zjmf_api_login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_POST['username'] ?? null) === 'credential-test@example.invalid'
        && ($_POST['password'] ?? null) === 'credential&+=中文') {
        echo json_encode(['status' => 200, 'jwt' => 'credential-fixture-token']);
    } else {
        echo json_encode(['status' => 400, 'msg' => 'Fixture credential mismatch']);
    }
    return;
}

if ($path === '/cart/all' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    echo json_encode(($_SERVER['HTTP_AUTHORIZATION'] ?? null) === 'Bearer credential-fixture-token'
        ? ['status' => 200, 'data' => ['count' => 37]]
        : ['status' => 405, 'msg' => 'Fixture token mismatch']);
    return;
}

http_response_code(404);
echo json_encode(['status' => 404]);
