<?php

declare(strict_types=1);

namespace App\Support;

final class MessageText
{
    public static function toHtml(string $text): string
    {
        $escaped = e($text);
        $withBreaks = nl2br($escaped, false);

        $linked = preg_replace_callback(
            '~https?://[^\s<]+~iu',
            static function (array $matches): string {
                $raw = $matches[0];
                $tail = '';

                if (preg_match('/^(.*?)([.,;:!?)\]]+)$/u', $raw, $parts) === 1) {
                    $raw = $parts[1];
                    $tail = $parts[2];
                }

                $href = e($raw);

                return '<a href="'.$href.'" target="_blank" rel="noopener noreferrer">'.$href.'</a>'.$tail;
            },
            $withBreaks,
        );

        return is_string($linked) ? $linked : $withBreaks;
    }
}
