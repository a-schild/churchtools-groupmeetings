<?php
// Dependency-free tests. Run with: php tests/run.php
declare(strict_types=1);

$src = getenv('TEST_SRC') ?: dirname(__DIR__) . '/src';
$autoload = dirname(__DIR__) . '/vendor/autoload.php';
require $autoload;
foreach (['KUWDaten.php', 'EntryCache.php', 'functions.php'] as $file) {
    if (is_file("$src/$file")) {
        require_once "$src/$file";
    }
}

$work = sys_get_temp_dir() . '/groupmeetings-test-' . bin2hex(random_bytes(6));
mkdir($work, 0700);
$failures = 0;

function test(string $name, callable $body): void
{
    global $failures;
    try {
        $body();
        echo "PASS  $name\n";
    } catch (Throwable $e) {
        $failures++;
        echo "FAIL  $name\n      " . get_class($e) . ': ' . substr($e->getMessage(), 0, 400) . "\n";
    }
}

function same(mixed $expected, mixed $actual): void
{
    if ($expected !== $actual) {
        throw new Exception('expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

function contains(string $needle, string $haystack, bool $expected = true): void
{
    if (str_contains($haystack, $needle) !== $expected) {
        throw new Exception(($expected ? 'missing' : 'unexpected') . " \"$needle\" in: " . substr($haystack, -300));
    }
}

/** Copies the app to its own folder with the given config, so the real config.php is never used. */
function makeApp(array $config): string
{
    global $work, $src, $autoload;
    $app = $work . '/app' . bin2hex(random_bytes(4));
    mkdir("$app/src", 0700, true);
    mkdir("$app/vendor");
    mkdir("$app/tmp");
    foreach (glob("$src/*.php") as $file) {
        if (basename($file) !== 'config.php') {
            copy($file, "$app/src/" . basename($file));
        }
    }
    file_put_contents("$app/vendor/autoload.php", '<?php require ' . var_export($autoload, true) . ';');
    file_put_contents("$app/src/config.php", '<?php return ' . var_export($config + [
        'groupType' => 15,
        'loginToken' => 'good-secret-token',
        'loggingToFileEnabled' => false,
        'loggingToConsoleEnabled' => false,
        'loggingLevelDebug' => false,
        'cacheLifeTime' => 3600,
        'cacheDir' => "$app/cache",
    ], true) . ';');
    return $app;
}

/** Starts index.php in its own process. */
function startIndex(string $app, string $format = ''): array
{
    file_put_contents("$app/request.php", '<?php register_shutdown_function(function () { echo "\nSTATUS=", http_response_code() ?: 200; });'
        . '$_GET["format"] = $_REQUEST["format"] = ' . var_export($format, true) . '; require "./index.php";');
    $env = ['TMP' => "$app/tmp", 'TEMP' => "$app/tmp", 'TMPDIR' => "$app/tmp"] + getenv();
    $errorFile = "$app/stderr" . bin2hex(random_bytes(4)) . '.txt';
    $process = proc_open(
        [PHP_BINARY, '-d', 'display_errors=1', "$app/request.php"],
        [['pipe', 'r'], ['pipe', 'w'], ['file', $errorFile, 'w']],
        $pipes,
        "$app/src",
        $env
    );
    fclose($pipes[0]);
    return [$process, $pipes[1], $errorFile];
}

/** Waits for a started index.php and returns [output, HTTP status, stderr]. */
function finishIndex(array $started): array
{
    [$process, $pipe, $errorFile] = $started;
    $output = stream_get_contents($pipe);
    proc_close($process);
    preg_match('/\nSTATUS=(\d+)$/', $output, $match);
    return [$output, (int) ($match[1] ?? 0), (string) file_get_contents($errorFile)];
}

function runIndex(string $app, string $format = ''): array
{
    return finishIndex(startIndex($app, $format));
}

// --- Fake ChurchTools server -------------------------------------------------
$probe = stream_socket_server('tcp://127.0.0.1:0');
$address = stream_socket_get_name($probe, false);
fclose($probe);
$requestLog = "$work/requests.log";
touch($requestLog);
$server = proc_open(
    [PHP_BINARY, '-S', $address, __DIR__ . '/fake-churchtools.php'],
    [['pipe', 'r'], ['file', "$work/server.txt", 'w'], ['file', "$work/server.txt", 'a']],
    $serverPipes,
    $work,
    ['FAKE_CT_LOG' => $requestLog] + getenv()
);
$url = "http://$address";
for ($i = 0; $i < 50 && !($socket = @fsockopen('127.0.0.1', (int) explode(':', $address)[1])); $i++) {
    usleep(100000);
}
if ($socket) {
    fclose($socket);
}

$logins = fn(): int => substr_count(file_get_contents($requestLog), '/api/whoami');

// --- KUWDaten ------------------------------------------------------------------
function entry(): KUWDaten
{
    $entry = new KUWDaten();
    $entry->setUID('70.7');
    $entry->setClassTitle('KUW');
    $entry->setStartDate(new DateTime('2026-07-01T08:00:00Z'));
    return $entry;
}

test('end time HH:MM is applied to the start date', function () {
    $entry = entry();
    $entry->setEndTime('11:30');
    same('2026-07-01 11:30', $entry->getEndDateTime()->format('Y-m-d H:i'));
});

test('free-text end time does not crash', function () {
    foreach (['2 Std', 'abcde', '99:99'] as $text) {
        $entry = entry();
        $entry->setEndTime($text);
        same(null, $entry->getEndDateTime());
    }
});

test('meeting end is used when no end time was filled in', function () {
    $entry = entry();
    $entry->getStartDate()->setTimezone(new DateTimeZone('Europe/Zurich'));
    $entry->setEndDateTime(new DateTime('2026-07-01T09:15:00Z'));
    same('2026-07-01 11:15', $entry->getEndDateTime()->format('Y-m-d H:i'));
    same('11:15', $entry->getEndLabel());
    $entry->setEndTime('11:30');
    same('2026-07-01 11:30', $entry->getEndDateTime()->format('Y-m-d H:i'));
    same('11:30', $entry->getEndLabel());
});

test('end on another day shows the date', function () {
    $entry = entry();
    $entry->setEndDateTime(new DateTime('2026-07-03T09:00:00Z'));
    same('03.07.2026 09:00', $entry->getEndLabel());
});

test('meeting end that is not after the start is ignored', function () {
    foreach (['2026-07-01T08:00:00Z', '2026-07-01T07:00:00Z'] as $end) {
        $entry = entry();
        $entry->setEndDateTime(new DateTime($end));
        same(null, $entry->getEndDateTime());
        same(null, $entry->getEndLabel());
    }
});

test('cache entries of version 1.0.0 can still be read', function () {
    $data = entry()->toArray();
    unset($data['endDateTime']);
    same(null, KUWDaten::fromArray($data)->getEndDateTime());
});

test('entry survives an array round trip', function () {
    $entry = entry();
    $entry->setEndTime('11:30');
    $entry->setEndDateTime(new DateTime('2026-07-01T09:15:00Z'));
    $entry->setRemarks("a\nb");
    $entry->setLocation('Nidau');
    $entry->setIsCanceled(true);
    $copy = KUWDaten::fromArray(json_decode(json_encode($entry->toArray()), true));
    same($entry->toArray(), $copy->toArray());
    same($entry->getStartDate()->getTimestamp(), $copy->getStartDate()->getTimestamp());
});

// --- EntryCache ----------------------------------------------------------------
test('cache returns stored data until it expires', function () use ($work) {
    $cache = new EntryCache("$work/cache1");
    same(null, $cache->get('entries'));
    same(true, $cache->set('entries', ['a' => [1]], 60));
    same(['a' => [1]], $cache->get('entries'));
    $cache->set('entries', ['a' => [1]], -1);
    same(null, $cache->get('entries'));
});

test('cache never unserializes PHP objects', function () use ($work) {
    $cache = new EntryCache("$work/cache2");
    $cache->set('entries', [], 60);
    foreach (glob("$work/cache2/*") as $file) {
        file_put_contents($file, serialize([new ArrayObject(), [], null]));
    }
    same(null, $cache->get('entries'));
});

test('cache folder and files are private', function () use ($work) {
    if (PHP_OS_FAMILY === 'Windows') {
        echo "      (permission bits not available on Windows)\n";
        return;
    }
    (new EntryCache("$work/cache3"))->set('entries', [], 60);
    same(0700, fileperms("$work/cache3") & 0777);
    same(0600, fileperms("$work/cache3/entries.json") & 0777);
});

// --- Helpers -------------------------------------------------------------------
test('poll values become text', function () {
    same('Nidau', pollValueToString('Nidau'));
    same('5', pollValueToString(5));
    same('a, b', pollValueToString(['a', 'b']));
    same('', pollValueToString(null));
});

test('secrets are removed from log context', function () {
    $clean = redactSecrets(['mergedOptions' => [
        'headers' => ['Authorization' => 'Login abc', 'Accept' => 'json'],
        'json' => ['password' => 'abc'], 'query' => ['login_token' => 'abc'], 'cookies' => new ArrayObject(['abc']),
    ]]);
    contains('abc', json_encode($clean), false);
    contains('json', json_encode($clean));
});

// --- index.php -----------------------------------------------------------------
test('HTML page escapes group names', function () use ($url) {
    [$html, $status] = runIndex(makeApp(['serverURL' => $url]));
    same(200, $status);
    contains('KUW &lt;script&gt;', $html);
    contains('<script>alert("group")', $html, false);
    contains('Warning', $html, false);
    contains('Deprecated', $html, false);
});

test('HTML page escapes remarks, end time and location, keeping line breaks', function () use ($url) {
    $app = makeApp(['serverURL' => $url]);
    $entry = entry();
    $entry->setRemarks("<img src=x onerror=1>\nzweite Zeile");
    $entry->setLocation('<svg onload=2>');
    $entry->setEndTime('<i>3</i>');
    (new EntryCache("$app/cache"))->set('entries', ['KUW' => [$entry->toArray()]], 60);
    [$html] = runIndex($app);
    contains('<img src=x', $html, false);
    contains('<svg', $html, false);
    contains('<i>3', $html, false);
    contains('&lt;img src=x onerror=1&gt;<br', $html);
});

test('ICS feed contains the meeting in local time', function () use ($url) {
    [$ics, $status] = runIndex(makeApp(['serverURL' => $url]), 'ics');
    same(200, $status);
    contains('BEGIN:VCALENDAR', $ics);
    contains('UID:70.7@ref-nidau.ch', $ics);
    contains('DTSTART:20260701T100000', $ics);
    contains('DTEND:20260701T110000', $ics);
    contains('Warning', $ics, false);
    contains('Deprecated', $ics, false);
});

test('ICS title has no empty end time', function () use ($url) {
    $app = makeApp(['serverURL' => $url]);
    (new EntryCache("$app/cache"))->set('entries', ['KUW' => [entry()->toArray()]], 60);
    [$ics] = runIndex($app, 'ics');
    contains("SUMMARY:KUW\r\n", $ics);
});

test('second request is served from the cache', function () use ($url, $logins) {
    $app = makeApp(['serverURL' => $url]);
    $before = $logins();
    runIndex($app);
    [$html] = runIndex($app);
    same(1, $logins() - $before);
    contains('01.07.2026 10:00 Europe/Zurich - 11:00', $html);
});

test('failed login shows no details, and is not retried at once', function () use ($url, $logins) {
    $app = makeApp(['serverURL' => $url, 'loginToken' => 'wrong-secret-token']);
    $before = $logins();
    [$html, $status, $errors] = runIndex($app);
    same(503, $status);
    contains('internal-detail', $html, false);
    contains('internal-detail', $errors);
    contains('wrong-secret-token', $html . $errors, false);
    [$ics, $status] = runIndex($app, 'ics');
    same(503, $status);
    contains('<html', $ics, false);
    same(1, $logins() - $before);
});

test('file logging stays off when disabled', function () use ($url, $autoload) {
    $logs = fn() => array_map(fn($f) => is_file($f) ? filesize($f) : 0, [
        dirname($autoload) . '/5pm-hdh/churchtools-api/churchtools-api.log',
        dirname($autoload) . '/5pm-hdh/churchtools-api/churchtools-api-warning.log',
    ]);
    clearstatcache();
    $before = $logs();
    runIndex(makeApp(['serverURL' => $url]));
    clearstatcache();
    same($before, $logs());
});

test('debug logging does not reveal the API token', function () use ($url) {
    [$output] = runIndex(makeApp([
        'serverURL' => $url, 'loggingToConsoleEnabled' => true, 'loggingLevelDebug' => true,
    ]));
    contains('GET-Request', $output);
    contains('good-secret-token', $output, false);
});

/** Runs $body and returns the ChurchTools calls it caused. */
$callsDuring = function (callable $body) use ($requestLog): array {
    $before = count(file($requestLog));
    $body();
    return array_map('trim', array_slice(file($requestLog), $before));
};

test('groups with shared parents need few calls and show all meetings', function () use ($url, $callsDuring) {
    $calls = $callsDuring(function () use ($url, &$html, &$status) {
        [$html, $status] = runIndex(makeApp(['serverURL' => $url, 'groupType' => 20]));
    });
    same(200, $status);
    // 11 classes with their own meeting; 104 only groups other classes, so it is not listed
    same(11, substr_count($html, 'group-title'));
    contains('Klasse 104', $html, false);
    // The child of 105 is not visible, so 105 is still a class
    contains('Klasse 105', $html);
    // Meeting of parent 200 below each of its three classes
    same(3, substr_count($html, '02.07.2026'));
    // 101 shows its own meeting and the one of its parent 104
    same(12, substr_count($html, '01.07.2026'));
    // Login, group list, hierarchy, children of 105, meetings of 11 classes and 3 parents
    same(18, count($calls));
    same($calls, array_values(array_unique($calls)));
});

test('servers without the hierarchy call still work', function () use ($url) {
    [$html, $status] = runIndex(makeApp(['serverURL' => $url, 'groupType' => 21]));
    same(200, $status);
    contains('Klasse 301', $html);
    contains('02.07.2026', $html);
});

test('visitors get the previous data while another one loads', function () use ($url, $callsDuring) {
    $app = makeApp(['serverURL' => $url]);
    $cache = new EntryCache("$app/cache");
    $cache->set('entries', ['Vorherige Daten' => [entry()->toArray()]], -1);
    same(true, $cache->lock(false));
    $calls = $callsDuring(function () use ($app, &$html) {
        [$html] = runIndex($app);
    });
    contains('Vorherige Daten', $html);
    same([], $calls);
    $cache->unlock();
    [$html] = runIndex($app);
    contains('Vorherige Daten', $html, false);
});

test('two visitors at the same time cause only one load', function () use ($url, $logins, $requestLog) {
    touch("$requestLog.slow");
    $app = makeApp(['serverURL' => $url]);
    $before = $logins();
    $started = [startIndex($app), startIndex($app)];
    foreach ($started as $one) {
        [$html, $status] = finishIndex($one);
        same(200, $status);
        contains('01.07.2026 10:00', $html);
    }
    unlink("$requestLog.slow");
    same(1, $logins() - $before);
});

test('sample config is valid PHP', function () use ($src) {
    $config = require "$src/config.sample";
    contains('https://', $config['serverURL']);
});

// --- Clean up ------------------------------------------------------------------
proc_terminate($server);
proc_close($server);
$files = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($work, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::CHILD_FIRST
);
foreach ($files as $file) {
    $file->isDir() ? @rmdir($file->getPathname()) : @unlink($file->getPathname());
}
@rmdir($work);

echo $failures ? "\n$failures test(s) failed\n" : "\nAll tests passed\n";
exit($failures ? 1 : 0);
