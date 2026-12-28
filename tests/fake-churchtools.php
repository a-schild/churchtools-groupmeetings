<?php
// Router for "php -S": a minimal fake ChurchTools API used by tests/run.php.
declare(strict_types=1);

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
file_put_contents(getenv('FAKE_CT_LOG'), $path . "\n", FILE_APPEND);
file_put_contents(getenv('FAKE_CT_LOG') . '.agents', ($_SERVER['HTTP_USER_AGENT'] ?? '') . "\n", FILE_APPEND);
header('Content-Type: application/json');

function fail(int $status, string $message): never
{
    http_response_code($status);
    echo json_encode(['message' => $message]);
    exit;
}

if ($path === '/api/whoami') {
    if (is_file(getenv('FAKE_CT_LOG') . '.slow')) {
        sleep(1);
    }
    if (($_SERVER['HTTP_AUTHORIZATION'] ?? '') !== 'Login good-secret-token') {
        fail(401, 'internal-detail <b>Unauthorized</b>');
    }
}

// Group types: 15 = one single group, 20 = classes with parents, 21 = server without the hierarchy call
$type = (int) ($_GET['group_type_ids'][0] ?? 0);
$groups = [15 => [7 => 'KUW <script>alert("group")</script>'], 21 => [301 => 'Klasse 301']];
foreach (range(101, 112) as $id) {
    $groups[20][$id] = "Klasse $id";
}
// 104 is the parent of 101; 105 has only a child that the user can't see
$children = [104 => [101], 105 => [999]];
// 200 is a visible parent of another type, 201 a parent the user may not open
$parents = [101 => [104, 200], 102 => [200], 103 => [200], 105 => [201], 301 => [200]];
$toGroups = fn(array $ids) => array_map(fn($id) => ['id' => $id, 'name' => "Gruppe $id"], array_values(array_diff($ids, [999, 201])));

$meta = [];
if ($path === '/api/groups') {
    $limit = (int) ($_GET['limit'] ?? 10);
    $all = array_map(fn($id, $name) => ['id' => $id, 'name' => $name], array_keys($groups[$type]), $groups[$type]);
    $data = array_slice($all, ($_GET['page'] - 1) * $limit, $limit);
    $meta = ['pagination' => ['lastPage' => (int) ceil(count($all) / $limit)]];
} elseif ($path === '/api/groups/hierarchies') {
    if ($type === 21) {
        fail(404, 'Not found');
    }
    $limit = (int) ($_GET['limit'] ?? 10);
    $data = $type === 20 ? array_map(
        fn($id) => ['groupId' => $id, 'children' => $children[$id] ?? [], 'parents' => $parents[$id] ?? []],
        array_slice(array_keys($groups[20]), (($_GET['page'] ?? 1) - 1) * $limit, $limit)
    ) : [];
} elseif (preg_match('#^/api/groups/(\d+)/(children|parents|meetings)$#', $path, $match)) {
    $id = (int) $match[1];
    if ($match[2] === 'meetings') {
        if ($id === 201) {
            fail(403, 'Forbidden');
        }
        $day = $id >= 200 && $id < 300 ? '02' : '01';
        $data = [[
            'id' => $id * 10, 'groupId' => $id, 'isCanceled' => false,
            'startDate' => "2026-07-{$day}T08:00:00Z",
            // Like the real server: deprecated, and always equal to the start
            'dateFrom' => "2026-07-{$day}T08:00:00Z", 'dateTo' => "2026-07-{$day}T08:00:00Z",
            'pollResult' => $id !== 7 ? null : [
                ['label' => 'Rückblick', 'type' => 'caption', 'options' => null],
                ['label' => 'Bis', 'type' => 'input', 'value' => '11:00'],
                ['label' => 'Ort', 'type' => 'select', 'options' => 'Kirche Nidau,Anderer', 'value' => 'Kirche Nidau'],
                ['label' => 'Kommentar', 'type' => 'textarea', 'value' => 'Bitte warm anziehen'],
                ['label' => 'Material', 'type' => 'input', 'value' => 'Stifte'],
                ['label' => 'Bemerkung', 'type' => 'input', 'value' => null],
            ],
        ]];
        if ($id === 301) {
            unset($data[0]['startDate']); // Older servers
        }
    } else {
        $data = $toGroups(($match[2] === 'children' ? $children : $parents)[$id] ?? []);
    }
} else {
    $data = $path === '/api/whoami' ? ['id' => 1, 'firstName' => 'Test'] : [];
}
echo json_encode(['data' => $data, 'meta' => $meta]);
