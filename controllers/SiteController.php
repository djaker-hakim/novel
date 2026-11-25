<?php
namespace Novel\Controllers;

use Novel\Core\HttpException;
use Novel\Core\PageStore;
use Novel\Core\Request;
use Novel\Core\Response;
use Novel\Core\View;

class SiteController
{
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
            if (str_starts_with($handler, 'controllers/pages/')) {
                $handler = substr($handler, strlen('controllers/pages/'));
            }
            if ($handler === '' || str_contains($handler, '..') || !preg_match('#^[a-z0-9][a-z0-9_/-]*\.php$#', $handler)) {
                throw new HttpException(500, 'Invalid page script');
            }

            $file = PAGE_SCRIPTS_DIR . '/' . $handler;
            if (!is_file($file)) {
                throw new HttpException(500, 'Page script not found');
            }

            $result = require $file;
            if ($result instanceof \Closure) {
                $result = $result($request, $page);
            }

            if ($result instanceof Response) {
                return $result;
            }
            if (!is_array($result)) {
                throw new HttpException(500, 'Page script must return array or Response');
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
