<?php
declare(strict_types=1);

/**
 * Small file cache. Stores plain JSON, so a manipulated cache file can never
 * create PHP objects, and keeps folder and files private to the web server user.
 */
class EntryCache
{
    private string $directory;

    public function __construct(string $directory)
    {
        $this->directory = rtrim($directory, '/\\');
        if (!is_dir($this->directory)) {
            @mkdir($this->directory, 0700, true);
        }
    }

    public function get(string $key): ?array
    {
        $json = @file_get_contents($this->getPath($key));
        $content = $json === false ? null : json_decode($json, true);
        if (!is_array($content) || !is_array($content['data'] ?? null) || time() >= ($content['expires'] ?? 0)) {
            return null;
        }
        return $content['data'];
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

    private function getPath(string $key): string
    {
        return $this->directory . '/' . $key . '.json';
    }
}
