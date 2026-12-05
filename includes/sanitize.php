<?php
/**
 * HTML sanitizer for document text. Keeps basic formatting and removes everything else,
 * so saved documents can never contain scripts, event handlers, links, images or styles.
 */

const SAN_DROP_WITH_CONTENT = ['script', 'style', 'iframe', 'object', 'embed', 'link', 'meta', 'form', 'input', 'button', 'textarea',
    'select', 'option', 'svg', 'math', 'noscript', 'template', 'head', 'title', 'applet', 'frame', 'frameset', 'base', 'audio', 'video', 'canvas'];
const SAN_ALLOWED = ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'sub', 'sup', 'h1', 'h2', 'h3', 'h4', 'ul', 'ol', 'li',
    'blockquote', 'hr', 'table', 'thead', 'tbody', 'tr', 'td', 'th', 'div'];
const SAN_ALIGNABLE = ['p', 'div', 'h1', 'h2', 'h3', 'h4', 'li', 'td', 'th', 'blockquote'];

function sanitize_html(string $html): string
{
    if (trim($html) === '') { return ''; }
    if (!class_exists('DOMDocument')) { throw new RuntimeException('The PHP "dom" extension is required.'); }
    $doc = new DOMDocument('1.0', 'UTF-8');
    $previous = libxml_use_internal_errors(true);
    $doc->loadHTML('<!DOCTYPE html><html><head><meta charset="utf-8"></head><body><div id="san-root">' . $html . '</div></body></html>', LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    $root = $doc->getElementById('san-root');
    if (!$root) { return ''; }
    sanitize_children($root);
    $out = '';
    foreach ($root->childNodes as $child) { $out .= $doc->saveHTML($child); }
    return trim($out);
}

function sanitize_children(DOMNode $parent): void
{
    foreach (iterator_to_array($parent->childNodes) as $node) {
        if ($node instanceof DOMText) { continue; }
        if (!($node instanceof DOMElement)) { $parent->removeChild($node); continue; }      // comments, processing instructions...
        $tag = strtolower($node->tagName);
        if (in_array($tag, SAN_DROP_WITH_CONTENT, true)) { $parent->removeChild($node); continue; }
        sanitize_children($node);
        if (in_array($tag, SAN_ALLOWED, true)) {
            sanitize_attributes($node, $tag);
        } else {                                                                              // unknown tag: keep its text, drop the tag
            while ($node->firstChild) { $parent->insertBefore($node->firstChild, $node); }
            $parent->removeChild($node);
        }
    }
}

function sanitize_attributes(DOMElement $el, string $tag): void
{
    $keepStyle = null;
    $keep = [];
    if (in_array($tag, SAN_ALIGNABLE, true) && $el->hasAttribute('style')
        && preg_match('/(?:^|;)\s*text-align\s*:\s*(left|right|center|justify)\s*(?:;|$)/i', $el->getAttribute('style'), $m)) {
        $keepStyle = 'text-align: ' . strtolower($m[1]) . ';';
    }
    if (in_array($tag, ['td', 'th'], true)) {
        foreach (['colspan', 'rowspan'] as $a) {
            if ($el->hasAttribute($a) && preg_match('/^[1-9]\d?$/', $el->getAttribute($a))) { $keep[$a] = $el->getAttribute($a); }
        }
    }
    foreach (iterator_to_array($el->attributes) as $attr) { $el->removeAttributeNode($attr); }
    foreach ($keep as $name => $value) { $el->setAttribute($name, $value); }
    if ($keepStyle !== null) { $el->setAttribute('style', $keepStyle); }
}

/** Plain text (a .txt template) turned into safe paragraphs. */
function text_to_html(string $text): string
{
    $paras = preg_split('/\n{2,}/', trim(str_replace("\r\n", "\n", $text))) ?: [];
    return implode("\n", array_map(fn($p) => '<p>' . nl2br(htmlspecialchars($p, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false) . '</p>', array_filter($paras, fn($p) => trim($p) !== '')));
}
