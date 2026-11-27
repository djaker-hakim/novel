# AGENTS.md

Orientation file for an AI/code agent with no prior context. Read this first; it describes the committed application state and the editor split. Prefer opening the named files when making changes instead of scanning the whole tree.

---

## 1. What this project is

**Novel** is a small PHP 8.2 CMS/framework for shared hosting.

- Content and source files remain flat files (`lang/`, `views/`, `public/`); structured records (pages, users) are stored in a SQLite database via JMM (`djaker-hakim/jmm`).
- Composer manages autoloading and dependencies; there is no asset build step.
- Three admin editors: translations, visual view fields, and raw code.
- Roles: `admin` (everything), `designer` (everything except users and settings), `editor` (translations, dashboard, media, page editor, view site). Admins pass every role check in `Auth::hasRole()`.
- Languages come from `config.php`: `en`, `fr`, `ar`; `ar` is RTL; default is `en`.

Core files:
- `config.php` — app settings (`langs`, `rtl`, `backups`, `per_page`, upload limits, `debug`).
- `core/bootstrap.php` — defines `ROOT`, `STORAGE`, `VIEWS`, `LANG_DIR`, `PUBLIC_DIR`, `PAGE_SCRIPTS_DIR`, loads config/autoloader, sets error handler.
- `public/index.php` — the only application entry point.
- `core/routes/routes.php` — Novel/admin routes; includes site routes from `routes/web.php`.
- `routes/web.php` — site routes.
- `composer.json` — PSR-4 for `Novel\Controllers\` (`controllers/`, `core/Controllers/`) and `Novel\Middleware\` (`middleware/`, `core/Middleware/`), classmap for `core/`, helpers from `core/functions.php`.

---

## 2. Directory map

```text
controllers/            Site controllers only (public pages).
  SiteController.php    Public site routes + dynamic CMS page dispatcher.
  pages/                CMS page script/handler files.

core/
  Auth/                 Session, CSRF, password auth, login throttling.
  Controllers/          Novel/CMS admin controllers.
    AdminController.php   Admin dashboard.
    AuthController.php    Admin login/setup/logout.
    CodeEditorController.php  Raw view source, page script, CSS/JS tabs, validation, backups, restore.
    EditorPreferencesController.php  Saves whitelisted editor UI state into the session.
    LangEditorController.php  Translation language-file CRUD and key/value CRUD; manual key import from views/code.
    PagesController.php   Pages admin screen + backend CRUD API.
    ProfileController.php Self-service profile page for the signed-in admin user.
    UsersController.php   Users admin screen + backend CRUD API.
    MediaController.php   Media library admin screen + upload/delete/list API.
    SettingsController.php  App settings admin screen + save API.
    AgentController.php   AI Mode chat/status/reset API and page.
    PreviewData.php       Sample variables for previewing each view.
    ViewEditorController.php  Visual field-value editor; hardcodes field content into view source without touching translations or data-* keys.
    ViewSourceController.php  Shared read/render/analysis for the page and code editors. Never writes source.
  EditorPreferences.php Whitelisted per-session editor UI state (views/code).
  Http/                 Request, Response, Router, HttpException.
  I18n/Lang.php         Translations, RTL, placeholders, PHP-array cache.
  Pages/                CMS page metadata/store and route registration.
    PageStore.php         Page metadata validation, normalization, CRUD, request matching (SQLite via JMM).
    PageRoutes.php        Registers enabled CMS pages (localized or direct).
  Media/                Media library (public/media) scan/upload/delete helpers.
    Media.php           Flat image library: list, upload, resize, delete.
  javascript/           Build/helper scripts (admin JS bundle).
  Middleware/           Novel/CMS middleware.
    AuthMiddleware.php    Require signed-in admin user.
    CsrfMiddleware.php    Verify CSRF on unsafe methods.
    LangMiddleware.php    Set locale from {lang} route param.
    RoleMiddleware.php    Require allowed admin role.
  routes/routes.php     Novel/admin routes; includes routes/web.php.
  Storage/Store.php     Locked/atomic file writes, JSON mutate, backups.
  database/AppDb.php    JMM/SQLite wrapper for structured records (database/novel.sqlite).
  AppConfig.php         Read/merge/write storage/app.json runtime config overrides.
  Agent/                AI Mode runtime: OpenAI-compatible client, tool registry, runner, conversation store, secrets.
  View/Validator.php    Canonical editable data-* field rules.
  View/ViewScanner.php  Parses templates without executing them; finds fields/keys/tags.
  View/Sanitizer.php    HTML whitelist, plain escaping, link scheme filtering.
  View/View.php         Rendering, layouts, preview instrumentation/caching.
  views/                Built-in admin screens + _head/_foot partials.
  bootstrap.php         Bootstrap constants/config/autoload.
  functions.php         Global helpers including view_asset_path().

