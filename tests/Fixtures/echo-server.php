<?php

// Router for `php -S`, used by CurlTransportTest: echoes each request back as JSON.

declare(strict_types=1);

$path = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'];

if ($path === '/v1/holds/hld_slow') {
    usleep(1_500_000);
}
if ($path === '/v1/holds/hld_gone') {
    http_response_code(410);
    header('Content-Type: application/json');
    echo json_encode(['error' => ['code' => 'hold_expired', 'message' => 'The hold expired.']]);

    return true;
}
if ($method === 'DELETE') {
    http_response_code(204);

    return true;
}

$headers = [];
foreach ($_SERVER as $key => $value) {
    if (str_starts_with($key, 'HTTP_')) {
        $headers[strtolower(str_replace('_', '-', substr($key, 5)))] = $value;
    }
}
if (isset($_SERVER['CONTENT_TYPE'])) {
    $headers['content-type'] = $_SERVER['CONTENT_TYPE'];
}
if (isset($_SERVER['CONTENT_LENGTH'])) {
    $headers['content-length'] = $_SERVER['CONTENT_LENGTH'];
}

header('Content-Type: application/json');
echo json_encode([
    'method' => $method,
    'uri' => $_SERVER['REQUEST_URI'],
    'headers' => $headers,
    'body' => file_get_contents('php://input'),
], JSON_UNESCAPED_UNICODE);

return true;
