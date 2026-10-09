<?php

// A local stand-in for the API, run with `php -S`: records each request and
// answers with whatever the test queued. The tests never reach a real API.

declare(strict_types=1);

$dir = getenv('LEKKIN_STUB_DIR') ?: throw new RuntimeException('LEKKIN_STUB_DIR is not set');

$headers = [];
foreach (getallheaders() as $name => $value) {
    $headers[strtolower($name)] = $value;
}
file_put_contents("$dir/request.json", json_encode([
    'method' => $_SERVER['REQUEST_METHOD'],
    'uri' => $_SERVER['REQUEST_URI'],
    'headers' => $headers,
    'body' => file_get_contents('php://input'),
]));

$reply = is_file("$dir/reply.json")
    ? json_decode((string) file_get_contents("$dir/reply.json"), true)
    : ['status' => 200, 'body' => new stdClass()];

http_response_code($reply['status']);
if (isset($reply['raw'])) {
    header('Content-Type: text/plain');
    echo $reply['raw'];
} else {
    header('Content-Type: application/json');
    echo json_encode($reply['body']);
}
return true;
