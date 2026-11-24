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
use Novel\Core\ViewScanner;/** Runs on every route. Safe methods pass; POST/PUT/PATCH/DELETE need a valid token. */
class CsrfMiddleware
{
    public function handle(Request $request, callable $next, array $args = []): Response
    {
        if ($request->isUnsafe() && !Csrf::verify($request)) {
            throw new HttpException(419);
        }
        return $next($request);
    }
}
