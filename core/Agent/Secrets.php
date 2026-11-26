<?php
namespace Novel\Core\Agent;

use Novel\Core\HttpException;

class Secrets
{
    public static function path(): string
    {
        return STORAGE . '/secrets.json';
    }

    /** @return array<string,mixed> */
    public static function read(): array
    {
        $file = self::path();
        if (!is_file($file)) {
            return [];
        }
        $decoded = json_decode((string) @file_get_contents($file), true);
        return is_array($decoded) ? $decoded : [];
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $data = self::read();
        return array_key_exists($key, $data) ? $data[$key] : $default;
    }

    /** @param array<string,mixed> $values */
    public static function merge(array $values): array
    {
        $merged = array_merge(self::read(), $values);
        self::write($merged);
        return $merged;
    }

    /** @param array<string,mixed> $data */
    public static function write(array $data): void
    {
        $file = self::path();
        @mkdir(dirname($file), 0775, true);
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            throw new HttpException(500, 'Could not save secrets');
        }
        $tmp = $file . '.tmp';
        if (@file_put_contents($tmp, $json . PHP_EOL, LOCK_EX) === false || !@rename($tmp, $file)) {
            @unlink($tmp);
            throw new HttpException(500, 'Could not save secrets');
        }
    }
}