middleware/             Site middleware only (empty until needed).
views/                  Public templates: home.php, about.php, contact.php, layouts/, partials/, errors/.
public/
  index.php             Front controller.
  assets/admin/         admin.css, admin.js bundle, and src/ sources.
  assets/vendor/        Local Quill, Alpine; Monaco is loaded from CDN.
  assets/views/         Per-view CSS/JS companions (.gitkeep only in committed state).
  media/                Media library images (flat, no subfolders).
  uploads/              Legacy uploads (kept for existing references).
lang/                   One flat JSON map per language: en.json, fr.json, ar.json.
database/              novel.sqlite (JMM). Created on demand.
storage/                cache/, backups/, sessions/, agent/ conversations. Runtime config in app.json; secrets in secrets.json (gitignored). Legacy *.json.migrated files may remain after import.
tests/                  PHPUnit tests including Pages backend coverage.
routes/
  web.php               Site routes + CMS page registration hook.
serve.php               Built-in dev server wrapper.
core/server-router.php Static-file passthrough for the dev server.
.htaccess               Blocks source folders; forwards requests into public/.
```

---

## 3. Request lifecycle

1. Every request hits `public/index.php` (via `.htaccess` or `core/server-router.php`).
2. It requires `core/bootstrap.php`, creates `Router`, registers middleware aliases:
   - `auth` → `AuthMiddleware`
   - `role` → `RoleMiddleware`
   - `csrf` → `CsrfMiddleware`
   - `lang` → `LangMiddleware`
3. `csrf` is global middleware. Every POST/PUT/PATCH/DELETE needs a valid token.
4. `core/routes/routes.php` registers Novel/admin routes and includes `routes/web.php` for site routes.
5. `Router::handle(Request::capture())`:
   - sets `Router::$currentPath`,
   - matches method + path,
   - extracts `{param}` values into `$request->params`,
   - wraps middleware in order: global `csrf` → group `auth`/`role` → route `lang`,
   - calls `[Controller::class, 'method']($request)`,
   - converts `Response`, array (JSON) or string into a `Response`.
6. `Response::send()` adds security headers and echoes the body.

Errors: `HttpException` becomes JSON for `/api/*` or `Accept: application/json`; otherwise it renders `core/views/error.php` (or `views/errors/<status>.php` for public pages). `config('debug')` controls raw error detail.

---

## 4. Route map

### Admin auth
| Method | Path | Purpose |
|---|---|---|
| GET, POST | `/admin/login` | Login form / submit |
| GET, POST | `/admin/setup` | Create first admin |
| POST | `/admin/logout` | Logout |

### `/admin` group — `auth`, `role:admin|designer|editor`
| Method | Path | Controller |
|---|---|---|
| GET | `/admin` | `AdminController::index` dashboard |
| GET | `/admin/lang` | `LangEditorController::index` |
| GET | `/admin/lang/{lang}` | `LangEditorController::show` |
| POST | `/admin/api/lang-file/create` | `LangEditorController::create` |
| POST | `/admin/api/lang-file/delete` | `LangEditorController::deleteFile` |
| GET | `/admin/api/lang/{lang}` | `LangEditorController::list` |
| GET | `/admin/api/lang/{lang}/export` | `LangEditorController::export` (JSON download) |
| POST | `/admin/api/lang/{lang}/import` | `LangEditorController::import` (merge JSON into existing lang) |
| POST | `/admin/api/lang/{lang}/save` | `LangEditorController::save` |
| POST | `/admin/api/lang/{lang}/delete` | `LangEditorController::delete` |
| POST | `/admin/api/lang/{lang}/sync` | `LangEditorController::sync` (manual import from views/code keys) |
| GET | `/admin/profile` | `ProfileController::index` |
| POST | `/admin/api/profile/save` | `ProfileController::save` |
| POST | `/admin/api/prefs` | `EditorPreferencesController::save` (session-backed editor UI state) |
| GET | `/admin/views` | `ViewEditorController::index` |
| GET | `/admin/api/views/show` | fields + values + preview HTML only |
| POST | `/admin/api/views/field` | hardcode field content |
| POST | `/admin/api/views/button` | hardcode button inner text |
| POST | `/admin/api/views/link` | hardcode link text and href |
| GET | `/admin/media` | `MediaController::index` |
| GET | `/admin/api/media` | `MediaController::list` |
| POST | `/admin/api/media/upload` | `MediaController::upload` |
| POST | `/admin/api/media/delete` | `MediaController::delete` |
| POST | `/admin/api/media/rename` | `MediaController::rename` |

### `/admin` group — `auth`, `role:admin|designer` (code)
| Method | Path | Controller |
|---|---|---|
| GET | `/admin/code` | `CodeEditorController::index` |
| GET | `/admin/api/code` | `files` |
| GET | `/admin/api/code/read` | `read` source + analysis + assets + script + backups |
| POST | `/admin/api/code/draft` | validate unsaved view source |
| POST | `/admin/api/code/save` | write view source |
| POST | `/admin/api/code/script/draft` | validate unsaved page script |
| POST | `/admin/api/code/script/save` | write page script |
| POST | `/admin/api/code/asset/save` | write CSS/JS companion |
| GET | `/admin/api/code/backups` | list backups |
| POST | `/admin/api/code/restore` | restore a backup |
| GET | `/admin/code/preview` | saved view as visitor sees it; no UI link |

### `/admin` group — `auth`, `role:admin|designer` (pages)
| Method | Path | Controller |
|---|---|---|
| GET | `/admin/pages` | `PagesController::index` |
| GET | `/admin/api/pages` | `PagesController::list` |
| GET | `/admin/api/pages/show` | `PagesController::show` (`id` query) |
| POST | `/admin/api/pages/save` | `PagesController::save` |
| POST | `/admin/api/pages/delete` | `PagesController::delete` |

### `/admin` group — `auth`, `role:admin|designer` (AI Mode)
| Method | Path | Controller |
|---|---|---|
| GET | `/admin/ai` | `AgentController::index` |
| GET | `/admin/api/ai/status` | `AgentController::status` |
| POST | `/admin/api/ai/chat` | `AgentController::chat` |
| POST | `/admin/api/ai/reset` | `AgentController::reset` |

### `/admin` group — `auth`, `role:admin` (users)
| Method | Path | Controller |
|---|---|---|
| GET | `/admin/users` | `UsersController::index` |
| GET | `/admin/api/users` | `UsersController::list` |
| GET | `/admin/api/users/show` | `UsersController::show` (`id` query) |
| POST | `/admin/api/users/save` | `UsersController::save` |
| POST | `/admin/api/users/delete` | `UsersController::delete` |

### `/admin` group — `auth`, `role:admin` (settings)
| Method | Path | Controller |
|---|---|---|
| GET | `/admin/settings` | `SettingsController::index` |
| POST | `/admin/api/settings/save` | `SettingsController::save` |

### Public site
| Method | Path |
|---|---|
| GET | `/` → redirect to default language |
| GET | `/{lang}` |
| GET | `/{lang}/about` |
| GET, POST | `/{lang}/contact` |
| GET, POST | `/{lang}<cms-route>` | `SiteController::dynamic` for enabled CMS pages in the SQLite database |

`{lang}` is constrained to the languages in `config.php`, so it cannot swallow `/admin`. Static site routes are registered before CMS page routes; `PageStore` also rejects reserved/colliding routes.

---

## 5. Storage and persistence

### `Store` (`core/Storage/Store.php`)
- `readJson()` returns `[]` on missing/invalid files.
- `mutateJson($file, $fn, $group)` locks, backs up, writes a temp file, renames, invalidates opcache.
- `writeText($file, $content, $group)` same pattern for plain text.
- Backups live in `storage/backups/<group>/`, newest first, limited by `config('backups')` (10).
- Consecutive identical saves do not create a duplicate of the newest backup.
- Backup filenames are strict: `Ymd-His-xxxx.bak`; `backupPath()` validates this.

### `AppDb` (`core/database/AppDb.php`)
- Thin wrapper around JMM (`djaker-hakim/jmm`, `stm\jmm`). App DB is `database/novel.sqlite`.
- `AppDb::ensureTable($table)` creates DB/table on demand; `AppDb::table($table)` returns a loaded JMM `Database`.
- Structured records (pages, users) are stored as JSON bodies in SQLite `(id, body)` tables. File-based backups of the SQLite DB use `Store::backup(AppDb::file(), $group)`.

### Translations (`lang/<code>.json`)
- Flat `{ "source key": "translated value" }` map.
- The key is the source text; missing translation falls back to the key itself.
- `Lang::all()` caches a PHP array in `storage/cache/lang.<code>.php`.
- Every write through `LangEditorController` calls `Lang::forget($lang)` to clear memo + cache.
- `:placeholder` tokens in keys must be present in values; `Lang::placeholders()` enforces this on save.

### Users
- Stored in the JMM SQLite DB (`database/novel.sqlite`, `users` table) as UUID-keyed records with body fields: `username`, `email`, `password` (hashed), `role`, `created_at`, `updated_at`. Legacy `storage/users.json` is imported once if present.
- First account is created via `/admin/setup` and is an admin.
- Passwords use `password_hash`; login uses a dummy hash for timing equalization.
- 8 failed attempts per IP per 15 minutes are throttled via `storage/cache/login-<hash>.json`.

### Editor preferences
- Stored in `$_SESSION['editor_prefs']` under `views` and `code`; session files live in `storage/sessions/`.
- Never put unsaved source/text here. It is only UI state plus a view-name fallback.
- `EditorPreferences::clean()` whitelists view names, widths (`full` or 320–2000px), booleans and code tabs.

### CMS pages (SQLite/JMM)
- `PageStore` stores page metadata in `database/novel.sqlite` (JMM, `pages` table) with UUID `id` values. Legacy `storage/pages.json` is imported once if present and then renamed to `.json.migrated`.
- Each page record includes `id` (UUID), `slug`, `title`, `route`, `methods`, `view`, `handler`, `enabled`, `created_at`, `updated_at`.
- `route` can be localized (`/{lang}/pricing`) or direct (`/pricing`); default is `/{lang}/<slug>`.
- `view` is a view name under `views/` (default `<slug>`). `handler` is a script path under `controllers/pages/` (default `<slug>.php`).
- Page saves/deletes back up the SQLite DB file via `Store::backup(AppDb::file(), 'pages'|'users')` before mutation. `delete_files=true` also unlinks the view/script files.

---

## 6. Rendering, i18n and field vocabulary

### Rendering
- `view('name', $data)` renders `views/<name>.php`; `layout('layouts/main', $data)` wraps it.
- `View::core('name', $data)` renders admin screens from `core/views/`.
- `partial('name', $data)` echoes a partial from the current base (`views/` or `core/views/`).
- Public layout: `views/layouts/main.php` → `site.css` + Alpine.
- Admin layout: `core/views/_head.php` and `_foot.php` → `admin.css`, `admin.js`, Quill; Monaco only when `bodyClass === 'admin code'`.
- Active admin sidebar state comes from `Router::$currentPath`; Dashboard is active only on exact `/admin`.

### Translation helper
- `__('key', [':name' => $value])` → `Lang::get()`; placeholder values are escaped.
- `text_dir()` returns `ltr`/`rtl` from the current locale.
- `lang_url($lang)` swaps the first URL segment for another language.

### Editable fields — single source of truth: `Validator::rules()`
| Attribute | Tag allowed | Kind | Widget |
|---|---|---|---|
| `data-title` | `h1`–`h6` | `text` | Plain text input (no Quill) |
| `data-text` | `div`, `p` | `rich` | Quill in the view editor modal |
| `data-img` | `img` | `image` | upload or path |
| `data-href` | `a` | `link` | Link text + URL inputs (hardcoded) |
| `data-btn` | `button` | `input` | Plain text input (no Quill) |

- `Validator::check($source)` reports illegal tags, missing keys and overlong keys.
- `ViewScanner::fields($source)` returns static, valid fields only. PHP-dynamic attribute values are skipped.
- `ViewScanner::keys()` finds `__('...')` keys in source; `allKeys()` scans `views/`, `controllers/`, and `core/Controllers/`.
- `ViewScanner::instrument()` adds `data-cms-pos="view@utf16offset"` for click-to-edit previews. **Offsets are UTF-16 for JavaScript, not byte offsets.**
- `Sanitizer::plain()` escapes; `Sanitizer::html()` keeps a small whitelist (`p br b strong i em u a ul ol li h2 h3 blockquote`), strips attributes, allows only `http/https/mailto/tel` links and adds `rel="noopener noreferrer"`.
- Quill 2 bullet lists (`<ol data-list="bullet">`) are normalized to `<ul>` by the sanitizer.
- Translation values are stored as key/value strings in `lang/<code>.json`; the lang editor saves them through `LangEditorController::save()`.

### Adding a new editable field
1. Add the rule in `core/View/Validator.php` (`label`, `kind`, `allow`).
2. Check `ViewScanner::fields()` and `Validator::check()` behaviour.
3. Add any new UI kind to the relevant `public/assets/admin/src/*.js` source, rebuild `admin.js`, and update docs/tests.
4. Add sample data to `core/Controllers/PreviewData.php` if the view depends on it.
5. Run `vendor/bin/phpunit`.

---

## 7. Editors

### Shared editor state
- The page and code editors keep the selected page in the URL as `?page=<name>` via `CMS_initialEditorPage()` / `CMS_editorState()` in `public/assets/admin/src/00-core.js`. A valid URL param wins; otherwise the session fallback is used, then the first page. `?view=` is accepted as a legacy fallback.
- Toolbar state (preview width, RTL, panel, active code tab) is saved through `POST /admin/api/prefs` into `$_SESSION['editor_prefs']`. Values are whitelisted by `EditorPreferences::clean()`; only view names from `ViewScanner::viewNames()` are accepted.
- `?page=` is updated with `history.replaceState()`, so it always points at the current page without adding browser history entries. Unsaved source/text is never stored in the URL or session.

### `/admin/lang` — translations
- Controllers/views: `LangEditorController.php`, `core/views/lang_editor.php`.
- JS: `langFiles()` and `langEditor()` in `public/assets/admin/src/30-lang-editor.js`.
- Language files: create/delete language JSON files and register/unregister them in `storage/app.json` (`langs`).
- Key/value editor: paged, searchable, simple key + textarea value CRUD. Back button returns to the language file list.
- "Import keys from views" is manual; it adds missing keys found by `ViewScanner::allKeys()` to all language files (default gets key, others get empty string).
- Renaming a key only changes the selected language file; views are not rewritten.

### `/admin/views` — visual page editor
- Available to all admin roles. Files: `ViewEditorController.php`, `core/views/view_editor.php`, `viewEditor()` in `src/40-view-editor.js`, `CMS_fieldModal()` in `src/20-field-modal.js`, `CMS_previewPane()` in `src/10-preview.js`.
- `GET /admin/api/views/show` returns **only**:
  - `name`, `fields`, `values`, `byPos`, `html`.
- It never returns source, tags or backups; its only source writes replace button text and link text/href.
- Preview rendering:
  - `ViewSourceController::render()` sets `View::$preview = ['overrides' => [$name => $source], 'seen' => []]`, sets `Lang::$raw = false`, renders with `PreviewData::for($name)`, then resets in `finally`.
  - `View::resolve()` writes instrumented templates into `storage/cache/preview/`.
- UI behaviour:
  - Only fields from `Validator::rules()` are editable.
  - `data-btn` always starts from the button's inner text and saves it back into the template; other fields fall back to their key.
  - `data-href` starts from the link's inner text and current href and saves both back into the template; other fields fall back to their key.
  - Preview is read-only: the iframe uses `sandbox="allow-same-origin"` (no scripts/forms), and a capture-phase click handler blocks navigation. Clicking a highlighted field opens the modern `.field-modal`; any other click raises an **info** toast "This element is not editable".
  - `rich` fields use Quill; `text`, `input`, `link` (two inputs) and `image` fields use plain inputs/controls.
  - No Prev / `1 / 1` / Next pagination in the modal.
  - The shared `.editor-bar` toolbar groups the page picker, preview size/RTL controls and actions. The 375 / 768 / Full media buttons, RTL and Panel all show an `.active` state (and `aria-pressed`); a custom width from dragging shows a `px` badge.
  - `Panel` toggles the right sidebar (`sideOpen`, restored from session prefs, default `false`); its label and tooltip switch between "Show editable fields" and "Hide editable fields".
  - Field saves hardcode literal content into the view source via `POST /admin/api/views/field` (and keep `data-*` key attributes unchanged). They do not write translation files.

### `/admin/code` — raw source editor
- Admin and designer only. Files: `CodeEditorController.php`, `core/views/code_editor.php`, `codeEditor()` in `src/50-code-editor.js`.
- No preview section and no side panel in the UI. Backups/restore endpoints remain, but their UI was removed.
- Uses the same `.editor-bar` toolbar as the page editor: labelled page picker plus an icon save button whose label follows the active tab.
- `read` returns:
  - `source`, `analysis` fields (`errors`, `fields`, `values`, `keys`, `vars`, `tags`), `assets`, `script`, `backups`.
  - `assets[type] = { exists, url, source }` for `css` and `js`.
  - `script = { exists, handler, source, page_id }` for the CMS page script associated with the view, if any.
- `draft` validates unsaved source with `Validator::check()` + a render attempt; syntax errors come back as data.
- `save` refuses data-* problems and PHP parse errors, then calls `Store::writeText()` with group `view-<name>`.
- Runtime preview errors (e.g. missing sample variable) do not block a save.
- Tabs: `View`, `PHP`, `CSS`, `JS`.
  - `View` edits `views/<name>.php`; `PHP` edits the CMS page handler in `controllers/pages/` when the view belongs to a page.
  - Existence dot shown on PHP/CSS/JS tabs when the file exists.
  - Missing PHP/CSS/JS shows an empty state with **Create**.
  - Save button label changes to `Save view` / `Save PHP` / `Save CSS` / `Save JS`.
  - Dirty state is tracked per tab.
- Monaco:
  - Loaded only when `bodyClass === 'admin code'` (`_head.php` CSS, `_foot.php` loader/worker).
  - `automaticLayout: false` to prevent the editor section growing; layout is explicit on tab switch, open/create/restore and window resize.
  - `.split` has a definite height in `admin.css`; `.editor-host` uses `flex:1; min-height:0`.

**Important:** `url()` does **not** prepend `/admin`. Use `url('admin/views')` / `url('admin/code')`, not `url('/admin/views')`.

---

## 8. CMS pages (backend)

Dynamic CMS pages with an admin/designer admin screen and backend API. Page views/assets are edited in the Code editor; page scripts live in `controllers/pages/`.

### Files
- `core/Pages/PageStore.php` — validates/normalizes page metadata, persists `storage/pages.json`, matches requests.
- `core/Pages/PageRoutes.php` — registers enabled CMS pages as localized (`/{lang}/...`) or direct (`/...`) routes.
- `core/Controllers/PagesController.php` — Pages admin screen + backend CRUD API.
- `core/views/pages_editor.php` — Pages CRUD UI (table + modal).
- `public/assets/admin/src/60-pages.js` — `pagesEditor()` Alpine component.
- `controllers/SiteController.php` — `dynamic(Request)` resolves the page, runs its script, renders its view.
- `controllers/pages/` — page script files. `views/` — page view templates.

### Page record
```php
[
  'id' => 'page_...', 'slug' => 'pricing', 'title' => 'Pricing',
  'route' => '/{lang}/pricing', 'methods' => ['GET'],
  'view' => 'pricing', 'handler' => 'pricing.php',
  'enabled' => true, 'created_at' => '...', 'updated_at' => '...',
]
```

### Routes
- `route` may be `/{lang}/pricing` (registered as `/{lang:...}/pricing` with `lang` middleware) or `/pricing` (direct route, no lang middleware).
- Default create route is `/{lang}/<slug>`.
- `PageRoutes` registers after static routes; static routes win. `PageStore` rejects reserved/colliding routes.

### Script contract
Scripts live in `PAGE_SCRIPTS_DIR` and are resolved from stored `handler` paths like `<slug>.php`. A script may return:
- `array` — view data passed to `view($page['view'], $data)`;
- `Response` — returned directly;
- `Closure(Request $request, array $page): array|Response` — invoked, then handled as above.

### API / UI
Admin/designer-only, CSRF-protected, JSON:
- `GET /admin/pages` — Pages admin screen.
- `GET /admin/api/pages` — list pages.
- `GET /admin/api/pages/show?id=...` — one page plus `handler_code` and `view_exists`.
- `POST /admin/api/pages/save` — create/update. Body: `id?`, `title`, `slug`, `route`, `methods`, `view`, `handler`, `enabled`, optional `view_code`, `handler_code`.
- `POST /admin/api/pages/delete` — body: `id`, optional `delete_files` (default `false`).

The Pages UI modal edits title, slug, enabled, route, view, script path, and methods. Route is manual; description explains `/{lang}/...` vs direct `/...`. Script code is not edited in the modal (API still accepts `handler_code`).

### Validation / gotchas
- `view` must be a valid view name under `views/`. `handler` must be a safe `.php` path under `controllers/pages/`.
- Route+method collisions, duplicate slug/view/handler are rejected by `PageStore`.
- Direct routes whose first segment is a configured lang are rejected to avoid `/{lang}/...` ambiguity.
- The Code editor's `PHP` tab edits the CMS page handler associated with the selected view. Scripts for pages not tied to an existing view can still be edited via API `handler_code` or directly.
- `PagesController::save()` writes metadata before view/script files; treat file-write failures as partial-save errors to harden later.

---

## 9. Per-view CSS/JS companions

### `view_asset_path($name, $type)` in `core/functions.php`
Returns:
```php
['path' => public/assets/views/<name>.<type>, 'url' => ..., 'exists' => bool]
```

Rules:
- `$type` must be `css` or `js` (case-insensitive).
- `$name` must be non-empty and match `^[A-Za-z0-9_/-]+$`.
- Rejects names containing `...`, leading/trailing `/`, or `//`.
- Parent folders are created automatically (including on read).
- `asset()` appends `?v=<mtime>` when the file exists.

Examples:
- `view_asset_path('home', 'css')` → `public/assets/views/home.css`
- `view_asset_path('shop/item', 'js')` → `public/assets/views/shop/item.js`

### Saving
- `POST /admin/api/code/asset/save` with `{ name, type, source }`.
- `CodeEditorController::saveAsset()` calls `view_asset_path()`, then `Store::writeText()` with group `view-<name>-<type>`.
- Creating an empty file is valid; that is how a new tab is added.
- The response refreshes `exists`, `url`, `source` and backups.

**Important:** companion files are editable in the code editor but are **not auto-injected** into rendered layouts. `views/layouts/main.php` has no hook for them. Add `<link>`/`<script>` tags manually if needed.

---

## 10. Frontend conventions

- `CMS` global is injected in `_head.php`: `{ base, csrf }`.
- `CMS_api(path, body)` in `public/assets/admin/src/00-core.js`:
  - no `body` → GET,
  - with `body` → POST JSON,
  - always sends `Accept: application/json` and `X-CSRF-TOKEN`,
  - prefixes `${CMS.base}/admin/`,
  - returns `{ ok: true, ...data }` or `{ ok: false, error, errors }`.
- Alpine components:
  - `langEditor(cfg)` — translation editor.
  - `viewEditor(cfg)` — visual editor.
  - `codeEditor(cfg)` — code editor.
  - `cmsToasts()` — bottom-right toast host in `core/views/_head.php`; `CMS_toast(text, type)` pushes to it and the `CMS_flash()` mixin gives every editor `this.flash(text, type)`. Types: `success`, `danger`, `warning`, `info` (danger stays longest). There are no inline `.msg` paragraphs in the editor screens.
- Quill instances are declared with `let quill = null` outside the returned component so Alpine does not proxy them.
- Admin CSS lives in `public/assets/admin/admin.css`; keep editor layout changes there.
- Admin JS source files live in `public/assets/admin/src/`; `public/assets/admin/admin.js` is the generated bundle. Edit source files and rebuild with `node core/javascript/build-admin-js.mjs`. No bundler/transpiler for CSS - edit CSS directly. Re-check syntax after changes.

---

## 11. Commands

```bash
composer install
php serve.php            # http://127.0.0.1:8080
php serve.php 8081       # custom port
vendor/bin/phpunit       # or: composer test
node core/javascript/build-admin-js.mjs
node --check public/assets/admin/admin.js
php -l path/to/changed.php
```

Before finishing a change, run PHPUnit; if admin JS sources changed, run `node core/javascript/build-admin-js.mjs` and `node --check public/assets/admin/admin.js`; and run `php -l` on changed PHP files.

---

## 12. Rules for agents

1. Preserve role separation: `admin` has full access; `designer` has everything except users and settings; `editor` has translations, dashboard, media, page editor, and view site. Keep route groups in `core/routes/routes.php` aligned with that matrix, and remember `Auth::hasRole()` treats admins as superusers.
2. Never expose raw view source through `/admin/views` or its API.
3. Keep `Validator::rules()` as the single definition of editable fields; update docs/tests when it changes.
4. All editor writes must go through `Store` (locking + backups + atomic rename) and value writes through `Sanitizer`.
5. All admin POSTs need CSRF. Use `CMS_api()` or `csrf_field()`.
6. Escape output with `e()`; use `asset()`/`url()` helpers rather than hard-coded base paths.
7. Do not reintroduce a preview pane or panel into `/admin/code`; those belong to `/admin/views`.
8. Do not auto-load per-view CSS/JS unless explicitly requested.
9. Structured records use JMM/SQLite (`database/novel.sqlite`) through `AppDb`/store classes; keep source/content files flat where they already are. Avoid adding a separate database server or heavy build tooling.
10. Update `README.md` and `tests/` when adding user-facing editor behaviour.

---

## 13. Known traps / gotchas

- `url('admin/code')` → `/admin/code`; `url('/admin/code')` also works but project convention omits the leading slash.
- `Router::$currentPath` drives active sidebar links; exact-match only for `/admin`.
- `ViewScanner` byte offsets are for PHP; `cpos` values are UTF-16 for browser JS.
- `View::$preview` is static and must always be reset in `finally`.
- `Lang::$raw = true` shows source keys instead of translations; the preview resets it to `false`.
- `Store::backup()` only dedupes against the newest backup.
- Backup groups: PHP source = `view-<name>`, CSS/JS = `view-<name>-css` / `view-<name>-js`.
- `/admin/code/preview` still exists but has no UI link.
- Legacy view-editor source routes (`/api/views/read`, `/draft`, `/save`, `/backups`, `/restore`, `/views/preview`) were removed; use the `/api/code/*` equivalents.
- Code editor JS still has unused `restore()`/`goto()` helpers after panel removal; no UI triggers them.
- Monaco worker is loaded from unpkg; offline deployments need a local copy.
- Quill CSS is loaded on all admin pages; Monaco CSS/JS only on `body.admin.code`.
- `tests/ViewAssetPathTest.php` defines `ROOT` and `PUBLIC_DIR` itself when needed.
- `PAGE_SCRIPTS_DIR` is defined in `core/bootstrap.php`; CMS page scripts resolve under it.
- CMS page scripts live in `controllers/pages/`. The Code editor's `PHP` tab edits the handler for the page associated with the selected view; the Pages UI edits script paths only. Use the Pages API `handler_code` or edit files directly for scripts not tied to a view.
- `PageStore` defaults route to `/{lang}/<slug>`, view to `<slug>`, handler to `<slug>.php`; `PagesController::save()` writes metadata before view/script files.

---

## 14. Where to start for common tasks

| Task | Start here |
|---|---|
| Add/change a route | `core/routes/routes.php` for Novel/admin routes or `routes/web.php` for site routes, then the controller and `_head.php`/`dashboard.php` if nav is needed |
| Add an editable field | `core/View/Validator.php`, `core/View/ViewScanner.php`, `core/Controllers/PreviewData.php`, tests |
| Change visual editor UI | `core/views/view_editor.php`, `public/assets/admin/src/40-view-editor.js` (and shared src files), `admin.css` |
| Change code editor UI | `core/views/code_editor.php`, `public/assets/admin/src/50-code-editor.js`, `admin.css` |
| Change asset validation | `core/functions.php` (`view_asset_path`), `tests/ViewAssetPathTest.php` |
| Debug save/backups | `core/Storage/Store.php` and the controller's `save*` method |
| Debug translations | `core/I18n/Lang.php`, `LangEditorController.php`, `lang/<code>.json` |
| Debug preview | `ViewSourceController::render()`, `View::$preview`, `PreviewData.php` |
| Debug CMS pages | `core/Pages/PageStore.php`, `core/Pages/PageRoutes.php`, `core/Controllers/PagesController.php`, `controllers/SiteController.php::dynamic()`, `routes/web.php`, `database/novel.sqlite`, `controllers/pages/` |
| Change app settings | `core/Controllers/SettingsController.php`, `core/views/settings_editor.php`, `public/assets/admin/src/90-settings.js`, `core/AppConfig.php`, `config.php`, `storage/app.json` |
| Change profile/self-service account | core/Controllers/ProfileController.php, core/views/profile.php, public/assets/admin/src/75-profile.js, core/routes/routes.php, core/Auth/Auth.php |
| Change AI Mode / agent tools | `core/Controllers/AgentController.php`, `core/Agent/*`, `core/views/ai_mode.php`, `public/assets/admin/src/100-ai-mode.js`, `storage/secrets.json` |
