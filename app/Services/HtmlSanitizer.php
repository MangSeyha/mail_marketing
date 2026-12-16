<?php

namespace App\Services;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Small allow-list sanitizer for rich text coming from the email builder.
 */
class HtmlSanitizer
{
    private const ALLOWED = [
        'p' => [], 'br' => [], 'b' => [], 'strong' => [], 'i' => [], 'em' => [], 'u' => [],
        's' => [], 'a' => ['href', 'title', 'target'], 'ul' => [], 'ol' => [], 'li' => [],
        'span' => [], 'div' => [], 'h1' => [], 'h2' => [], 'h3' => [], 'h4' => [],
        'blockquote' => [], 'small' => [], 'sup' => [], 'sub' => [],
    ];

    public static function clean(?string $html): string
    {
        $html = trim((string) $html);
        if ($html === '') {
            return '';
        }

        $doc = new DOMDocument('1.0', 'UTF-8');
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><div id="__root">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();

        $root = $doc->getElementById('__root') ?? $doc->documentElement;
        if (! $root) {
            return e(strip_tags($html));
        }

        static::walk($root);

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }

        return $out;
    }

    private static function walk(DOMNode $node): void
    {
        // Iterate over a static copy because we mutate the tree.
        $children = iterator_to_array($node->childNodes);

        foreach ($children as $child) {
            if ($child instanceof DOMElement) {
                $tag = strtolower($child->tagName);

                if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'textarea', 'select', 'meta', 'link'], true)) {
                    $node->removeChild($child);

                    continue;
                }

                static::walk($child);

                if (! array_key_exists($tag, self::ALLOWED)) {
                    // Unwrap: keep the text/children, drop the tag.
                    while ($child->firstChild) {
                        $node->insertBefore($child->firstChild, $child);
                    }
                    $node->removeChild($child);

                    continue;
                }

                foreach (iterator_to_array($child->attributes) as $attr) {
                    $name = strtolower($attr->name);
                    if (! in_array($name, self::ALLOWED[$tag], true)) {
                        $child->removeAttribute($attr->name);
                    }
                }

                if ($tag === 'a') {
                    $href = trim($child->getAttribute('href'));
                    if ($href !== '' && ! static::safeUrl($href)) {
                        $child->removeAttribute('href');
                    }
                    $child->setAttribute('target', '_blank');
                }
            } elseif ($child->nodeType === XML_COMMENT_NODE) {
                $node->removeChild($child);
            }
        }
    }

    public static function safeUrl(string $url): bool
    {
        return (bool) preg_match('~^(https?://|mailto:|tel:|\{\{\s*[a-z_]+\s*\}\}|#)~i', trim($url));
    }

    /** Removes executable content from a raw HTML block, keeping layout markup. */
    public static function stripDangerous(?string $html): string
    {
        $html = (string) $html;
        $html = preg_replace('~<(script|iframe|object|embed|form)\b[^>]*>.*?</\1>~is', '', $html);
        $html = preg_replace('~<(script|iframe|object|embed|form)\b[^>]*/?>~is', '', $html);
        $html = preg_replace('~\son[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)~i', '', $html);
        $html = preg_replace('~(href|src)\s*=\s*(["\'])\s*javascript:[^"\']*\2~i', '$1="#"', $html);

        return $html;
    }
}
