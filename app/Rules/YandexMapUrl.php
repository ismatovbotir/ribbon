<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A company's place on Yandex Maps. Buyers click this link, so only https
 * links to Yandex Maps itself are accepted.
 */
class YandexMapUrl implements ValidationRule
{
    /** Yandex's "Share" often copies the place name together with the link: keep the link. */
    public static function normalize(string $value): ?string
    {
        $value = trim($value);

        if (preg_match('#https?://\S+#i', $value, $match)) {
            $value = $match[0];
        } elseif ($value !== '' && ! str_contains($value, '://')) {
            $value = 'https://'.$value;
        }

        return $value === '' ? null : preg_replace('#^http://#i', 'https://', $value);
    }

    public static function isValid(string $value): bool
    {
        return preg_match('#^https://((www\.)?yandex\.(uz|ru|com|kz|by|az|com\.tr)/(maps|navi|profile)([/?]\S*)?|maps\.yandex\.(uz|ru|com|kz|by|az|com\.tr)([/?]\S*)?)$#iD', $value) === 1
            && ! preg_match('/["\'<>\\\\]/', $value);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::isValid(self::normalize($value) ?? '')) {
            $fail(__('sellers.validation.map_url'));
        }
    }
}
