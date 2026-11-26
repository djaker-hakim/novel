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
            return new Response(View::core('login', ['next' => $next, 'error' => 'Wrong username or password']), 401);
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
        return new Response(View::core('setup', [
            'error' => '',
            'db_name' => (string) config('db_name', 'novel'),
            'demo' => false,
            'username' => '',
        ]));
    }

    public function setup(Request $request): Response
    {
        if (Auth::hasUsers()) {
            throw new HttpException(403, 'Setup is already done');
        }

        $name = trim((string) $request->input('username', ''));
        $pass = (string) $request->input('password', '');
        $dbName = trim((string) $request->input('db_name', (string) config('db_name', 'novel')));
        $demo = (bool) $request->input('demo', false);

        $view = function (string $error, int $status = 422) use ($name, $dbName, $demo) {
            return new Response(View::core('setup', [
                'error' => $error,
                'db_name' => $dbName,
                'demo' => $demo,
                'username' => $name,
            ]), $status);
        };

        if ($pass !== (string) $request->input('password2', '')) {
            return $view('The two passwords differ');
        }

        $safeDb = \Novel\Core\AppDb::sanitizeName($dbName);
        if ($safeDb === '') {
            return $view('Database name must start with a letter or underscore and contain only letters, numbers, underscores');
        }

        try {
            $this->persistAppConfig(['db_name' => $safeDb]);
            \Novel\Core\AppDb::setDbName($safeDb);
            \Novel\Core\AppDb::ensure();
            \Novel\Core\AppDb::ensureTable('users');
            \Novel\Core\AppDb::ensureTable('pages');

            $user = Auth::createUser($name, '', $pass, 'designer');
            if ($demo) {
                \Novel\Core\PageStore::seedDemo();
            }
        } catch (HttpException $e) {
            return $view($e->getMessage());
        } catch (\Throwable $e) {
            return $view(config('debug') ? $e->getMessage() : 'Setup failed');
        }

        Auth::login($user);
        return redirect('/admin');
    }

    private function persistAppConfig(array $values): void
    {
        $file = STORAGE . '/app.json';
        $current = [];
        if (is_file($file)) {
            $decoded = json_decode((string) @file_get_contents($file), true);
            if (is_array($decoded)) {
                $current = $decoded;
            }
        }
        $merged = array_merge($current, $values);
        @mkdir(dirname($file), 0775, true);
        $json = json_encode($merged, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new HttpException(500, 'Could not save app configuration');
        }
        $tmp = $file . '.tmp';
        if (@file_put_contents($tmp, $json, LOCK_EX) === false || !@rename($tmp, $file)) {
            @unlink($tmp);
            throw new HttpException(500, 'Could not save app configuration');
        }
    }

    /** Only allow redirects to a path on this site. */
    private function safeNext(string $next): string
    {
        return ($next !== '' && $next[0] === '/' && strpos($next, '//') !== 0 && strpos($next, '\\') === false) ? $next : '';
    }
}
