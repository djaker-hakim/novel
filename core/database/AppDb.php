<?php
namespace Novel\Core;

use stm\jmm\Database;
use stm\jmm\Schema;

/**
 * Thin wrapper around JMM (SQLite JSON-record storage).
 * One SQLite file per app: ROOT/database/novel.sqlite.
 */
class AppDb
{
    private static ?string $db = null;
    /** @var array<string,bool> */
    private static array $ready = [];

    public static function dbName(): string
    {
        if (self::$db !== null && self::$db !== '') {
            return self::$db;
        }
        $name = (string) (function_exists('config') ? config('db_name', 'novel') : 'novel');
        $name = self::sanitizeName($name);
        return $name !== '' ? $name : 'novel';
    }

    public static function setDbName(string $name): void
    {
        $name = self::sanitizeName($name);
        if ($name === '') {
            throw new \InvalidArgumentException('Invalid database name');
        }
        if (self::$db !== $name) {
            self::$ready = [];
        }
        self::$db = $name;
    }

    public static function sanitizeName(string $name): string
    {
        $name = trim($name);
        if ($name === '' || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
            return '';
        }
        return $name;
    }

    public static function path(): string
    {
        if (defined('DATABASE_DIR')) {
            return DATABASE_DIR;
        }
        return ROOT . '/database';
    }

    public static function file(): string
    {
        return rtrim(self::path(), '/\\') . DIRECTORY_SEPARATOR . self::dbName() . '.sqlite';
    }

    public static function ensure(): void
    {
        $dir = self::path();
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $schema = new Schema($dir);
        $schema->createDB(self::dbName());
    }

    public static function ensureTable(string $table): void
    {
        $db = self::dbName();
        $key = self::path() . '|' . $db . '|' . $table;
        if (isset(self::$ready[$key])) {
            return;
        }
        self::ensure();
        $schema = new Schema(self::path());
        $schema->db($db)->createTable($table);
        self::$ready[$key] = true;
    }

    public static function table(string $table, bool $autoGenerate = true): Database
    {
        self::ensureTable($table);
        $db = new Database(self::path());
        $db->autoGenerate = $autoGenerate;
        $db->primaryKey = 'id';
        $db->db(self::dbName());
        return $db->table($table);
    }

    /** Reset static cache (useful in tests). */
    public static function reset(): void
    {
        self::$db = null;
        self::$ready = [];
    }
}
