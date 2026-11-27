<?php
namespace Novel\Controllers;

use Novel\Core\Auth;
use Novel\Core\HttpException;
use Novel\Core\Request;
use Novel\Core\Response;
use Novel\Core\View;

class ProfileController
{
    public function index(Request $r): Response
    {
        $user = $this->currentUser();

        return new Response(View::core('profile', [
            'title'     => 'Profile',
            'bodyClass' => 'admin profile',
            'profile'   => $this->safeUser($user),
        ]));
    }

    public function save(Request $r): Response
    {
        $current = $this->currentUser();
        $id = (string) ($current['id'] ?? '');

        $username = trim((string) $r->input('username', ''));
        $email = trim((string) $r->input('email', ''));
        $password = (string) $r->input('password', '');
        $currentPassword = (string) $r->input('current_password', '');

        if ($password !== '') {
            if ($currentPassword === '') {
                throw new HttpException(422, 'Current password is required to set a new password');
            }
            if (!password_verify($currentPassword, (string) ($current['password'] ?? ''))) {
                throw new HttpException(422, 'Current password is incorrect');
            }
        }

        $user = Auth::updateUser($id, $username, $email, $password, (string) ($current['role'] ?? 'editor'));
        Auth::login($user);

        return Response::json([
            'ok'      => true,
            'user'    => $this->safeUser($user),
            'message' => 'Profile updated',
        ]);
    }

    /** @return array<string,mixed> */
    private function currentUser(): array
    {
        $sessionUser = Auth::user();
        $id = is_array($sessionUser) ? (string) ($sessionUser['id'] ?? '') : '';
        $user = $id !== '' ? Auth::findById($id) : null;
        if (!$user) {
            throw new HttpException(401, 'Authentication required');
        }
        return $user;
    }

    /** @param array<string,mixed> $user @return array<string,string> */
    private function safeUser(array $user): array
    {
        return [
            'id'       => (string) ($user['id'] ?? ''),
            'username' => (string) ($user['username'] ?? ''),
            'email'    => (string) ($user['email'] ?? ''),
            'role'     => (string) ($user['role'] ?? 'editor'),
        ];
    }
}
