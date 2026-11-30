<?php

declare(strict_types=1);

namespace App\Support;

final class Slugger
{
    public static function slugify(string $text): string
    {
        $text = trim($text);
        if ($text === '') {
            return 'item';
        }

        if (function_exists('transliterator_transliterate')) {
            $converted = transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $text);
            if ($converted !== false) {
                $text = $converted;
            }
        } else {
            $text = mb_strtolower($text, 'UTF-8');
        }

        $text = preg_replace('/[^a-z0-9]+/', '-', $text) ?? '';
        $text = trim($text, '-');

        return $text !== '' ? $text : 'item';
    }
}
