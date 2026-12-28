<?php
declare(strict_types=1);

/**
 * Small file cache. Stores plain JSON, so a manipulated cache file can never
 * create PHP objects, and keeps folder and files private to the web server user.
 */
class EntryCache
{
    private string $directory;
    /** @var resource|null */
    private $lockFile = null;

    public function __construct(string $directory)
    {
        $this->directory = rtrim($directory, '/\\');
        if (!is_dir($this->directory)) {
            @mkdir($this->directory, 0700, true);
        }
    }

    public function get(string $key): ?array
    {
        return $this->read($key, false);
    }

    /** Also returns data which is already expired. */
    public function getExpired(string $key): ?array
    {
        return $this->read($key, true);
    }

    private function read(string $key, bool $allowExpired): ?array
    {
        $json = @file_get_contents($this->getPath($key));
        $content = $json === false ? null : json_decode($json, true);
        if (!is_array($content) || !is_array($content['data'] ?? null)) {
            return null;
        }
        return $allowExpired || time() < ($content['expires'] ?? 0) ? $content['data'] : null;
    }

    public function set(string $key, array $data, int $lifeTime): bool
    {
        $json = json_encode(['expires' => time() + $lifeTime, 'data' => $data], JSON_INVALID_UTF8_SUBSTITUTE);
        // tempnam() creates the file with mode 0600; rename() replaces the old file atomically.
        $tempFile = is_writable($this->directory) ? tempnam($this->directory, 'tmp') : false;
        if ($json === false || $tempFile === false) {
            return false;
        }
        if (file_put_contents($tempFile, $json) === false || !@rename($tempFile, $this->getPath($key))) {
            @unlink($tempFile);
            return false;
        }
        return true;
    }

    /**
     * Makes sure that only one request loads new data. Returns false when another one does.
     * Without a usable cache folder there is nothing to share, so every request may load.
     */
    public function lock(bool $wait): bool
    {
        $file = is_writable($this->directory) ? @fopen($this->directory . '/load.lock', 'c') : false;
        if ($file === false) {
            return true;
        }
        if (!flock($file, $wait ? LOCK_EX : LOCK_EX | LOCK_NB)) {
            fclose($file);
            return false;
        }
        $this->lockFile = $file;
        return true;
    }

    public function unlock(): void
    {
        if ($this->lockFile !== null) {
            flock($this->lockFile, LOCK_UN);
            fclose($this->lockFile);
            $this->lockFile = null;
        }
    }

    private function getPath(string $key): string
    {
        return $this->directory . '/' . $key . '.json';
    }
}
