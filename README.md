# Novel

A small PHP framework with two built-in editors: a translation editor (JSON files) and a view editor (PHP templates with live preview).
Runs on shared hosting. Uses Composer for autoloading (no build step for assets), no database.

## Install
1. Run `composer install` (generates `vendor/`).
2. Upload the folder. The site can live in the root or in `public/` (the root `.htaccess` forwards to `public/`).
3. Make `lang/`, `storage/` and `public/uploads/` writable by PHP.
4. Open `/admin/setup` and create the first account (it is a designer).
5. Add editors later from `storage/users.json` (role `editor`) or a small script using `\Novel\Core\Auth::createUser()`.

For local development: `php serve.php` then open http://127.0.0.1:8080.
Run the tests with `vendor/bin/phpunit`.

## Roles
- **designer**: translations and views (templates, data-* fields, PHP).
- **editor**: translations only.

## Writing a page
```php
<?php layout('layouts/main', ['title' => __('About us')]) ?>
<h1 data-text="About us"><?= __('About us') ?></h1>
<p data-text="Hello, :name"><?= __('Hello, :name', ['name' => $name]) ?></p>
<div data-rich="About body"><?= __('About body') ?></div>
<img data-img="Hero image" data-alt="Hero image alt" src="<?= e(url(__('Hero image'))) ?>" alt="">
```
The data-* value is the translation key. The validator only allows each field on the right tag:
`data-text` (text), `data-rich` (block text), `data-img` (img), `data-alt` (img), `data-href` (a), `data-bg` (background), `data-tooltip` (any).

Controller data for a view goes in the controller. Matching sample data for the view editor's preview goes in `controllers/PreviewData.php`.

## Routes
`routes.php` only. Clean URLs, `{lang}` limited to the languages in `config.php`.
