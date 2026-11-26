<?php

// Standalone loopback upstream: it never boots Laravel or accesses a database.
$path = '/'.ltrim(explode('?', $_SERVER['REQUEST_URI'], 2)[0], '/');
if ($path === '/__ready') {
    echo 'zjmf-host-save-fixture';
    return;
}

file_put_contents(getenv('ZJMF_SAVE_TEST_LOG'), json_encode([
    'method' => $_SERVER['REQUEST_METHOD'],
    'path' => $path,
    'body' => $_POST,
    'authorization' => $_SERVER['HTTP_AUTHORIZATION'] ?? '',
], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).PHP_EOL, FILE_APPEND);
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $path === '/zjmf_api_login') {
    if ($_POST !== [
        'username' => 'save-test@example.invalid',
        'password' => 'upstream-save-test-password',
    ]) {
        echo json_encode(['status' => 400, 'msg' => 'Unexpected test credentials']);
    } elseif (getenv('ZJMF_SAVE_TEST_SCENARIO') === 'auth') {
        echo json_encode(['status' => 400, 'msg' => '鉴权失败：模拟上游拒绝']);
    } else {
        echo json_encode(['status' => 200, 'jwt' => 'upstream-save-test-token']);
    }
    return;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $path === '/host/setdownstream'
    && ($_SERVER['HTTP_AUTHORIZATION'] ?? '') === 'Bearer upstream-save-test-token') {
    echo json_encode(['status' => 406, 'msg' => '产品ID错误']);
    return;
}

http_response_code(404);
echo json_encode(['status' => 404, 'msg' => 'Unexpected test request']);
