<?php
namespace Novel\Core;
/**
 * Users live in database/novel.sqlite (JMM users table): id=username, hash, role.
 * Designers can do everything; editors only edit content.
 */
class Auth
{
    public const ROLES = ['designer', 'editor'];

    private static function legacyFile(): string
    {
        return STORAGE . '/users.json';
    }

    private static function table(): \stm\jmm\Database
    {
        AppDb::ensureTable('users');
        self::migrateLegacy();
        $db = new \stm\jmm\Database(AppDb::path());
        $db->autoGenerate = false;
        $db->primaryKey = 'id';
        $db->db(AppDb::dbName());
        return $db->table('users');
    }

    private static function migrateLegacy(): void
    {
        $legacy = self::legacyFile();
        if (!is_file($legacy)) {
            return;
        }
        $db = new \stm\jmm\Database(AppDb::path());
        $db->autoGenerate = false;
        $db->primaryKey = 'id';
        $db->db(AppDb::dbName());
        $table = $db->table('users');
        if (!$table->isEmpty()) {
            return;
        }
        $data = Store::readJson($legacy);
        if (!is_array($data) || !$data) {
            return;
        }
        foreach ($data as $name => $user) {
            if (!is_array($user)) {
                continue;
            }
            $db->create([
                'id'   => (string) $name,
                'hash' => (string) ($user['hash'] ?? ''),
                'role' => (string) ($user['role'] ?? 'editor'),
            ]);
        }
        @rename($legacy, $legacy . '.migrated');
    }

    /** @return array<string,array{hash:string,role:string}> */
    public static function users(): array
    {
        $users = [];
        foreach (self::table()->all() as $record) {
            $row = is_array($record) ? $record : (method_exists($record, 'toArray') ? $record->toArray() : (array) $record);
            $name = (string) ($row['id'] ?? '');
            if ($name === '') {
                continue;
            }
            $users[$name] = [
                'hash' => (string) ($row['hash'] ?? ''),
                'role' => (string) ($row['role'] ?? 'editor'),
            ];
        }
        return $users;
    }

    public static function hasUsers(): bool
    {
        return !self::table()->isEmpty();
    }

    public static function createUser(string $name, string $password, string $role): void
    {
        if (!preg_match('/^[A-Za-z0-9_.@-]{3,40}$/', $name)) {
            throw new HttpException(422, 'Username: 3-40 letters, digits or _ . @ -');
        }
        if (strlen($password) < 8) {
            throw new HttpException(422, 'Password must have at least 8 characters');
        }
        if (!in_array($role, self::ROLES, true)) {
            throw new HttpException(422, 'Unknown role');
        }
        $db = self::table();
        $existing = $db->where('id', $name)->first();
        if ($existing !== null) {
            throw new HttpException(422, 'That username already exists');
        }
        Store::backup(AppDb::file(), 'users');
        self::table()->create([
            'id'   => $name,
            'hash' => password_hash($password, PASSWORD_DEFAULT),
            'role' => $role,
        ]);
    }

    public static function attempt(Request $request, string $name, string $password): bool
    {
        self::throttle($request, false);
        $user = self::users()[$name] ?? null;
        // verify against a dummy hash too, so timing doesn't reveal valid usernames
        $hash = $user['hash'] ?? '$2y$10$usesomesillystringforsaltefghijklmnopqrstuvwxyzABCDEFGHIJ';
        $ok = password_verify($password, $hash) && $user !== null;
        if (!$ok) {
            self::throttle($request, true);
            return false;
        }
        self::clearThrottle($request);
        self::login($name, $user['role']);
        return true;
    }

    public static function login(string $name, string $role): void
    {
        Session::start();
        session_regenerate_id(true);
        $_SESSION['user'] = ['name' => $name, 'role' => $role];
        Csrf::rotate();
    }

    public static function logout(): void
    {
        Session::start();
        $_SESSION = [];
        session_regenerate_id(true);
    }

    public static function user(): ?array
    {
        Session::start();
        return $_SESSION['user'] ?? null;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    /** Designers pass every role check. */
    public static function hasRole(array $roles): bool
    {
        $user = self::user();
        return $user && ($user['role'] === 'designer' || in_array($user['role'], $roles, true));
    }

    // 8 failed attempts per 15 minutes per IP
    private static function throttleFile(Request $request): string
    {
        return STORAGE . '/cache/login-' . md5($request->ip()) . '.json';
    }

    private static function throttle(Request $request, bool $failed): void
    {
        $file = self::throttleFile($request);
        $data = Store::readJson($file);
        if (!$data || time() - ($data['since'] ?? 0) > 900) {
            $data = ['since' => time(), 'count' => 0];
        }
        if ($failed) {
            $data['count']++;
            @file_put_contents($file, json_encode($data), LOCK_EX);
        } elseif ($data['count'] >= 8) {
            throw new HttpException(429);
        }
    }

    private static function clearThrottle(Request $request): void
    {
        @unlink(self::throttleFile($request));
    }
}
