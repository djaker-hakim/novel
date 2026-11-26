<?php
namespace Novel\Core;
/**
 * Users live in database/novel.sqlite (JMM users table).
 * Body: id(uuid), username, email, password(hashed), role, created_at, updated_at.
 * Designers can do everything; editors only edit content.
 */
class Auth
{
    public const ROLES = ['designer', 'editor'];

    private static function legacyFile(): string
    {
        return STORAGE . '/users.json';
    }

    private static function table(bool $autoGenerate = true): \stm\jmm\Database
    {
        AppDb::ensureTable('users');
        self::migrateLegacy();
        self::migrateSchema();
        return AppDb::table('users', $autoGenerate);
    }

    private static function migrateLegacy(): void
    {
        $legacy = self::legacyFile();
        if (!is_file($legacy)) {
            return;
        }
        $table = AppDb::table('users', true);
        if (!$table->isEmpty()) {
            @rename($legacy, $legacy . '.migrated');
            return;
        }
        $data = Store::readJson($legacy);
        if (!is_array($data) || !$data) {
            @rename($legacy, $legacy . '.migrated');
            return;
        }
        $now = gmdate('c');
        foreach ($data as $name => $user) {
            if (!is_array($user)) {
                continue;
            }
            $username = trim((string) $name);
            if ($username === '') {
                continue;
            }
            AppDb::table('users', false)->create([
                'id'         => self::uuid(),
                'username'   => $username,
                'email'      => (string) ($user['email'] ?? ''),
                'password'   => (string) ($user['hash'] ?? $user['password'] ?? ''),
                'role'       => self::normalizeRole((string) ($user['role'] ?? 'editor')),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
        @rename($legacy, $legacy . '.migrated');
    }

    /** Migrate old DB rows (id=username, hash) to UUID + new body shape. */
    private static function migrateSchema(): void
    {
        $rows = self::rawRows();
        if (!$rows) {
            return;
        }
        $needs = false;
        foreach ($rows as $row) {
            $body = self::decodeBody($row['body'] ?? '');
            if (!is_array($body)) {
                $needs = true;
                break;
            }
            if (isset($body['hash']) && !isset($body['password'])) {
                $needs = true;
                break;
            }
            if (!isset($body['username'])) {
                $needs = true;
                break;
            }
            $id = (string) ($row['id'] ?? '');
            if ($id !== '' && !self::isModernId($id)) {
                $needs = true;
                break;
            }
        }
        if (!$needs) {
            return;
        }

        Store::backup(AppDb::file(), 'users');
        $pdo = \stm\jmm\Sqlite::connect(AppDb::file());
        $now = gmdate('c');
        $pdo->beginTransaction();
        try {
            $pdo->exec('DELETE FROM "users"');
            $insert = $pdo->prepare('INSERT INTO "users" (id, body) VALUES (:id, :body)');
            foreach ($rows as $row) {
                $oldId = (string) ($row['id'] ?? '');
                $body = self::decodeBody($row['body'] ?? '');
                if (!is_array($body)) {
                    $body = [];
                }
                $username = trim((string) ($body['username'] ?? $body['name'] ?? $oldId));
                $email = strtolower(trim((string) ($body['email'] ?? '')));
                if ($email === '' && $username !== '') {
                    $email = strtolower(preg_replace('/[^a-z0-9]+/i', '', $username) ?: 'admin') . '@novel.local';
                }
                $password = (string) ($body['password'] ?? $body['hash'] ?? '');
                $role = self::normalizeRole((string) ($body['role'] ?? 'editor'));
                $id = self::isModernId((string) ($body['id'] ?? '')) ? (string) $body['id'] : self::uuid();
                $record = [
                    'id'         => $id,
                    'username'   => $username,
                    'email'      => $email,
                    'password'   => $password,
                    'role'       => $role,
                    'created_at' => (string) ($body['created_at'] ?? $now),
                    'updated_at' => $now,
                ];
                $insert->execute(['id' => $id, 'body' => json_encode($record, JSON_UNESCAPED_SLASHES)]);
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        AppDb::reset();
    }

    /** @return array<int,array{id:string,body:string}> */
    private static function rawRows(): array
    {
        AppDb::ensureTable('users');
        $pdo = \stm\jmm\Sqlite::connect(AppDb::file());
        $rows = $pdo->query('SELECT id, body FROM "users"')->fetchAll(\PDO::FETCH_ASSOC);
        return is_array($rows) ? $rows : [];
    }

    /** @return array<string,mixed>|null */
    private static function decodeBody(string $body): ?array
    {
        $decoded = json_decode($body, true);
        return is_array($decoded) ? $decoded : null;
    }

    private static function isModernId(string $id): bool
    {
        return (bool) preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $id)
            || (bool) preg_match('/^[0-9a-f]{13,32}$/i', $id);
    }

    private static function uuid(): string
    {
        $data = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }

    private static function normalizeRole(string $role): string
    {
        return in_array($role, self::ROLES, true) ? $role : 'editor';
    }

    /** @return array<string,array{id:string,username:string,email:string,password:string,role:string,created_at:string,updated_at:string}> */
    public static function users(): array
    {
        $users = [];
        foreach (self::table()->all() as $record) {
            $row = self::toArray($record);
            $id = (string) ($row['id'] ?? '');
            if ($id === '') {
                continue;
            }
            $users[$id] = self::normalizeUser($row);
        }
        return $users;
    }

    /** @param array<string,mixed> $row @return array{id:string,username:string,email:string,password:string,role:string,created_at:string,updated_at:string} */
    private static function normalizeUser(array $row): array
    {
        $id = (string) ($row['id'] ?? '');
        $username = trim((string) ($row['username'] ?? $row['name'] ?? $id));
        return [
            'id'         => $id,
            'username'   => $username,
            'email'      => trim((string) ($row['email'] ?? '')),
            'password'   => (string) ($row['password'] ?? $row['hash'] ?? ''),
            'role'       => self::normalizeRole((string) ($row['role'] ?? 'editor')),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
        ];
    }

    /** @param mixed $record @return array<string,mixed> */
    private static function toArray($record): array
    {
        if (is_array($record)) {
            return $record;
        }
        if (is_object($record) && method_exists($record, 'toArray')) {
            return $record->toArray();
        }
        return (array) $record;
    }

    public static function hasUsers(): bool
    {
        return !self::table()->isEmpty();
    }

    public static function findById(string $id): ?array
    {
        $id = trim($id);
        if ($id === '') {
            return null;
        }
        $record = self::table()->where('id', $id)->first();
        return $record ? self::normalizeUser(self::toArray($record)) : null;
    }

    public static function findByUsername(string $username): ?array
    {
        $username = trim($username);
        if ($username === '') {
            return null;
        }
        foreach (self::users() as $user) {
            if (strcasecmp($user['username'], $username) === 0) {
                return $user;
            }
        }
        return null;
    }

    public static function findByEmail(string $email): ?array
    {
        $email = strtolower(trim($email));
        if ($email === '') {
            return null;
        }
        foreach (self::users() as $user) {
            if (strtolower($user['email']) === $email) {
                return $user;
            }
        }
        return null;
    }

    /** @return array{id:string,username:string,email:string,password:string,role:string,created_at:string,updated_at:string} */
    public static function createUser(string $username, string $email, string $password, string $role): array
    {
        $username = trim($username);
        $email = strtolower(trim($email));
        $role = self::normalizeRole($role);

        if (!preg_match('/^[A-Za-z0-9_.@-]{3,40}$/', $username)) {
            throw new HttpException(422, 'Username: 3-40 letters, digits or _ . @ -');
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new HttpException(422, 'A valid email is required');
        }
        if (strlen($password) < 8) {
            throw new HttpException(422, 'Password must have at least 8 characters');
        }
        if (!in_array($role, self::ROLES, true)) {
            throw new HttpException(422, 'Unknown role');
        }
        if (self::findByUsername($username)) {
            throw new HttpException(422, 'That username already exists');
        }
        if ($email !== '' && self::findByEmail($email)) {
            throw new HttpException(422, 'That email already exists');
        }

        $now = gmdate('c');
        $record = [
            'id'         => self::uuid(),
            'username'   => $username,
            'email'      => $email,
            'password'   => password_hash($password, PASSWORD_DEFAULT),
            'role'       => $role,
            'created_at' => $now,
            'updated_at' => $now,
        ];

        Store::backup(AppDb::file(), 'users');
        $created = self::table(false)->create($record);
        $row = self::toArray($created);
        return self::normalizeUser($row);
    }

    /** @return array{id:string,username:string,email:string,password:string,role:string,created_at:string,updated_at:string} */
    public static function updateUser(string $id, string $username, string $email, string $password, string $role): array
    {
        $id = trim($id);
        $existing = self::findById($id);
        if (!$existing) {
            throw new HttpException(404, 'User not found');
        }

        $username = trim($username);
        $email = strtolower(trim($email));
        $role = self::normalizeRole($role);

        if (!preg_match('/^[A-Za-z0-9_.@-]{3,40}$/', $username)) {
            throw new HttpException(422, 'Username: 3-40 letters, digits or _ . @ -');
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new HttpException(422, 'A valid email is required');
        }
        if ($password !== '' && strlen($password) < 8) {
            throw new HttpException(422, 'Password must have at least 8 characters');
        }
        if (!in_array($role, self::ROLES, true)) {
            throw new HttpException(422, 'Unknown role');
        }

        $byUsername = self::findByUsername($username);
        if ($byUsername && $byUsername['id'] !== $id) {
            throw new HttpException(422, 'That username already exists');
        }
        if ($email !== '') {
            $byEmail = self::findByEmail($email);
            if ($byEmail && $byEmail['id'] !== $id) {
                throw new HttpException(422, 'That email already exists');
            }
        }

        if ($existing['role'] === 'designer' && $role !== 'designer' && self::countByRole('designer') <= 1) {
            throw new HttpException(422, 'At least one designer account is required');
        }

        $record = $existing;
        $record['username'] = $username;
        $record['email'] = $email;
        $record['role'] = $role;
        $record['updated_at'] = gmdate('c');
        if ($password !== '') {
            $record['password'] = password_hash($password, PASSWORD_DEFAULT);
        }

        Store::backup(AppDb::file(), 'users');
        self::table(true)->where('id', $id)->update($record);
        return self::normalizeUser($record);
    }

    public static function deleteUser(string $id, string $currentUserId = ''): void
    {
        $id = trim($id);
        $existing = self::findById($id);
        if (!$existing) {
            throw new HttpException(404, 'User not found');
        }
        if ($currentUserId !== '' && $id === $currentUserId) {
            throw new HttpException(422, 'You cannot delete your own account');
        }
        if ($existing['role'] === 'designer' && self::countByRole('designer') <= 1) {
            throw new HttpException(422, 'At least one designer account is required');
        }

        Store::backup(AppDb::file(), 'users');
        self::table()->delete($id);
    }

    public static function countByRole(string $role): int
    {
        $role = self::normalizeRole($role);
        $count = 0;
        foreach (self::users() as $user) {
            if (($user['role'] ?? '') === $role) {
                $count++;
            }
        }
        return $count;
    }

    public static function attempt(Request $request, string $identifier, string $password): bool
    {
        self::throttle($request, false);
        $identifier = trim($identifier);
        $user = self::findByUsername($identifier);
        if (!$user && str_contains($identifier, '@')) {
            $user = self::findByEmail($identifier);
        }
        // verify against a dummy hash too, so timing doesn't reveal valid usernames
        $hash = $user['password'] ?? '$2y$10$usesomesillystringforsaltefghijklmnopqrstuvwxyzABCDEFGHIJ';
        $ok = password_verify($password, $hash) && $user !== null;
        if (!$ok) {
            self::throttle($request, true);
            return false;
        }
        self::clearThrottle($request);
        self::login($user);
        return true;
    }

    /** @param array<string,mixed> $user */
    public static function login(array $user): void
    {
        Session::start();
        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id'       => (string) ($user['id'] ?? ''),
            'username' => (string) ($user['username'] ?? $user['name'] ?? ''),
            'name'     => (string) ($user['username'] ?? $user['name'] ?? ''),
            'email'    => (string) ($user['email'] ?? ''),
            'role'     => self::normalizeRole((string) ($user['role'] ?? 'editor')),
        ];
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
        $user = $_SESSION['user'] ?? null;
        if (!is_array($user)) {
            return null;
        }
        // Backward compat for old sessions
        if (!isset($user['username']) && isset($user['name'])) {
            $user['username'] = $user['name'];
        }
        if (!isset($user['name']) && isset($user['username'])) {
            $user['name'] = $user['username'];
        }
        return $user;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    /** Designers pass every role check. */
    public static function hasRole(array $roles): bool
    {
        $user = self::user();
        return $user && (($user['role'] ?? '') === 'designer' || in_array($user['role'] ?? '', $roles, true));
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
