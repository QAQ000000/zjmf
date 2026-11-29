<?php

// An isolated loopback server: never loads the application or forwards traffic.
$certificate = $argv[1] ?? null;
$context = stream_context_create($certificate === null ? [] : ['ssl' => ['local_cert' => $certificate]]);
$server = stream_socket_server(($certificate === null ? 'tcp' : 'tls').'://127.0.0.1:0', $errno, $error, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $context);
if ($server === false) {
    throw new RuntimeException('Loopback HTTP listener failed: '.$error);
}
fwrite(STDOUT, json_encode(['url' => ($certificate === null ? 'http' : 'https').'://'.stream_socket_get_name($server, false)], JSON_THROW_ON_ERROR)."\n");
fflush(STDOUT);

$respond = static function ($client, string $content, string $status = '200 OK', array $extra = []): void {
    $headers = "Content-Type: application/json\r\nConnection: close\r\n";
    foreach ($extra as $name => $value) {
        $headers .= $name.': '.$value."\r\n";
    }
    fwrite($client, 'HTTP/1.1 '.$status."\r\n".$headers.'Content-Length: '.strlen($content)."\r\n\r\n".$content);
    fclose($client);
};

$barriers = [];
$pending = [];
while (true) {
    $client = @stream_socket_accept($server, 0.2);
    if ($client === false) {
        continue;
    }
    stream_set_timeout($client, 2);
    $line = fgets($client);
    if ($line === false) {
        fclose($client);
        continue;
    }
    [$method, $target] = explode(' ', trim($line), 3);
    $headers = [];
    while (($line = fgets($client)) !== false && trim($line) !== '') {
        [$name, $value] = explode(':', $line, 2);
        $headers[strtolower($name)] = trim($value);
    }
    $body = '';
    $length = (int) ($headers['content-length'] ?? 0);
    while (strlen($body) < $length && !feof($client)) {
        $part = fread($client, $length - strlen($body));
        if ($part === false || $part === '') {
            break;
        }
        $body .= $part;
    }
    $data = ['method' => $method, 'target' => $target, 'body' => $body, 'headers' => $headers];
    $path = parse_url($target, PHP_URL_PATH);
    if ($path === '/barrier') {
        parse_str(parse_url($target, PHP_URL_QUERY) ?? '', $query);
        $group = $query['group'];
        $barriers[$group][] = [$client, $data];
        // A sequential implementation cannot get a response to its first request.
        if (count($barriers[$group]) === 2) {
            foreach ($barriers[$group] as [$socket, $request]) {
                $respond($socket, json_encode($request + ['concurrent' => true], JSON_THROW_ON_ERROR));
            }
            unset($barriers[$group]);
        }
    } elseif ($path === '/hang') {
        $pending[] = $client;
    } elseif ($path === '/disconnect') {
        fclose($client);
    } elseif ($path === '/invalid-json') {
        $respond($client, 'not-json');
    } elseif ($path === '/scalar') {
        $respond($client, '0');
    } elseif ($path === '/http-error') {
        $respond($client, '{"upstream":"unavailable"}', '503 Service Unavailable');
    } elseif ($path === '/redirect') {
        $respond($client, '', '302 Found', ['Location' => '/echo']);
    } elseif (in_array($path, ['/xunhu-signed/payment/query.html', '/xunhu-invalid/payment/query.html'], true)) {
        $result = ['errcode' => 0, 'marker' => 'isolated-fixture'];
        $result['hash'] = str_starts_with($path, '/xunhu-signed/')
            ? md5('errcode=0&marker=isolated-fixturelocal-fixture-secret') : 'nonmatching-fixture-signature';
        $respond($client, json_encode($result, JSON_THROW_ON_ERROR));
    } else {
        $respond($client, json_encode($data, JSON_THROW_ON_ERROR));
    }
}
