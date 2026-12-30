<?php

namespace App\Support;

/**
 * The page language lives in `?lang=` (and, for people, in the session).
 * Crawlers keep no session, so a link without `?lang=` always leads them
 * to the default language. These helpers put the current language on
 * internal storefront addresses so it survives every click.
 */
class LocaleUrl
{
    /** Areas that have no language versions for crawlers, and files. */
    private const SKIP = '#^/(admin|seller|livewire|storage|build|dev|telegram)(/|$)|\.[a-z0-9]{2,5}$#i';

    /** The address with the current language, unless it is the default one or already says which. */
    public static function keep(string $url, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        if ($locale === config('ribbon.locales')[0] || ! in_array($locale, config('ribbon.locales'), true)) {
            return $url;
        }

        [$base, $fragment] = array_pad(explode('#', $url, 2), 2, null);

        if ($base === '' || preg_match('/[?&]lang=/', $base)) {
            return $url;
        }

        return $base.(str_contains($base, '?') ? '&' : '?').'lang='.$locale.($fragment !== null ? '#'.$fragment : '');
    }

    /**
     * Adds the language to every internal page link (`<a href>`) of an HTML
     * document. Links to other sites, files, the dashboards, and links that
     * already name a language (the language switch) are left as they are.
     */
    public static function keepInHtml(string $html, string $locale): string
    {
        if ($locale === config('ribbon.locales')[0]) {
            return $html;
        }

        $root = rtrim(url('/'), '/');

        return preg_replace_callback('/(<a\b[^>]*?\shref=")([^"]*)(")/i', function (array $m) use ($locale, $root) {
            // Attribute values are HTML-escaped: work on the real address, then escape again.
            $href = html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5);

            if (str_starts_with($href, $root.'/') || $href === $root) {
                $path = substr($href, strlen($root)) ?: '/';
            } elseif (str_starts_with($href, '/') && ! str_starts_with($href, '//')) {
                $path = $href;
            } else {
                return $m[0];
            }

            if (preg_match(self::SKIP, (string) strtok($path, '?#'))) {
                return $m[0];
            }

            return $m[1].e(self::keep($href === $root ? $root.'/' : $href, $locale)).$m[3];
        }, $html) ?? $html;
    }
}
