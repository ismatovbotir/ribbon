<?php

namespace App\Support;

/**
 * In Uzbek the product is called "ribbon", not "lenta" (owner, 2026-12-30).
 * Rewrites the word with its endings: lentalar → ribbonlar, lentani →
 * ribbonni, lentangiz → ribboningiz. Used once to correct stored texts.
 */
class UzbekRibbonTerm
{
    public static function fix(string $text): string
    {
        return (string) preg_replace_callback('/(?<![\p{L}\-])lenta(ngiz)?(?![\w]*-[a-z])/iu', function (array $match) {
            $word = 'ribbon'.(isset($match[1]) && $match[1] !== '' ? 'ingiz' : '');
            $found = mb_substr($match[0], 0, 5);

            return match (true) {
                $found === mb_strtoupper($found) => mb_strtoupper($word),
                mb_substr($found, 0, 1) === 'L' => ucfirst($word),
                default => $word,
            };
        }, $text);
    }

    /**
     * The same, for a value stored per locale: only texts under an "uz" key change.
     */
    public static function fixTranslations(mixed $value, bool $insideUzbek = false): mixed
    {
        if (is_string($value)) {
            return $insideUzbek ? static::fix($value) : $value;
        }

        if (is_array($value)) {
            foreach ($value as $key => $item) {
                $value[$key] = static::fixTranslations($item, $insideUzbek || $key === 'uz');
            }
        }

        return $value;
    }
}
