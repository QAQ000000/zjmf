<?php

// Loopback-only SMTP sink; captures synthetic test mail and never relays it.
$server = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
if ($server === false) {
    throw new RuntimeException($error, $errno);
}
fwrite(STDOUT, json_encode(['port' => (int) substr(strrchr(stream_socket_get_name($server, false), ':'), 1)])."\n");
$client = stream_socket_accept($server, 15);
if ($client === false) {
    exit(1);
}
stream_set_timeout($client, 10);
$capture = ['authenticated' => false, 'recipients' => [], 'message' => ''];
$data = false;
fwrite($client, "220 fixture.local ESMTP\r\n");
while (($line = fgets($client)) !== false) {
    if ($data) {
        if ($line === ".\r\n") {
            $data = false;
            file_put_contents($argv[1], json_encode($capture, JSON_THROW_ON_ERROR));
            fwrite($client, "250 accepted\r\n");
        } else {
            $capture['message'] .= str_starts_with($line, '..') ? substr($line, 1) : $line;
        }
        continue;
    }
    $command = strtoupper(strtok(trim($line), ' '));
    if ($command === 'EHLO') {
        fwrite($client, "250-fixture.local\r\n250 AUTH PLAIN\r\n");
    } elseif ($command === 'AUTH') {
        $parts = explode(' ', trim($line));
        $credentials = base64_decode($parts[2] ?? '', true);
        if ($credentials === '') {
            fwrite($client, "334 \r\n");
            $credentials = base64_decode(trim(fgets($client)), true);
        }
        $capture['authenticated'] = $credentials === "\0fixture\0synthetic-mail-password";
        fwrite($client, $capture['authenticated'] ? "235 authenticated\r\n" : "535 rejected\r\n");
    } elseif ($command === 'MAIL' || $command === 'RCPT') {
        if ($command === 'RCPT') $capture['recipients'][] = trim($line);
        fwrite($client, "250 accepted\r\n");
    } elseif ($command === 'DATA') {
        $data = true;
        fwrite($client, "354 send message\r\n");
    } elseif ($command === 'QUIT') {
        fwrite($client, "221 closing\r\n");
        break;
    } else {
        fwrite($client, "250 ok\r\n");
    }
}
fclose($client);
fclose($server);
