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
 * JSON translation editor. Each language is one file (lang/<code>.json).
 * Editors can change text and images here, never the views.
 */
class LangEditorController
{
    // image uploads are handled by Novel\Core\Media

    public function index(Request $r): Response
    {
        $files = [];
        foreach (config('langs') as $code) {
            $data = Store::readJson(Lang::path($code));
            $files[] = [
                'code' => $code,
                'count' => count($data),
                'untranslated' => count(array_filter($data, fn($v) => trim((string) $v) === '')),
            ];
        }
        return new Response(View::core('lang_editor', ['lang' => null, 'files' => $files, 'langs' => config('langs'), 'cfg' => []]));
    }

    public function show(Request $r): Response
    {
        $lang = $this->lang($r);
        return new Response(View::core('lang_editor', [
            'lang'  => $lang,
            'files' => [],
            'langs' => config('langs'),
            'cfg'   => ['lang' => $lang, 'default' => config('default_lang')],
        ]));
    }

    /** One page of rows, with search and the "untranslated only" filter. */
    public function list(Request $r): Response
    {
        $lang = $this->lang($r);
        $def = config('default_lang');
        $data = Store::readJson(Lang::path($lang));
        $source = Store::readJson(Lang::path($def));
        $kinds = $this->kinds();
        $keys = array_values(array_unique(array_merge(array_keys($source), array_keys($data))));
        $q = mb_strtolower(trim((string) $r->input('q', '')));
        $filter = (string) $r->input('filter', '');

        $rows = [];
        foreach ($keys as $key) {
            $value = (string) ($data[$key] ?? '');
            $untranslated = $lang !== $def && trim($value) === '';
            if ($filter === 'untranslated' && !$untranslated) {
                continue;
            }
            if ($q !== '' && mb_strpos(mb_strtolower($key . ' ' . strip_tags($value)), $q) === false) {
                continue;
            }
            $kind = $kinds[$key] ?? 'text';
            $rows[] = [
                'key' => $key,
                'value' => $value,
                'text' => mb_substr(trim(strip_tags(html_entity_decode($value, ENT_QUOTES, 'UTF-8'))), 0, 300),
                'kind' => $kind,
                'rich' => $kind === 'rich' || Sanitizer::hasMarkup($value),
                'untranslated' => $untranslated,
            ];
        }

        $perPage = (int) config('per_page', 25);
        $total = count($rows);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, (int) $r->input('page', 1)), $pages);
        return Response::json([
            'rows' => array_slice($rows, ($page - 1) * $perPage, $perPage),
            'total' => $total,
            'pages' => $pages,
            'page' => $page,
        ]);
    }

    /** Add a key or change a value; a changed key is a rename within this language file. */
    public function save(Request $r): Response
    {
        $lang = $this->lang($r);
        $key = trim((string) $r->input('key', ''));
        $old = (string) $r->input('oldKey', '');
        if ($key === '' || mb_strlen($key) > 500 || preg_match('/[\r\n]/', $key)) {
            throw new HttpException(422, 'The key is required (one line, 500 characters at most)');
        }
        $value = Sanitizer::html((string) $r->input('value', ''));
        if ($value !== '') {
            $missing = array_diff(Lang::placeholders($key), Lang::placeholders($value));
            if ($missing) {
                throw new HttpException(422, 'Missing in the translation: ' . implode(', ', $missing));
            }
        }
        Store::mutateJson(Lang::path($lang), function (array $data) use ($key, $old, $value) {
            $renaming = $old !== '' && $old !== $key;
            if (($renaming || $old === '') && array_key_exists($key, $data)) {
                throw new HttpException(422, 'This key already exists');
            }
            if ($renaming) {
                unset($data[$old]);
            }
            $data[$key] = $value;
            return $data;
        }, 'lang-' . $lang);
        Lang::forget($lang);
        return Response::json(['ok' => true]);
    }

    public function delete(Request $r): Response
    {
        $lang = $this->lang($r);
        $key = (string) $r->input('key', '');
        Store::mutateJson(Lang::path($lang), function (array $data) use ($key) {
            if (!array_key_exists($key, $data)) {
                throw new HttpException(404, 'Key not found');
            }
            unset($data[$key]);
            return $data;
        }, 'lang-' . $lang);
        Lang::forget($lang);
        return Response::json(['ok' => true]);
    }

    /** Add every key used in views and controllers to every language file (missing ones only). */
    public function sync(Request $r): Response
    {
        $def = config('default_lang');
        $keys = array_values(array_unique(array_merge(ViewScanner::allKeys(), array_keys($this->kinds()))));
        $added = [];
        foreach (config('langs') as $lang) {
            $count = 0;
            Store::mutateJson(Lang::path($lang), function (array $data) use ($keys, $lang, $def, &$count) {
                foreach ($keys as $key) {
                    if (!array_key_exists($key, $data)) {
                        $data[$key] = $lang === $def ? $key : '';
                        $count++;
                    }
                }
                return $data;
            }, 'lang-' . $lang);
            Lang::forget($lang);
            $added[$lang] = $count;
        }
        return Response::json(['ok' => true, 'added' => $added]);
    }

    /** Every data-* field in every view, with its problems. Used by the editor's overview. */
    public function fields(Request $r): Response
    {
        $views = [];
        foreach (ViewScanner::viewNames() as $name) {
            $src = (string) file_get_contents(VIEWS . "/$name.php");
            $views[] = ['name' => $name, 'fields' => ViewScanner::fields($src), 'errors' => Validator::check($src)];
        }
        return Response::json(['views' => $views, 'kinds' => $this->kinds()]);
    }

    public function upload(Request $r): Response
    {
        $f = $r->files['file'] ?? null;
        if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new HttpException(422, 'Upload failed');
        }
        $item = \Novel\Core\Media::upload($f);
        return Response::json(['ok' => true, 'path' => $item['path'], 'url' => $item['url']]);
    }

    /** Which key is used as text, rich text, image, link or plain input, taken from the data-* attributes in the views. */
    private function kinds(): array
    {
        $out = [];
        foreach (ViewScanner::viewNames() as $name) {
            foreach (ViewScanner::fields((string) file_get_contents(VIEWS . "/$name.php")) as $f) {
                $out[$f['key']] = $f['kind'];
            }
        }
        return $out;
    }

    private function lang(Request $r): string
    {
        $lang = (string) ($r->param('lang') ?? $r->input('lang', ''));
        if (!Lang::valid($lang)) {
            throw new HttpException(404, 'Unknown language');
        }
        return $lang;
    }
}
