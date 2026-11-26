<?php
namespace Novel\Controllers;

use Novel\Core\Auth;
use Novel\Core\HttpException;
use Novel\Core\Request;
use Novel\Core\Response;
use Novel\Core\View;

class UsersController
{
    public function index(Request $r): Response
    {
        return new Response(View::core('users_editor', [
            'title' => 'Users',
            'bodyClass' => 'admin users',
            'users' => $this->safeUsers(),
        ]));
    }

    public function list(Request $r): Response
    {
        return Response::json(['users' => $this->safeUsers()]);
    }

    public function show(Request $r): Response
    {
        $id = trim((string) $r->input('id', ''));
        $user = Auth::findById($id);
        if (!$user) {
            throw new HttpException(404, 'User not found');
        }
        return Response::json(['user' => $this->safeUser($user)]);
    }

    public function save(Request $r): Response
    {
        $id = trim((string) $r->input('id', ''));
        $username = trim((string) $r->input('username', ''));
        $email = trim((string) $r->input('email', ''));
        $role = trim((string) $r->input('role', 'editor'));
        $password = (string) $r->input('password', '');

        if ($id !== '') {
            $user = Auth::updateUser($id, $username, $email, $password, $role);
            $current = Auth::user();
            if (is_array($current) && (string) ($current['id'] ?? '') === (string) $user['id']) {
                Auth::login($user);
            }
        } else {
            $user = Auth::createUser($username, $email, $password, $role);
        }

        return Response::json(['ok' => true, 'user' => $this->safeUser($user)]);
    }

    public function delete(Request $r): Response
    {
        $id = trim((string) $r->input('id', ''));
        $current = Auth::user();
        $currentId = is_array($current) ? (string) ($current['id'] ?? '') : '';
        Auth::deleteUser($id, $currentId);
        return Response::json(['ok' => true]);
    }

    /** @return array<int,array<string,mixed>> */
    private function safeUsers(): array
    {
        $users = array_values(Auth::users());
        usort($users, fn($a, $b) => strcasecmp((string) ($a['username'] ?? ''), (string) ($b['username'] ?? '')));
        return array_map(fn($u) => $this->safeUser($u), $users);
    }

    /** @param array<string,mixed> $user @return array<string,mixed> */
    private function safeUser(array $user): array
    {
        return [
            'id'         => (string) ($user['id'] ?? ''),
            'username'   => (string) ($user['username'] ?? ''),
            'email'      => (string) ($user['email'] ?? ''),
            'role'       => (string) ($user['role'] ?? 'editor'),
            'created_at' => (string) ($user['created_at'] ?? ''),
            'updated_at' => (string) ($user['updated_at'] ?? ''),
        ];
    }
}
