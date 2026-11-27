<?php

/*
 * A stand-in for Connectato's webhook endpoint, run by PHP's built-in server
 * inside a shop's container (WebhookListener): each request appended to the
 * file CONNECTATO_LISTENER_FILE names, as one JSON line, answered 200.
 */
$headers = [];
foreach (getallheaders() as $name => $value) {
    if (is_string($value)) {
        $headers[strtolower((string) $name)] = $value;
    }
}

file_put_contents((string) getenv('CONNECTATO_LISTENER_FILE'), json_encode([
    'method' => isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '',
    'path' => isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '',
    'headers' => $headers,
    'body' => (string) file_get_contents('php://input'),
]) . "\n", FILE_APPEND | LOCK_EX);

http_response_code(200);
echo 'OK';
