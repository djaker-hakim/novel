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
 * Sample variables for the view editor's preview. Keep these in step with the real
 * controllers: the variables a view uses must exist here, or the preview shows an error.
 */
class PreviewData
{
    public static function for(string $view): array
    {
        return match ($view) {
            'home' => ['name' => 'Hakim', 'products' => 3],
            'about' => ['year' => 2026],
            'contact' => ['sent' => false],
            default => [],
        };
    }

    public static function names(string $view): array
    {
        return array_keys(self::for($view));
    }
}
