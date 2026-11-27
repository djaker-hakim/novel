<?php
namespace Novel\Controllers;
use Novel\Core\EditorPreferences;
use Novel\Core\HttpException;
use Novel\Core\Lang;
use Novel\Core\Request;
use Novel\Core\Response;
use Novel\Core\Sanitizer;
use Novel\Core\Store;
use Novel\Core\Validator;
use Novel\Core\View;
use Novel\Core\ViewScanner;
/**
 * View editor (designers only). Edits declared field values by hardcoding content
 * into view templates. It does not write translation files and does not change
 * data-* key attributes. Raw PHP editing stays in CodeEditorController.
 */
class ViewEditorController extends ViewSourceController
{
    public function index(Request $r): Response
    {
        $views = ViewScanner::viewNames();
        return new Response(View::core('view_editor', [
            'views' => $views,
            'rules' => Validator::rules(),
            'lang'  => config('default_lang'),
            'prefs' => EditorPreferences::for('views', $views),
        ]));
    }

    /**
     * One call loads everything the visual editor needs: the editable fields, their
     * current values and a preview. No source, tags or backups are exposed here.
     */
    public function show(Request $r): Response
    {
        $name = $this->name($r);
        $source = (string) file_get_contents($this->file($name));

        $fields = ViewScanner::fields($source);
        $values = [];
        $byPos = [];
        foreach ($fields as $f) {
            $values[$f['key']] = Lang::get($f['key']);
            $byPos[(string) $f['cpos']][] = $f;
        }

        try {
            $html = $this->render($name, $source);
        } catch (\Throwable $e) {
            $html = '<pre>' . e($e->getMessage()) . '</pre>';
        }

        return Response::json([
            'name' => $name,
            'fields' => $fields,
            'values' => $values,
            'byPos' => $byPos,
            'html' => $html,
        ]);
    }

    /** Hardcode a field value into the view source. No translation files are written. */
    public function saveField(Request $r): Response
    {
        $name = $this->name($r);
        $cpos = (string) $r->input('cpos', '');
        $value = (string) $r->input('value', '');
        $href = (string) $r->input('href', '');
        $file = $this->file($name);
        $source = (string) file_get_contents($file);

        $updated = self::rewriteField($source, $cpos, $value, $href);
        Store::writeText($file, $updated, $this->group($name));

        return Response::json(['ok' => true]);
    }

    /** Hardcode the edited text as the button's inner content. No source is returned. */
    public function saveButton(Request $r): Response
    {
        $name = $this->name($r);
        $cpos = (string) $r->input('cpos', '');
        $value = (string) $r->input('value', '');
        $file = $this->file($name);
        $source = (string) file_get_contents($file);

        Store::writeText($file, self::rewriteButton($source, $cpos, $value), $this->group($name));

        return Response::json(['ok' => true, 'value' => $value]);
    }

    /** Replace the inner HTML of the button field starting at UTF-16 offset $cpos. */
    public static function rewriteButton(string $source, string $cpos, string $text): string
    {
        $found = false;
        foreach (ViewScanner::fields($source) as $f) {
            if ($f['attr'] === 'data-btn' && (string) $f['cpos'] === $cpos) {
                $found = true;
                break;
            }
        }
        if (!$found) {
            throw new HttpException(404, 'Button field not found');
        }

        foreach (ViewScanner::tags($source) as $t) {
            if ((string) $t['cpos'] !== $cpos) {
                continue;
            }
            $open = $t['pos'];
            $end = self::tagEnd($source, $open);
            if ($end === null || !preg_match('/<\/button\s*>/i', $source, $m, PREG_OFFSET_CAPTURE, $end + 1)) {
                throw new HttpException(422, 'Button tag is not closed');
            }
            return substr($source, 0, $end + 1)
                . Sanitizer::plain($text)
                . substr($source, $m[0][1]);
        }
        throw new HttpException(404, 'Button tag not found');
    }

    /** Hardcode the link text and href of one <a data-href> field. No source is returned. */
    public function saveLink(Request $r): Response
    {
        $name = $this->name($r);
        $cpos = (string) $r->input('cpos', '');
        $text = (string) $r->input('text', '');
        $href = (string) $r->input('href', '');
        $file = $this->file($name);
        $source = (string) file_get_contents($file);

        Store::writeText($file, self::rewriteLink($source, $cpos, $text, $href), $this->group($name));

        return Response::json(['ok' => true, 'text' => $text, 'href' => $href]);
    }

