<?php

/*
 * A storage endpoint that hangs mid-response, run as a child process by StorageEndpoint::stallingMidBody().
 * It prints its port, answers each request with 200 and a Content-Length of $argv[2] bytes,
 * sends only the first $argv[1] of them, then goes silent until it is killed.
 */

$sent = (int) ($argv[1] ?? 0);
$declared = (int) ($argv[2] ?? $sent * 2);

$server = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
if ($server === false) {
    fwrite(STDERR, "listen failed: {$error}\n");
    exit(1);
}

echo parse_url('tcp://'.stream_socket_get_name($server, false), PHP_URL_PORT), "\n";
fflush(STDOUT);

$open = [];
while ($client = stream_socket_accept($server, 120)) {
    $request = '';
    while (! str_contains($request, "\r\n\r\n") && ($line = fgets($client)) !== false) {
        $request .= $line;
    }

    fwrite($client, "HTTP/1.1 200 OK\r\nContent-Type: application/pdf\r\nContent-Length: {$declared}\r\n\r\n");
    fwrite($client, str_repeat('x', $sent));
    fflush($client);
    $open[] = $client; // kept open and silent
}
