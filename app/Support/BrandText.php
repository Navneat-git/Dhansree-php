<?php

declare(strict_types=1);

namespace App\Support;

class BrandText
{
    /**
     * Append ™ to standalone "Dhansree" / "Dhanshree" brand mentions in plain text,
     * leaving URLs, emails, handles (@dhansreetrends), hashtags (#DhansreeStyle),
     * and already-trademarked mentions untouched.
     */
    public static function formatTrademark(?string $text): string
    {
        if ($text === null || $text === '') {
            return '';
        }

        return (string) preg_replace_callback(
            '/(?<![@#\/.\-_=\w])(Dhansh?ree)(?!\s*(?:™|®|&trade;|&reg;)|\.[a-z]{2,}|[\/\-_\w])/iu',
            static function (array $m): string {
                return $m[1] . '™';
            },
            $text
        );
    }

    /**
     * Format HTML content cleanly so ™ is only inserted in visible text nodes
     * outside tags, attributes, anchors' URLs, scripts, and styles.
     */
    public static function formatTrademarkHtml(?string $html): string
    {
        if ($html === null || $html === '') {
            return '';
        }

        $parts = preg_split('/(<[^>]+>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            return static::formatTrademark($html);
        }

        $insideRawTag = false;
        $out = '';

        foreach ($parts as $part) {
            if ($part === '') {
                continue;
            }

            if (str_starts_with($part, '<')) {
                if (preg_match('/^<(script|style)\b/i', $part)) {
                    $insideRawTag = true;
                } elseif (preg_match('/^<\/(script|style)>/i', $part)) {
                    $insideRawTag = false;
                }
                $out .= $part;
                continue;
            }

            $out .= $insideRawTag ? $part : static::formatTrademark($part);
        }

        return $out;
    }
}