    /** Replace the inner HTML and href attribute of the link field at UTF-16 offset $cpos. */
    public static function rewriteLink(string $source, string $cpos, string $text, string $href): string
    {
        $found = false;
        foreach (ViewScanner::fields($source) as $f) {
            if ($f['attr'] === 'data-href' && (string) $f['cpos'] === $cpos) {
                $found = true;
                break;
            }
        }
        if (!$found) {
            throw new HttpException(404, 'Link field not found');
        }

        foreach (ViewScanner::tags($source) as $t) {
            if ((string) $t['cpos'] !== $cpos) {
                continue;
            }
            $open = $t['pos'];
            $end = self::tagEnd($source, $open);
            if ($end === null || !preg_match('/<\/a\s*>/i', $source, $m, PREG_OFFSET_CAPTURE, $end + 1)) {
                throw new HttpException(422, 'Link tag is not closed');
            }
            $tag = substr($source, $open, $end - $open + 1);
            $escaped = Sanitizer::plain($href);
            $replacement = ' href="' . $escaped . '"';
            if (preg_match('/\s+href\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s"\'=<>`]+)/i', $tag)) {
                $tag = preg_replace_callback('/\s+href\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s"\'=<>`]+)/i', static fn () => $replacement, $tag, 1);
            } else {
                $tag = preg_replace_callback('/\s*\/?>$/', static fn () => $replacement . '>', $tag, 1);
            }
            return substr($source, 0, $open)
                . $tag
                . Sanitizer::plain($text)
                . substr($source, $m[0][1]);
        }
        throw new HttpException(404, 'Link tag not found');
    }

    /** Rewrite a field's literal content in the view source. data-* attribute/key are preserved. */
    public static function rewriteField(string $source, string $cpos, string $value, string $href = ''): string
    {
        $field = null;
        foreach (ViewScanner::fields($source) as $f) {
            if ((string) $f['cpos'] === $cpos) {
                $field = $f;
                break;
            }
        }
        if (!$field) {
            throw new HttpException(404, 'Field not found');
        }

        return match ($field['attr']) {
            'data-btn' => self::rewriteButton($source, $cpos, $value),
            'data-href' => self::rewriteLink($source, $cpos, $value, $href),
            'data-img' => self::rewriteImage($source, $cpos, $value),
            'data-title' => self::rewriteInner($source, $cpos, $field['tag'], Sanitizer::plain($value)),
            'data-text' => self::rewriteInner($source, $cpos, $field['tag'], $value),
            default => throw new HttpException(422, 'Unsupported field type'),
        };
    }

    /** Replace inner content of a non-void element at UTF-16 offset $cpos. */
    private static function rewriteInner(string $source, string $cpos, string $tagName, string $html): string
    {
        foreach (ViewScanner::tags($source) as $t) {
            if ((string) $t['cpos'] !== $cpos) {
                continue;
            }
            $open = $t['pos'];
            $end = self::tagEnd($source, $open);
            if ($end === null || !preg_match('/<\/' . preg_quote($tagName, '/') . '\s*>/i', $source, $m, PREG_OFFSET_CAPTURE, $end + 1)) {
                throw new HttpException(422, 'Tag is not closed');
            }
            return substr($source, 0, $end + 1) . $html . substr($source, $m[0][1]);
        }
        throw new HttpException(404, 'Tag not found');
    }

    /** Replace src attribute value on an img field at UTF-16 offset $cpos. */
    private static function rewriteImage(string $source, string $cpos, string $src): string
    {
        $src = trim($src);
        if ($src !== '' && !preg_match('#^(?:[a-z][a-z0-9+.\-]*:|//|/)#i', $src)) {
            $src = '/' . ltrim($src, '/');
        }
        foreach (ViewScanner::tags($source) as $t) {
            if ((string) $t['cpos'] !== $cpos) {
                continue;
            }
            $open = $t['pos'];
            $end = self::tagEnd($source, $open);
            if ($end === null) {
                throw new HttpException(422, 'Image tag is not closed');
            }
            $tag = substr($source, $open, $end - $open + 1);
            $escaped = Sanitizer::plain($src);
            $replacement = ' src="' . $escaped . '"';
            if (preg_match('/\s+src\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s"\'=<>`]+)/i', $tag)) {
                $tag = preg_replace_callback('/\s+src\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s"\'=<>`]+)/i', static fn () => $replacement, $tag, 1);
            } else {
                $tag = preg_replace_callback('/\s*\/?>$/', static fn ($m) => $replacement . $m[0], $tag, 1);
            }
            return substr($source, 0, $open) . $tag . substr($source, $end + 1);
        }
        throw new HttpException(404, 'Image tag not found');
    }

    /** Byte offset of the '>' that closes an opening tag, ignoring quoted values. */
    private static function tagEnd(string $source, int $start): ?int
    {
        $quote = null;
        for ($i = $start, $n = strlen($source); $i < $n; $i++) {
            $ch = $source[$i];
            if ($quote !== null) {
                if ($ch === $quote) {
                    $quote = null;
                }
                continue;
            }
            if ($ch === '"' || $ch === "'") {
                $quote = $ch;
                continue;
            }
            if ($ch === '>') {
                return $i;
            }
        }
        return null;
    }
}