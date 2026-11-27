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
/** Usage: 'role:admin' or 'role:admin|designer|editor'. Admins pass every role check. */
class RoleMiddleware
{
    public function handle(Request $request, callable $next, array $args = []): Response
    {
        $roles = $args ? explode('|', $args[0]) : [];
        if (!Auth::hasRole($roles)) {
            throw new HttpException(403, 'Your account cannot open this page');
        }
        return $next($request);
    }
}
