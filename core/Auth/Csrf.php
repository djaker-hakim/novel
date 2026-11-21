<?php
namespace Novel\Core;
class Csrf
{
    public static function token(): string
    {
        Session::start();
        if (empty($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf'];
    }

    /** Accepts the _token form field or the X-CSRF-TOKEN header (used by fetch calls). */
    public static function verify(Request $request): bool
    {
        Session::start();
        $known = $_SESSION['_csrf'] ?? '';
        $given = (string) ($request->post['_token'] ?? $request->header('x-csrf-token', ''));
        return $known !== '' && $given !== '' && hash_equals($known, $given);
    }

    public static function rotate(): void
    {
        Session::start();
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
}
