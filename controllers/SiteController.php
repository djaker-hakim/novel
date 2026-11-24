<?php
namespace Novel\Controllers;
use Novel\Core\Auth;
use Novel\Core\Csrf;
use Novel\Core\HttpException;
use Novel\Core\Lang;
use Novel\Core\PageStore;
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
class SiteController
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

    public function dynamic(Request $request): Response
    {
        $page = PageStore::matchRequest($request);
        if (!$page || empty($page['enabled'])) {
            throw new HttpException(404);
        }

        $data = [];
        $handler = (string) ($page['handler'] ?? '');
        if ($handler !== '') {
            $handler = ltrim(str_replace('\\', '/', $handler), '/');
            if ($handler === '' || str_contains($handler, '..') || !preg_match('/^[a-z0-9][a-z0-9_\/-]*\.php$/', $handler)) {
                throw new HttpException(500, 'Invalid page handler');
            }

            $file = ROOT . '/pages/' . $handler;
            if (!is_file($file)) {
                throw new HttpException(500, 'Page handler not found');
            }

            $result = require $file;
            if ($result instanceof \Closure) {
                $result = $result($request, $page);
            }

            if ($result instanceof Response) {
                return $result;
            }
            if (!is_array($result)) {
                throw new HttpException(500, 'Page handler must return array or Response');
            }
            $data = $result;
        }

        $viewName = (string) ($page['view'] ?? '');
        if ($viewName === '' || !View::validName($viewName)) {
            throw new HttpException(500, 'Invalid page view');
        }

        return view($viewName, $data);
    }
}
