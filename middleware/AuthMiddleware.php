<?php
namespace Novel\Middleware;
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
class AuthMiddleware
{
    public function handle(Request $request, callable $next, array $args = []): Response
    {
        if (!Auth::hasUsers()) {
            return $request->wantsJson() ? Response::json(['error' => 'No users yet'], 401) : redirect('/admin/setup');
        }
        if (!Auth::check()) {
            if ($request->wantsJson()) {
                return Response::json(['error' => 'Please sign in'], 401);
            }
            return redirect('/admin/login?next=' . rawurlencode($request->path));
        }
        return $next($request);
    }
}
