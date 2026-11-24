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
class AdminController
{
    public function index(Request $request): Response
    {
        return new Response(View::core('dashboard', [
            'user'  => Auth::user(),
            'langs' => config('langs'),
        ]));
    }
}
