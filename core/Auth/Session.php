<?php
namespace Novel\Core;
class Session
{
    /** Started lazily, so public pages send no cookie. */
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_name(config('session_name', 'lcms'));

        $path = STORAGE . '/sessions';
        if (is_dir($path) && is_writable($path)) {
            session_save_path($path);   // avoids shared /tmp on shared hosting
        }
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}
