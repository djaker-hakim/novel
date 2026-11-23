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
    private const IMAGE_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];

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
        if ($f['size'] > config('upload_max')) {
            throw new HttpException(422, 'The file is too big');
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
        $ext = self::IMAGE_TYPES[$mime] ?? null;
        if (!$ext) {
            throw new HttpException(422, 'Only JPG, PNG, GIF or WebP images');
        }

        $rel = 'uploads/' . date('Y/m');
        $dir = PUBLIC_DIR . '/' . $rel;
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $name = bin2hex(random_bytes(8)) . '.' . $ext;
        $dest = "$dir/$name";
        $info = @getimagesize($f['tmp_name']);
        $maxW = (int) config('upload_width', 2000);

        if (function_exists('imagecreatefromstring') && $info && $info[0] > $maxW) {
            // scale down large photos so a 6 MB camera file doesn't reach the site
            $src = imagecreatefromstring((string) file_get_contents($f['tmp_name']));
            $w = $maxW;
            $h = (int) round($info[1] * $w / $info[0]);
            $dst = imagecreatetruecolor($w, $h);
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $w, $h, $info[0], $info[1]);
            match ($ext) {
                'jpg' => imagejpeg($dst, $dest, 85),
                'png' => imagepng($dst, $dest),
                'gif' => imagegif($dst, $dest),
                'webp' => imagewebp($dst, $dest, 85),
            };
        } elseif (!move_uploaded_file($f['tmp_name'], $dest)) {
            throw new HttpException(500, 'Could not store the file (check the uploads folder)');
        }
        @chmod($dest, 0644);
        return Response::json(['ok' => true, 'path' => "$rel/$name", 'url' => url("$rel/$name")]);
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
