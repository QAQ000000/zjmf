<?php

// A real loopback TLS endpoint. Never forwards requests or logs request bodies.
[$script, $mode, $directory] = $argv;
$log = $directory.'/events.jsonl';
$record = static function (array $event) use ($log): void {
    file_put_contents($log, json_encode($event, JSON_THROW_ON_ERROR)."\n", FILE_APPEND | LOCK_EX);
};

$key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
$csr = openssl_csr_new(['commonName' => 'localhost'], $key, ['digest_alg' => 'sha256']);
$certificate = openssl_csr_sign($csr, null, $key, 1, ['digest_alg' => 'sha256']);
openssl_x509_export_to_file($certificate, $directory.'/certificate.pem');
openssl_pkey_export_to_file($key, $directory.'/key.pem');
chmod($directory.'/key.pem', 0600);

$context = stream_context_create(['ssl' => [
    'local_cert' => $directory.'/certificate.pem', 'local_pk' => $directory.'/key.pem',
    'verify_peer' => false, 'allow_self_signed' => true,
]]);
$server = stream_socket_server('tcp://127.0.0.1:0', $errno, $error, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $context);
if ($server === false) {
    throw new RuntimeException('Loopback TLS listener failed: '.$error);
}
$address = stream_socket_get_name($server, false);
fwrite(STDOUT, json_encode(['url' => 'https://'.$address], JSON_THROW_ON_ERROR)."\n");
fflush(STDOUT);

// Read supported_versions from the ClientHello without consuming its bytes,
// so PHP/OpenSSL can subsequently perform the real TLS handshake.
$offersTls13 = static function ($client): bool {
    $deadline = microtime(true) + 2;
    do {
        $record = stream_socket_recvfrom($client, 65535, STREAM_PEEK);
        if ($record === false || $record === '') {
            throw new RuntimeException('ClientHello was not received.');
        }
        if (strlen($record) >= 5) {
            $length = unpack('n', substr($record, 3, 2))[1] + 5;
            if (strlen($record) >= $length) {
                break;
            }
        }
        usleep(1000);
    } while (microtime(true) < $deadline);
    if (strlen($record) < ($length ?? PHP_INT_MAX) || ord($record[0]) !== 22) {
        throw new RuntimeException('Incomplete TLS handshake record.');
    }
    $hello = substr($record, 5);
    if (ord($hello[0]) !== 1) {
        throw new RuntimeException('Expected a TLS ClientHello.');
    }
    $offset = 38; // Handshake header, legacy version and random.
    $offset += 1 + ord($hello[$offset]);
    $offset += 2 + unpack('n', substr($hello, $offset, 2))[1];
    $offset += 1 + ord($hello[$offset]);
    $extensionsEnd = $offset + 2 + unpack('n', substr($hello, $offset, 2))[1];
    $offset += 2;
    while ($offset + 4 <= $extensionsEnd) {
        ['type' => $type, 'length' => $size] = unpack('ntype/nlength', substr($hello, $offset, 4));
        $offset += 4;
        if ($type === 43) {
            for ($version = $offset + 1; $version + 1 < $offset + $size; $version += 2) {
                if (substr($hello, $version, 2) === "\x03\x04") {
                    return true;
                }
            }
            return false;
        }
        $offset += $size;
    }
    return false;
};

$connections = 0;
$deadline = microtime(true) + 20;
while (microtime(true) < $deadline) {
    $client = @stream_socket_accept($server, 0.2);
    if ($client === false) {
        continue;
    }
    stream_set_timeout($client, 3);
    $connections++;
    $tls13 = $offersTls13($client);
    $reject = ($mode === 'tls12_only' && $tls13)
        || ($mode === 'redirect_failure' && $connections > 1);
    $record(['event' => 'connection', 'tls13_offered' => $tls13, 'rejected' => $reject]);
    if ($reject) {
        // EOF during ClientHello reproduces libcurl/OpenSSL's errno 35.
        fclose($client);
        continue;
    }

    $crypto = $mode === 'tls12_only' ? STREAM_CRYPTO_METHOD_TLSv1_2_SERVER : STREAM_CRYPTO_METHOD_TLS_SERVER;
    if (!@stream_socket_enable_crypto($client, true, $crypto)) {
        $record(['event' => 'fixture_error', 'reason' => 'TLS handshake did not complete']);
        fclose($client);
        continue;
    }
    $requestLine = trim((string) fgets($client));
    [$method, $target] = explode(' ', $requestLine, 3);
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
    $protocol = stream_get_meta_data($client)['crypto']['protocol'];
    $record([
        'event' => 'request', 'method' => $method, 'path' => parse_url($target, PHP_URL_PATH),
        'body_sha256' => hash('sha256', $body), 'protocol' => $protocol,
    ]);
    $content = json_encode(['status' => 200, 'fixture' => [
        'method' => $method, 'target' => $target, 'body_sha256' => hash('sha256', $body),
        'content_type' => $headers['content-type'] ?? '', 'marker' => $headers['x-fixture-marker'] ?? '',
    ]], JSON_THROW_ON_ERROR);
    $status = $mode === 'http_error' ? '503 Service Unavailable' : '200 OK';
    $extra = '';
    if ($mode === 'redirect_failure') {
        $status = '302 Found';
        $extra = 'Location: https://'.$address."/failed-target\r\n";
    }
    fwrite($client, 'HTTP/1.1 '.$status."\r\nContent-Type: application/json\r\n"
        .$extra.'Content-Length: '.strlen($content)."\r\nConnection: close\r\n\r\n".$content);
    fclose($client);
}
fclose($server);
