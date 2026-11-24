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
 * View editor (designers only). Edits declared field values through translations.
 * The only source writes here are narrow ones: replacing a button's inner text
 * and a link's text/href. Raw PHP editing stays in CodeEditorController.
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