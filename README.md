# Novel

A small PHP framework with three built-in editors: a translation editor (JSON files), a view editor (editable field values with a live preview) and a code editor (PHP templates with Monaco).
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
- **designer**: translations, the view editor (field values) and the code editor (templates and PHP).
- **editor**: translations only.

Notifications appear as bottom-right toasts, coloured by type: success, error (danger), warning and info.

## Editors
- `/admin/lang` — edit the translation values in `lang/*.json`.
- `/admin/views` — visual view editor. Click a highlighted element or pick a field to change its value. It can only edit the fields declared in `Validator::rules()`; raw source stays in the code editor, except that `data-btn` and `data-href` hardcode their edited text (and URL, for links) into the template. The preview is read-only: links, forms and scripts do nothing, and clicking anything else shows "This element is not editable".
- `/admin/code` — raw source editor for `views/*.php`, with PHP/CSS/JS tabs. Syntax-checked, backed up on save, with restore. This is where layout, `data-*` fields and PHP code are changed.

Both editors keep the selected view in the URL (`/admin/views?view=about`). Toolbar state (preview width, RTL, panel, active code tab) and the last view are kept in the server session as a fallback. A `?view=` param wins on reload; otherwise the session value is used before the first view.

Each view can have companion CSS/JS in `public/assets/views/<view>.css` and `<view>.js`. Nested view names map to nested folders, and the code editor shows a **Create** button for files that do not exist yet. `view_asset_path($name, $type)` resolves and validates these paths.

## Writing a page
```php
<?php layout('layouts/main', ['title' => __('About us')]) ?>
<h1 data-title="About us"><?= __('About us') ?></h1>
<p data-text="Hello, :name"><?= __('Hello, :name', ['name' => $name]) ?></p>
<div data-text="About body"><?= __('About body') ?></div>
<img data-img="Hero image" src="<?= e(url(__('Hero image'))) ?>" alt="">
```
The data-* value is the translation key. Only the fields in `Validator::rules()` are editable in the view editor, and each is allowed only on the right tag:
`data-title` (h1–h6), `data-text` (div, p), `data-img` (img), `data-href` (a) and `data-btn` (button). `data-btn` edits the button label with a plain text input (no Quill) and hardcodes it into the button's inner text. `data-href` has two plain inputs: link text and URL; both are hardcoded into the `<a>` tag. Other fields save translation values.

Controller data for a view goes in the controller. Matching sample data for the view editor's preview goes in `core/Controllers/PreviewData.php`.

## CMS pages (backend)
Dynamic public pages can be created without editing route/controller files by hand. Page metadata lives in `storage/pages.json`; each page has a view in `views/pages/...` and a handler in `pages/`.

- Routes are registered by `PageRoutes::register($router, $L)` in `routes/web.php` and dispatched by `SiteController::dynamic()`.
- Handlers return view data as an `array`, return a `Response`, or return a `Closure(Request $request, array $page): array|Response`.
- Admin UI: `/admin/pages` (designer-only) provides a CRUD table with search, filters, pagination, and a create/edit modal. The modal edits page details and advanced path/method fields; script is a path under `pages/` (no script code editor in the modal).
- Backend API: `GET/POST /admin/api/pages*` (`list`, `show?id=...`, `save`, `delete`). `save` accepts optional `view_code` and `handler_code`; `delete` accepts optional `delete_files`.
- The Code editor can edit page views/assets; script files in `pages/` are not yet browsed by the Code editor.

## Routes
`core/routes/routes.php` for Novel/admin routes, `routes/web.php` for site routes. Clean URLs, `{lang}` limited to the languages in `config.php`. CMS-created pages are registered from `storage/pages.json` after static site routes.
