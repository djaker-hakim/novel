<?php
namespace Novel\Core;
/**
 * Users live in storage/users.json: { "name": { "hash": "...", "role": "designer|editor" } }
 * Designers can do everything; editors only edit content.
 */
class Auth
{
    public const ROLES = ['designer', 'editor'];

    private static function file(): string
    {
        return STORAGE . '/users.json';
    }

    public static function users(): array
    {
        return Store::readJson(self::file());
    }

    public static function hasUsers(): bool
    {
        return count(self::users()) > 0;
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
        Store::mutateJson(self::file(), function (array $users) use ($name, $password, $role) {
            if (isset($users[$name])) {
                throw new HttpException(422, 'That username already exists');
            }
            $users[$name] = ['hash' => password_hash($password, PASSWORD_DEFAULT), 'role' => $role];
            return $users;
        }, 'users');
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
