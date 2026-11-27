<?php
namespace Novel\Controllers;

use Novel\Core\AppConfig;
use Novel\Core\HttpException;
use Novel\Core\Lang;
use Novel\Core\Request;
use Novel\Core\Response;
use Novel\Core\Store;
use Novel\Core\View;
use Novel\Core\ViewScanner;

/**
 * JSON translation editor. Each language is one file (lang/<code>.json).
 * Editors can CRUD language files and key/value pairs.
 */
class LangEditorController
{
    public function index(Request $r): Response
    {
        $files = [];
        foreach (config('langs') as $code) {
            $data = Store::readJson(Lang::path($code));
            $files[] = [
                'code' => $code,
                'count' => count($data),
                'default' => $code === config('default_lang'),
            ];
        }
        return new Response(View::core('lang_editor', [
            'lang' => null,
            'files' => $files,
            'langs' => config('langs'),
            'default' => config('default_lang'),
            'cfg' => [],
        ]));
    }

    public function show(Request $r): Response
    {
        $lang = $this->lang($r);
        return new Response(View::core('lang_editor', [
            'lang' => $lang,
            'files' => [],
            'langs' => config('langs'),
            'default' => config('default_lang'),
            'cfg' => ['lang' => $lang, 'default' => config('default_lang')],
        ]));
    }

    /** Create a new language file and register it in app config. */
    public function create(Request $r): Response
    {
        $code = trim((string) $r->input('code', ''));
        if (!preg_match('/^[a-z]{2,3}(-[A-Za-z]{2,4})?$/', $code)) {
            throw new HttpException(422, 'Invalid language code. Use e.g. fr, en, pt-BR');
        }
        $langs = config('langs', []);
        if (in_array($code, $langs, true) || is_file(Lang::path($code))) {
            throw new HttpException(422, 'This language already exists');
        }
        $file = Lang::path($code);
        if (!is_dir(LANG_DIR) && !@mkdir(LANG_DIR, 0775, true) && !is_dir(LANG_DIR)) {
            throw new HttpException(500, 'Cannot create lang directory');
        }
        Store::writeText($file, "{}\n", 'lang-' . $code);
        $langs[] = $code;
        $langs = array_values(array_unique($langs));
        $this->saveLangs($langs);
        Lang::forget($code);
        return Response::json(['ok' => true, 'code' => $code]);
    }

    /** Delete a language file and unregister it from app config. */
    public function deleteFile(Request $r): Response
    {
        $code = trim((string) $r->input('code', ''));
        if (!Lang::valid($code)) {
            throw new HttpException(404, 'Unknown language');
        }
        if ($code === config('default_lang')) {
            throw new HttpException(422, 'Cannot delete the default language');
        }
        $file = Lang::path($code);
        if (is_file($file)) {
            Store::backup($file, 'lang-' . $code);
            @unlink($file);
        }
        Lang::forget($code);
        $langs = array_values(array_filter(config('langs', []), fn($l) => $l !== $code));
        $this->saveLangs($langs);
        return Response::json(['ok' => true]);
    }

    /** One page of key/value rows, with search. */
    public function list(Request $r): Response
    {
        $lang = $this->lang($r);
        $data = Store::readJson(Lang::path($lang));
        $q = mb_strtolower(trim((string) $r->input('q', '')));

        $rows = [];
        foreach ($data as $key => $value) {
            $key = (string) $key;
            $value = is_string($value) ? $value : (is_scalar($value) ? (string) $value : '');
            if ($q !== '' && mb_strpos(mb_strtolower($key . ' ' . $value), $q) === false) {
                continue;
            }
            $rows[] = [
                'key' => $key,
                'value' => $value,
                'text' => mb_substr(trim(preg_replace('/\s+/', ' ', strip_tags($value))), 0, 300),
            ];
        }

        $perPage = max(1, (int) config('per_page', 25));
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
        $value = (string) $r->input('value', '');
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

    /** Manual import: add missing keys found in views/controllers to all language files. */
    public function sync(Request $r): Response
    {
        $def = config('default_lang');
        $keys = array_values(array_unique(array_filter(ViewScanner::allKeys(), fn($k) => is_string($k) && $k !== '')));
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

    /** Export a language file as JSON download. */
    public function export(Request $r): Response
    {
        $lang = $this->lang($r);
        $data = Store::readJson(Lang::path($lang));
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new HttpException(500, 'Could not export language file');
        }
        $name = preg_replace('/[^A-Za-z0-9_-]/', '_', $lang) . '.json';
        return new Response($json . "\n", 200, [
            'Content-Type' => 'application/json; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="' . $name . '"',
        ]);
    }

    /** Import a JSON file into an existing language (merge: imported keys overwrite). */
    public function import(Request $r): Response
    {
        $lang = $this->lang($r);
        $file = $r->files['file'] ?? null;
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new HttpException(422, 'Please choose a JSON file to import');
        }
        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0 || $size > 2 * 1024 * 1024) {
            throw new HttpException(422, 'Import file is too large');
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_file($tmp)) {
            throw new HttpException(422, 'Upload failed');
        }
        $raw = (string) file_get_contents($tmp);
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            throw new HttpException(422, 'Invalid JSON file. Expected a flat object of key/value strings.');
        }

        $incoming = [];
        foreach ($decoded as $key => $value) {
            if (!is_string($key)) {
                throw new HttpException(422, 'Import keys must be strings');
            }
            $key = trim($key);
            if ($key === '' || mb_strlen($key) > 500 || preg_match('/[\r\n]/', $key)) {
                throw new HttpException(422, 'Invalid import key: ' . mb_substr((string) $key, 0, 60));
            }
            if (!is_string($value)) {
                if (is_scalar($value) || $value === null) {
                    $value = $value === null ? '' : (string) $value;
                } else {
                    throw new HttpException(422, 'Import values must be strings: ' . mb_substr($key, 0, 60));
                }
            }
            $incoming[$key] = $value;
        }

        $count = 0;
        Store::mutateJson(Lang::path($lang), function (array $data) use ($incoming, &$count) {
            foreach ($incoming as $key => $value) {
                $data[$key] = $value;
                $count++;
            }
            return $data;
        }, 'lang-' . $lang);
        Lang::forget($lang);

        return Response::json(['ok' => true, 'imported' => $count]);
    }

    /** @param array<int,string> $langs */
    private function saveLangs(array $langs): void
    {
        AppConfig::merge(['langs' => array_values($langs)]);
        $GLOBALS['config']['langs'] = array_values($langs);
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
