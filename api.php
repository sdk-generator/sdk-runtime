<?php

// Standalone HTTP fixtures for test.php. No runtime or Composer dependencies.
function respond(int $status, object|array $body): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($body, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), "\n";
    exit;
}

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'];

if ($path === '/users' && $method === 'POST') {
    $user = json_decode(file_get_contents('php://input'));
    if (!$user instanceof stdClass) {
        respond(400, ['error' => 'Expected a JSON object']);
    }

    // Echo the request so the client can check the wire format without persistence.
    respond(201, $user);
}

$address = [
    'street' => 'Calle del Río 12',
    'city' => 'Madrid',
    'state' => 'Madrid',
    'zip' => '28001',
];

$users = [
    '/users/1' => [
        'username' => 'ana',
        'email' => 'ana@example.com',
        'phone' => null,
        'profile' => [
            'type' => 'person',
            'first-name' => 'Ana',
            'last-name' => 'García',
            'age' => 34,
            'address' => $address,
            'phone-numbers' => [101, 102],
        ],
        'pet' => [
            ['kind' => 'cat', 'type' => 'pet', 'name' => 'Torá', 'age' => 4, 'declawed' => false],
            ['kind' => 'dog', 'type' => 'pet', 'name' => 'Bruno', 'age' => 6, 'trained' => true],
        ],
    ],
    '/users/2' => [
        'username' => 'acme',
        'email' => 'acme@example.com',
        'phone' => '103',
        'profile' => [
            'type' => 'company',
            'name' => 'Acme',
            'address' => $address,
            'employees' => [],
        ],
        'pet' => [],
    ],
];

if ($path !== '/users' && !isset($users[$path])) {
    respond(404, ['error' => 'Not found']);
}

if ($method !== 'GET') {
    header($path === '/users' ? 'Allow: GET, POST' : 'Allow: GET');
    respond(405, ['error' => 'Method not allowed']);
}

respond(200, $path === '/users' ? array_values($users) : $users[$path]);
