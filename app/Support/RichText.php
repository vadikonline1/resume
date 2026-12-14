<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

/**
 * Text formatat (din editorul WYSIWYG) păstrat ca HTML curățat.
 *
 * Pe server rămân doar etichetele de mai jos, fără atribute, în afară de href-ul linkurilor
 * (doar http, https, mailto). Orice altceva (script, style, imagini, evenimente on*) dispare.
 * Textele fără HTML (scrise înainte de editor, venite din import sau API) rămân text simplu
 * și se afișează cu nl2br.
 */
final class RichText
{
    /** Etichetele păstrate. Celelalte sunt înlocuite cu conținutul lor (textul rămâne). */
    private const ALLOWED = ['p', 'div', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'del', 'ul', 'ol', 'li', 'a', 'blockquote', 'h1', 'h2', 'h3', 'pre'];

    /** Etichete eliminate cu tot cu conținut. */
    private const DROP = ['script', 'style', 'iframe', 'object', 'embed', 'template', 'noscript', 'svg', 'math', 'head', 'title', 'form', 'input', 'textarea', 'select', 'button', 'figure', 'img', 'video', 'audio', 'picture'];

    public static function isHtml(string $value): bool
    {
        return (bool) preg_match('#</?[a-z][a-z0-9]*(\s[^<>]*)?/?>#i', $value);
    }

    /**
     * HTML sigur de salvat. Șirul gol dacă nu rămâne niciun text.
     */
    public static function clean(string $value): string
    {
        $value = trim($value);

        if ($value === '') {
            return '';
        }

        if (! self::isHtml($value)) {
            // Text simplu (din import, API, teste): rămâne așa; la afișare primește <br> (toHtml).
            return $value;
        }

        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"?><div id="rt-root">'.$value.'</div>', LIBXML_NONET | LIBXML_NOBLANKS);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $document->getElementById('rt-root');

        if (! $root instanceof DOMElement) {
            return '';
        }

        self::cleanChildren($root);

        $html = '';
        foreach (iterator_to_array($root->childNodes) as $child) {
            $html .= $document->saveHTML($child);
        }

        $html = trim((string) preg_replace('/(<br>\s*){3,}/', '<br><br>', $html));

        return self::plain($html) === '' ? '' : $html;
    }

    /**
     * HTML de afișat într-un șablon. Textul simplu (vechi) primește <br> la rânduri noi.
     */
    public static function toHtml(?string $value): string
    {
        $value = (string) $value;

        return self::isHtml($value) ? self::clean($value) : nl2br(e($value), false);
    }

    /**
     * Doar textul, pe rânduri (pentru căutare, rezumate, numărarea caracterelor, API text).
     */
    public static function plain(?string $value): string
    {
        $value = (string) $value;

        if (! self::isHtml($value)) {
            return trim($value);
        }

        $value = (string) preg_replace('#<\s*(br|/p|/div|/li|/h[1-3]|/blockquote|/pre)\s*/?>#i', "\n", $value);
        $value = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = (string) preg_replace("/[ \t\x{00A0}]+/u", ' ', $value);
        $value = (string) preg_replace("/\n\s*\n+/", "\n", $value);

        return trim(implode("\n", array_map('trim', explode("\n", $value))));
    }

    private static function cleanChildren(DOMNode $node): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof DOMText) {
                continue;
            }

            if (! $child instanceof DOMElement) {
                // Comentarii, instrucțiuni de procesare, CDATA.
                $node->removeChild($child);

                continue;
            }

            $tag = strtolower($child->tagName);

            if (in_array($tag, self::DROP, true)) {
                $node->removeChild($child);

                continue;
            }

            self::cleanChildren($child);

            if (! in_array($tag, self::ALLOWED, true)) {
                // Eticheta dispare, conținutul ei rămâne pe loc.
                while ($child->firstChild) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);

                continue;
            }

            $href = $tag === 'a' ? trim($child->getAttribute('href')) : '';

            foreach (iterator_to_array($child->attributes ?? []) as $attribute) {
                $child->removeAttribute($attribute->nodeName);
            }

            if ($tag === 'a') {
                if (preg_match('#^(https?://|mailto:)[^\s<>"]+$#i', $href)) {
                    $child->setAttribute('href', $href);
                    $child->setAttribute('rel', 'noopener nofollow');
                    $child->setAttribute('target', '_blank');
                } else {
                    while ($child->firstChild) {
                        $node->insertBefore($child->firstChild, $child);
                    }
                    $node->removeChild($child);
                }
            }
        }
    }
}
