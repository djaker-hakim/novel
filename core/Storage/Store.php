<?php
namespace Novel\Core;
/**
 * Safe file writes for shared hosting: lock, back up, write to a temp file, rename.
 */
class Store
{
    public static function readJson(string $file): array
    {
        if (!is_file($file)) {
            return [];
        }
        $data = json_decode((string) file_get_contents($file), true);
        return is_array($data) ? $data : [];
    }

    /** Read-modify-write under an exclusive lock. $fn receives the array and returns the new one. */
    public static function mutateJson(string $file, callable $fn, string $group): array
    {
        $lock = self::lock($file);
        try {
            $new = $fn(self::readJson($file));
            $json = json_encode($new, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($json === false) {
                throw new \RuntimeException('Could not encode JSON');
            }
            if ($json === '[]') {
                $json = '{}';
            }
            self::backup($file, $group);
            self::atomicWrite($file, $json . "\n");
            return $new;
        } finally {
            self::unlock($lock);
        }
    }

    public static function writeText(string $file, string $content, string $group): void
    {
        $lock = self::lock($file);
        try {
            self::backup($file, $group);
            self::atomicWrite($file, $content);
        } finally {
            self::unlock($lock);
        }
    }

    public static function backup(string $file, string $group): void
    {
        if (!is_file($file)) {
            return;
        }
        $dir = self::backupDir($group);
        $list = self::backups($group);
        if ($list && md5_file($dir . '/' . $list[0]['file']) === md5_file($file)) {
            return;   // identical to the latest backup
        }
        $name = gmdate('Ymd-His') . '-' . bin2hex(random_bytes(2)) . '.bak';
        copy($file, "$dir/$name");
        foreach (array_slice(self::backups($group), (int) config('backups', 10)) as $old) {
            @unlink("$dir/" . $old['file']);
        }
    }

    /** Newest first. */
    public static function backups(string $group): array
    {
        $dir = self::backupDir($group);
        $files = glob($dir . '/*.bak') ?: [];
        rsort($files);
        return array_map(fn($f) => [
            'file' => basename($f),
            'time' => gmdate('c', filemtime($f)),
            'size' => filesize($f),
        ], $files);
    }

    public static function backupPath(string $group, string $file): string
    {
        if (!preg_match('/^[0-9]{8}-[0-9]{6}-[0-9a-f]{4}\.bak$/', $file)) {
            throw new \InvalidArgumentException('Bad backup name');
        }
        return self::backupDir($group) . '/' . $file;
    }

    private static function backupDir(string $group): string
    {
        $group = preg_replace('/[^A-Za-z0-9_.-]/', '_', $group);
        $dir = STORAGE . '/backups/' . $group;
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        return $dir;
    }

    private static function atomicWrite(string $file, string $content): void
    {
        $tmp = $file . '.tmp' . getmypid() . bin2hex(random_bytes(2));
        if (file_put_contents($tmp, $content) === false) {
            throw new \RuntimeException('Cannot write ' . basename($file) . ' (check folder permissions)');
        }
        @chmod($tmp, 0644);
        if (!@rename($tmp, $file)) {
            if (!@copy($tmp, $file)) {
                @unlink($tmp);
                throw new \RuntimeException('Cannot replace ' . basename($file));
            }
            @unlink($tmp);
        }
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($file, true);
        }
    }

    private static function lock(string $file)
    {
        $dir = STORAGE . '/cache';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $handle = fopen($dir . '/' . md5($file) . '.lock', 'c');
        if ($handle) {
            flock($handle, LOCK_EX);
        }
        return $handle;
    }

    private static function unlock($handle): void
    {
        if ($handle) {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}
