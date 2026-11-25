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
    private static string $db = 'novel';
    /** @var array<string,bool> */
    private static array $ready = [];

    public static function dbName(): string
    {
        return self::$db;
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
        return rtrim(self::path(), '/\\') . DIRECTORY_SEPARATOR . self::$db . '.sqlite';
    }

    public static function ensure(): void
    {
        $dir = self::path();
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $schema = new Schema($dir);
        $schema->createDB(self::$db);
    }

    public static function ensureTable(string $table): void
    {
        $key = self::path() . '|' . self::$db . '|' . $table;
        if (isset(self::$ready[$key])) {
            return;
        }
        self::ensure();
        $schema = new Schema(self::path());
        $schema->db(self::$db)->createTable($table);
        self::$ready[$key] = true;
    }

    public static function table(string $table): Database
    {
        self::ensureTable($table);
        $db = new Database(self::path());
        $db->autoGenerate = false;
        $db->primaryKey = 'id';
        $db->db(self::$db);
        return $db->table($table);
    }

    /** Reset static cache (useful in tests). */
    public static function reset(): void
    {
        self::$ready = [];
    }
}
