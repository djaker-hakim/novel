<?php
namespace Novel\Core;

class AppConfig
{
    public static function path(): string
    {
        return STORAGE . '/app.json';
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

    /**
     * Merge values into storage/app.json atomically.
     *
     * @param array<string,mixed> $values
     * @return array<string,mixed> merged config
     */
    public static function merge(array $values): array
    {
        $merged = array_merge(self::read(), $values);
        self::write($merged);
        return $merged;
    }

    /** @param array<string,mixed> $config */
    public static function write(array $config): void
    {
        $file = self::path();
        @mkdir(dirname($file), 0775, true);
        $json = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            throw new HttpException(500, 'Could not save app configuration');
        }
        $tmp = $file . '.tmp';
        if (@file_put_contents($tmp, $json . PHP_EOL, LOCK_EX) === false || !@rename($tmp, $file)) {
            @unlink($tmp);
            throw new HttpException(500, 'Could not save app configuration');
        }
    }
}
