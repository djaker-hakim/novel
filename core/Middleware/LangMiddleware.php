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
use Novel\Core\ViewScanner;/** Reads {lang} from the URL and switches the translator to it. */
class LangMiddleware
{
    public function handle(Request $request, callable $next, array $args = []): Response
    {
        $lang = $request->param('lang', config('default_lang'));
        if (!Lang::valid($lang)) {
            throw new HttpException(404);
        }
        Lang::setLocale($lang);
        return $next($request);
    }
}
