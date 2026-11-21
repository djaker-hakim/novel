<?php
namespace Novel\Core;
/**
 * Everything an editor saves goes through here. Plain fields are escaped,
 * rich fields are reduced to a small whitelist of tags.
 */
class Sanitizer
{
    private const ALLOWED = ['p', 'br', 'b', 'strong', 'i', 'em', 'u', 'a', 'ul', 'ol', 'li', 'h2', 'h3', 'blockquote'];
    private const DROP = ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'textarea',
        'select', 'svg', 'math', 'link', 'meta', 'noscript', 'template', 'video', 'audio', 'canvas', 'base'];

    public static function plain(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** Turn a stored plain value back into what the editor should show. */
    public static function decode(string $stored): string
    {
        return html_entity_decode($stored, ENT_QUOTES, 'UTF-8');
    }

    /** True when a stored value contains whitelisted markup, i.e. it was saved as rich text. */
    public static function hasMarkup(string $stored): bool
    {
        return (bool) preg_match('/<\/?(p|br|b|strong|i|em|u|a|ul|ol|li|h2|h3|blockquote)\b/i', $stored);
    }

    public static function html(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }
        $previous = libxml_use_internal_errors(true);
        $doc = new \DOMDocument('1.0', 'UTF-8');
        $doc->loadHTML(
            '<meta http-equiv="Content-Type" content="text/html; charset=utf-8"><div id="cms-root">' . $html . '</div>',
            LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = (new \DOMXPath($doc))->query('//div[@id="cms-root"]')->item(0);
        if (!$root) {
            return self::plain(strip_tags($html));
        }
        self::clean($doc, $root);

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }
        $out = trim($out);
        // an empty Quill editor produces <p><br></p>
        return trim(str_replace("\xC2\xA0", ' ', strip_tags($out))) === '' ? '' : $out;
    }

    private static function clean(\DOMDocument $doc, \DOMNode $parent): void
    {
        foreach (iterator_to_array($parent->childNodes) as $node) {
            if ($node->nodeType === XML_COMMENT_NODE || $node->nodeType === XML_CDATA_SECTION_NODE || $node->nodeType === XML_PI_NODE) {
                $parent->removeChild($node);
                continue;
            }
            if (!($node instanceof \DOMElement)) {
                continue;
            }
            $tag = strtolower($node->nodeName);
            if (in_array($tag, self::DROP, true)) {
                $parent->removeChild($node);
                continue;
            }

            // Quill 2 marks bullet lists as <ol><li data-list="bullet">
            $bullet = false;
            if ($tag === 'ol') {
                foreach ($node->childNodes as $li) {
                    if ($li instanceof \DOMElement && $li->getAttribute('data-list') === 'bullet') {
                        $bullet = true;
                        break;
                    }
                }
            }

            self::clean($doc, $node);

            if (!in_array($tag, self::ALLOWED, true)) {
                while ($node->firstChild) {
                    $parent->insertBefore($node->firstChild, $node);
                }
                $parent->removeChild($node);
                continue;
            }

            if ($bullet) {
                $ul = $doc->createElement('ul');
                while ($node->firstChild) {
                    $ul->appendChild($node->firstChild);
                }
                $parent->replaceChild($ul, $node);
                $node = $ul;
            }

            self::cleanAttributes($node, $tag);
        }
    }

    private static function cleanAttributes(\DOMElement $el, string $tag): void
    {
        $href = $tag === 'a' ? $el->getAttribute('href') : '';
        $blank = $tag === 'a' && $el->getAttribute('target') === '_blank';
        foreach (iterator_to_array($el->attributes) as $attr) {
            $el->removeAttributeNode($attr);
        }
        if ($tag !== 'a') {
            return;
        }
        $probe = preg_replace('/[\x00-\x20]+/', '', $href);
        if ($probe !== '' && (!preg_match('#^([a-z][a-z0-9+.\-]*):#i', $probe, $m) || in_array(strtolower($m[1]), ['http', 'https', 'mailto', 'tel'], true))) {
            $el->setAttribute('href', trim($href));
            $el->setAttribute('rel', 'noopener noreferrer');
            if ($blank) {
                $el->setAttribute('target', '_blank');
            }
        }
    }
}
