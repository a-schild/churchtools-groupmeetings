<?php
// Router for "php -S": a minimal fake ChurchTools API used by tests/run.php.
declare(strict_types=1);

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
file_put_contents(getenv('FAKE_CT_LOG'), $path . "\n", FILE_APPEND);
header('Content-Type: application/json');

if ($path === '/api/whoami' && ($_SERVER['HTTP_AUTHORIZATION'] ?? '') !== 'Login good-secret-token') {
    http_response_code(401);
    echo json_encode(['message' => 'internal-detail <b>Unauthorized</b>']);
    return;
}

$data = match ($path) {
    '/api/whoami' => ['id' => 1, 'firstName' => 'Test'],
    '/api/groups' => [['id' => 7, 'name' => 'KUW <script>alert("group")</script>']],
    '/api/groups/7/meetings' => [[
        'id' => 70, 'groupId' => 7, 'isCanceled' => false,
        'dateFrom' => '2026-07-01T08:00:00Z', 'dateTo' => '2026-07-01T09:00:00Z',
    ]],
    default => [],
};
echo json_encode(['data' => $data, 'meta' => ['pagination' => ['lastPage' => 1]]]);
