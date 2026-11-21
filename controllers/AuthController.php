<?php
namespace Novel\Controllers;
use Novel\Core\Auth;
use Novel\Core\Csrf;
use Novel\Core\HttpException;
use Novel\Core\Lang;
use Novel\Core\Request;
use Novel\Core\Response;
use Novel\Core\Sanitizer;
use Novel\Core\Store;
use Novel\Core\Validator;
use Novel\Core\View;
use Novel\Core\ViewScanner;
class AuthController
{
    public function loginForm(Request $request): Response
    {
        if (!Auth::hasUsers()) {
            return redirect('/admin/setup');
        }
        if (Auth::check()) {
            return redirect('/admin');
        }
        return new Response(View::core('login', ['next' => (string) $request->input('next', ''), 'error' => '']));
    }

    public function login(Request $request): Response
    {
        $next = $this->safeNext((string) $request->input('next', ''));
        try {
            $ok = Auth::attempt($request, trim((string) $request->input('username', '')), (string) $request->input('password', ''));
        } catch (HttpException $e) {
            return new Response(View::core('login', ['next' => $next, 'error' => $e->getMessage()]), $e->status);
        }
        if (!$ok) {
            return new Response(View::core('login', ['next' => $next, 'error' => 'Wrong username or password'] ), 401);
        }
        return redirect($next !== '' ? $next : '/admin');
    }

    public function logout(Request $request): Response
    {
        Auth::logout();
        return redirect('/admin/login');
    }

    /** First run only: create the first designer account. */
    public function setupForm(Request $request): Response
    {
        if (Auth::hasUsers()) {
            return redirect('/admin/login');
        }
        return new Response(View::core('setup', ['error' => '']));
    }

    public function setup(Request $request): Response
    {
        if (Auth::hasUsers()) {
            throw new HttpException(403, 'Setup is already done');
        }
        $name = trim((string) $request->input('username', ''));
        $pass = (string) $request->input('password', '');
        if ($pass !== (string) $request->input('password2', '')) {
            return new Response(View::core('setup', ['error' => 'The two passwords differ']), 422);
        }
        try {
            Auth::createUser($name, $pass, 'designer');
        } catch (HttpException $e) {
            return new Response(View::core('setup', ['error' => $e->getMessage()]), 422);
        }
        Auth::login($name, 'designer');
        return redirect('/admin');
    }

    /** Only allow redirects to a path on this site. */
    private function safeNext(string $next): string
    {
        return ($next !== '' && $next[0] === '/' && strpos($next, '//') !== 0 && strpos($next, '\\') === false) ? $next : '';
    }
}
