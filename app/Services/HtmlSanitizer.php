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

    /**
     * Removes executable content from a raw HTML ("Code") block, keeping layout markup and
     * inline styles. Parsed as HTML (not regex), so tricks like <img/onerror=...>, unquoted
     * attributes or entity-encoded "jav&#x61;script:" URLs are caught too.
     */
    public static function stripDangerous(?string $html): string
    {
        $html = (string) $html;
        if (trim($html) === '') {
            return '';
        }

        $doc = new DOMDocument('1.0', 'UTF-8');
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><div id="__root">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();

        $root = $doc->getElementById('__root');
        if (! $root) {
            return '';
        }

        $xpath = new \DOMXPath($doc);
        $banned = ['script', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'form', 'input', 'button', 'textarea', 'select', 'base', 'meta', 'link', 'svg', 'math', 'template', 'noscript', 'portal'];
        foreach (iterator_to_array($xpath->query('.//*', $root)) as $el) {
            if (in_array(strtolower($el->nodeName), $banned, true)) {
                $el->parentNode?->removeChild($el);
            }
        }

        foreach (iterator_to_array($xpath->query('.//@*', $root)) as $attr) {
            $el = $attr->ownerElement;
            $name = strtolower($attr->nodeName);
            $value = (string) $attr->nodeValue; // entities already decoded by the parser

            if (str_starts_with($name, 'on') || in_array($name, ['srcdoc', 'formaction', 'xlink:href', 'srcset'], true)) {
                $el->removeAttribute($attr->nodeName);

                continue;
            }

            if (in_array($name, ['href', 'src', 'background', 'action', 'poster', 'data', 'lowsrc', 'dynsrc'], true)) {
                $compact = preg_replace('/[\x00-\x20]+/', '', $value); // browsers ignore tabs/newlines in schemes
                if (preg_match('~^(javascript|vbscript|data|file):~i', $compact) && ! preg_match('~^data:image/(png|gif|jpe?g|webp);~i', $compact)) {
                    $el->setAttribute($attr->nodeName, '#');
                }
            }

            if ($name === 'style' && preg_match('~expression\s*\(|javascript:|behavior\s*:|-moz-binding~i', $value)) {
                $el->removeAttribute($attr->nodeName);
            }
        }

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }

        return $out;
    }
}
