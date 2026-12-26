<?php

/** پالایش HTML غنی قبل از ذخیره یا نمایش مقاله. */
final class HtmlSanitizer
{
    private const ALLOWED = ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 'h2', 'h3', 'h4', 'ul', 'ol', 'li', 'a', 'img', 'blockquote'];

    public static function clean(string $html): string
    {
        $html = str_replace(["\r\n", "\r"], "\n", $html);
        if (class_exists('DOMDocument')) {
            $document = new DOMDocument();
            $previous = libxml_use_internal_errors(true);
            $document->loadHTML('<?xml encoding="UTF-8"><div id="hair-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
            $root = $document->getElementById('hair-root');
            if ($root) {
                $result = '';
                foreach ($root->childNodes as $child) {
                    $result .= self::cleanNode($document, $child);
                }
                return $result;
            }
        }
        //Fallback برای محیط‌هایی که DOM ندارد: تگ‌های خطرناک و ویژگی‌های رویدادی حذف می‌شوند.
        $html = preg_replace('#<(script|style|iframe|object|embed|form|input|button)[^>]*>.*?</\1>#is', '', $html);
        $html = strip_tags($html, '<' . implode('><', self::ALLOWED) . '>');
        // در fallback تمام attributes را حذف می‌کنیم؛ حفظ href/src بدون DOM قابل اعتماد نیست.
        // DOM در پیش‌نیاز production فعال است و نسخه کامل allowlist را پیاده می‌کند.
        $html = preg_replace('/\s+[a-zA-Z_:][-a-zA-Z0-9_:.]*\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/', '', $html);
        return $html;
    }

    private static function cleanNode(DOMDocument $document, DOMNode $node): string
    {
        if ($node instanceof DOMText) {
            return htmlspecialchars($node->nodeValue, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }
        if (!$node instanceof DOMElement) {
            return '';
        }
        $tag = strtolower($node->nodeName);
        if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button'], true)) {
            return '';
        }
        if (!in_array($tag, self::ALLOWED, true)) {
            $result = '';
            foreach ($node->childNodes as $child) {
                $result .= self::cleanNode($document, $child);
            }
            return $result;
        }
        $attributes = '';
        if ($tag === 'a') {
            $href = $node->getAttribute('href');
            if (preg_match('~^(https?://|mailto:|tel:|/#)~i', $href)) {
                $attributes .= ' href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '"';
                $attributes .= ' target="_blank" rel="noopener noreferrer nofollow"';
            }
        } elseif ($tag === 'img') {
            $src = $node->getAttribute('src');
            if (preg_match('#^(https?://|/|assets/|uploads/)#i', $src) && !preg_match('/\.svg(?:$|\?)/i', $src)) {
                $attributes .= ' src="' . htmlspecialchars($src, ENT_QUOTES, 'UTF-8') . '"';
                $attributes .= ' alt="' . htmlspecialchars($node->getAttribute('alt'), ENT_QUOTES, 'UTF-8') . '" loading="lazy"';
            }
        }
        $content = '';
        foreach ($node->childNodes as $child) {
            $content .= self::cleanNode($document, $child);
        }
        if ($tag === 'img' || $tag === 'br') {
            return '<' . $tag . $attributes . '>';
        }
        return '<' . $tag . $attributes . '>' . $content . '</' . $tag . '>';
    }
}
