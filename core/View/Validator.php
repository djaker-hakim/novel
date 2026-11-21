<?php
namespace Novel\Core;
/**
 * Which data-* attribute is allowed on which tag. One definition, used by the view
 * editor (to hide impossible fields), by the page-fields screen, and on save.
 */
class Validator
{
    private const NO_CONTENT = ['html', 'head', 'meta', 'link', 'script', 'style', 'base', 'noscript', 'title', 'svg', 'img',
        'input', 'select', 'textarea', 'br', 'hr', 'wbr', 'source', 'track', 'area', 'col', 'embed', 'param', 'iframe',
        'video', 'audio', 'canvas', 'object', 'table', 'thead', 'tbody', 'tfoot', 'tr', 'ul', 'ol', 'dl'];
    private const NO_BACKGROUND = ['html', 'head', 'meta', 'link', 'script', 'style', 'base', 'noscript', 'title', 'svg', 'img',
        'input', 'select', 'textarea', 'br', 'hr', 'wbr', 'source', 'track', 'area', 'col', 'embed', 'param', 'iframe',
        'video', 'audio', 'canvas', 'object'];
    private const NO_TOOLTIP = ['html', 'head', 'meta', 'link', 'script', 'style', 'base', 'noscript', 'title'];
    private const BLOCK_TEXT = ['p', 'div', 'li', 'td', 'th', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'section',
        'article', 'aside', 'header', 'footer', 'main', 'dd', 'dt', 'figcaption'];

    /** kind drives the widget in the lang editor: text | rich | image | link */
    public static function rules(): array
    {
        return [
            'data-text'    => ['label' => 'Text',             'kind' => 'text',  'deny'  => self::NO_CONTENT,
                               'hint' => 'Plain text. Not for images, inputs or elements that only contain other elements.'],
            'data-rich'    => ['label' => 'Rich text',        'kind' => 'rich',  'allow' => self::BLOCK_TEXT,
                               'hint' => 'Formatted text (Quill). Block elements only: p, div, li, h1-h6...'],
            'data-img'     => ['label' => 'Image',            'kind' => 'image', 'allow' => ['img'],
                               'hint' => 'Image upload. Only on <img>.'],
            'data-alt'     => ['label' => 'Image description', 'kind' => 'text', 'allow' => ['img'],
                               'hint' => 'Alt text. Only on <img>.'],
            'data-href'    => ['label' => 'Link address',     'kind' => 'link',  'allow' => ['a'],
                               'hint' => 'Link URL. Only on <a>.'],
            'data-bg'      => ['label' => 'Background image', 'kind' => 'image', 'deny'  => self::NO_BACKGROUND,
                               'hint' => 'CSS background image upload.'],
            'data-tooltip' => ['label' => 'Tooltip',          'kind' => 'text',  'deny'  => self::NO_TOOLTIP,
                               'hint' => 'Text shown on hover (title attribute).'],
        ];
    }

    public static function isRule(string $attr): bool
    {
        return isset(self::rules()[$attr]);
    }

    public static function allows(string $attr, string $tag): bool
    {
        $rule = self::rules()[$attr] ?? null;
        if (!$rule) {
            return false;
        }
        $tag = strtolower($tag);
        if (isset($rule['allow'])) {
            return in_array($tag, $rule['allow'], true);
        }
        return !in_array($tag, $rule['deny'] ?? [], true);
    }

    /** Attributes that make sense on this tag. */
    public static function allowedFor(string $tag): array
    {
        return array_values(array_filter(array_keys(self::rules()), fn($a) => self::allows($a, $tag)));
    }

    /** Problems in a template's data-* attributes: [['line','tag','attr','message'], ...] */
    public static function check(string $source): array
    {
        $errors = [];
        $seen = [];
        foreach (ViewScanner::tags($source) as $t) {
            foreach ($t['attrs'] as $attr => $info) {
                if (!self::isRule($attr)) {
                    continue;
                }
                if (!self::allows($attr, $t['name'])) {
                    $rule = self::rules()[$attr];
                    $where = isset($rule['allow'])
                        ? 'only be used on ' . implode(', ', array_map(fn($x) => "<$x>", array_slice($rule['allow'], 0, 6))) . (count($rule['allow']) > 6 ? ' ...' : '')
                        : 'not be used on <' . $t['name'] . '>';
                    $errors[] = ['line' => $t['line'], 'tag' => $t['name'], 'attr' => $attr,
                        'message' => "$attr can $where (found on <{$t['name']}>)."];
                    continue;
                }
                if (!$info['dynamic']) {
                    $key = html_entity_decode($info['value'], ENT_QUOTES, 'UTF-8');
                    if (trim($key) === '') {
                        $errors[] = ['line' => $t['line'], 'tag' => $t['name'], 'attr' => $attr,
                            'message' => "$attr on <{$t['name']}> needs a key, e.g. $attr=\"home.title\"."];
                    } elseif (mb_strlen($key) > 500) {
                        $errors[] = ['line' => $t['line'], 'tag' => $t['name'], 'attr' => $attr,
                            'message' => "$attr key is too long."];
                    }
                }
            }
        }
        return $errors;
    }
}
