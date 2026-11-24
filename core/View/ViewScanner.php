<?php
namespace Novel\Core;
/**
 * Reads template source (HTML mixed with PHP) without executing it.
 * PHP blocks are masked with a filler byte of the same length, so offsets stay valid.
 */
class ViewScanner
{
    private const FILL = "\x01";

    public static function mask(string $src): string
    {
        $fill = fn($m) => str_repeat(self::FILL, strlen($m[0]));
        $m = preg_replace_callback('/<\?(?:php|=)?.*?(?:\?>|\z)/s', $fill, $src);
        $m = preg_replace_callback('/<!--.*?(?:-->|\z)/s', $fill, $m);
        return preg_replace_callback('/(<(script|style)\b[^>]*>)(.*?)(<\/\2\s*>|\z)/is', function ($x) {
            return $x[1] . str_repeat(self::FILL, strlen($x[3])) . $x[4];
        }, $m);
    }

    /**
     * Every opening tag: name, byte offset, UTF-16 offset (what JavaScript uses), line, attributes.
     * Attribute values that contain PHP are flagged dynamic.
     */
    public static function tags(string $src): array
    {
        $masked = self::mask($src);
        $tagRe = '/<([a-zA-Z][a-zA-Z0-9:-]*)((?:\s+[^\s"\'<>\/=]+(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s"\'=<>`]+))?)*)\s*\/?>/';
        $attrRe = '/([^\s"\'<>\/=]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'=<>`]+)))?/';
        if (!preg_match_all($tagRe, $masked, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            return [];
        }
        $tags = [];
        $lastByte = 0;
        $lastU16 = 0;
        $line = 1;
        foreach ($found as $m) {
            $pos = $m[0][1];
            $lastU16 += self::utf16len(substr($src, $lastByte, $pos - $lastByte));
            $line += substr_count($src, "\n", $lastByte, $pos - $lastByte);
            $lastByte = $pos;

            $attrs = [];
            if ($m[2][0] !== '' && preg_match_all($attrRe, $m[2][0], $am, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
                foreach ($am as $a) {
                    $value = '';
                    $dynamic = strpos($a[1][0], self::FILL) !== false;
                    for ($i = 2; $i <= 4; $i++) {
                        if (isset($a[$i]) && $a[$i][1] >= 0 && $a[$i][0] !== '') {
                            $value = substr($src, $m[2][1] + $a[$i][1], strlen($a[$i][0]));
                            $dynamic = $dynamic || strpos($a[$i][0], self::FILL) !== false;
                        }
                    }
                    $attrs[strtolower($a[1][0])] = ['value' => $value, 'dynamic' => $dynamic];
                }
            }
            $tags[] = [
                'name'    => strtolower($m[1][0]),
                'rawName' => $m[1][0],
                'pos'     => $pos,
                'cpos'    => $lastU16,
                'line'    => $line,
                'attrs'   => $attrs,
            ];
        }
        return $tags;
    }

    private static function utf16len(string $s): int
    {
        return $s === '' ? 0 : intdiv(strlen(mb_convert_encoding($s, 'UTF-16LE', 'UTF-8')), 2);
    }

    /** Add data-cms-pos="view@offset" to each opening tag (preview only, never saved). */
    public static function instrument(string $src, string $viewName): string
    {
        $skip = ['html', 'head', 'meta', 'link', 'title', 'script', 'style', 'base', 'noscript'];
        $out = '';
        $last = 0;
        foreach (self::tags($src) as $t) {
            if (in_array($t['name'], $skip, true)) {
                continue;
            }
            $after = $t['pos'] + 1 + strlen($t['rawName']);
            $out .= substr($src, $last, $after - $last) . ' data-cms-pos="' . $viewName . '@' . $t['cpos'] . '"';
            $last = $after;
        }
        return $out . substr($src, $last);
    }

    /** Translation keys used in a source file: __('key') and __("key"). */
    public static function keys(string $src): array
    {
        $re = '/(?<![\w$>:\\\\])__\(\s*(?:\'((?:[^\'\\\\]|\\\\.)*)\'|"((?:[^"\\\\$]|\\\\.)*)")/s';
        $keys = [];
        if (preg_match_all($re, $src, $m, PREG_SET_ORDER)) {
            foreach ($m as $x) {
                $key = (isset($x[2]) && $x[2] !== '')
                    ? stripcslashes($x[2])
                    : strtr($x[1], ["\\\\" => "\\", "\\'" => "'"]);
                if ($key !== '') {
                    $keys[$key] = true;
                }
            }
        }
        return array_keys($keys);
    }

    /** Every key used in views and controllers. */
    public static function allKeys(): array
    {
        $keys = [];
        foreach ([VIEWS, ROOT . '/controllers', ROOT . '/core/Controllers'] as $dir) {
            foreach (self::phpFiles($dir) as $file) {
                foreach (self::keys((string) file_get_contents($file)) as $k) {
                    $keys[$k] = true;
                }
            }
        }
        return array_keys($keys);
    }

    /** Editable fields declared with data-* attributes (static values only, tag/attribute pairs the validator accepts). */
    public static function fields(string $src): array
    {
        $out = [];
        foreach (self::tags($src) as $t) {
            foreach ($t['attrs'] as $attr => $info) {
                if (!Validator::isRule($attr) || $info['dynamic'] || trim($info['value']) === '') {
                    continue;
                }
                if (!Validator::allows($attr, $t['name'])) {
                    continue;
                }
                $out[] = [
                    'attr' => $attr,
                    'kind' => Validator::rules()[$attr]['kind'],
                    'label' => Validator::rules()[$attr]['label'],
                    'key'  => html_entity_decode($info['value'], ENT_QUOTES, 'UTF-8'),
                    'tag'  => $t['name'],
                    'line' => $t['line'],
                    'cpos' => $t['cpos'],
                ];
            }
        }
        return $out;
    }

    /** View names relative to views/, without .php. */
    public static function viewNames(): array
    {
        $names = [];
        foreach (self::phpFiles(VIEWS) as $file) {
            $names[] = substr(str_replace('\\', '/', substr($file, strlen(VIEWS) + 1)), 0, -4);
        }
        sort($names);
        return $names;
    }

    private static function phpFiles(string $dir): array
    {
        if (!is_dir($dir)) {
            return [];
        }
        $files = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if ($f->isFile() && substr($f->getFilename(), -4) === '.php') {
                $files[] = $f->getPathname();
            }
        }
        return $files;
    }
}
