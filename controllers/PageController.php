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
use Novel\Core\ViewScanner;/**
 * Public pages. A page with no logic is just a view; a page with logic prepares
 * variables here and hands them to the view, where __('Hello, :name', ['name' => $name]) uses them.
 */
class PageController
{
    public function root(Request $request): Response
    {
        return redirect('/' . config('default_lang'));
    }

    public function home(Request $request): Response
    {
        return view('home', [
            'name'     => 'Hakim',
            'products' => 3,
        ]);
    }

    public function about(Request $request): Response
    {
        return view('about', ['year' => (int) date('Y')]);
    }

    public function contact(Request $request): Response
    {
        return view('contact', ['sent' => false]);
    }

    public function send(Request $request): Response
    {
        // handle the form here (mail, database...). Remember csrf_field() in the form.
        return view('contact', ['sent' => true]);
    }
}
