<?php

namespace App\Support;

/**
 * The live site is updated with `git pull` only. A route or config cache saved
 * before the pull would then hide new pages ("Route [...] not defined") and new
 * .env values, so a cache older than its source files is deleted at start-up.
 */
class StaleCaches
{
    public static function drop(string $basePath): void
    {
        self::dropIfOlder($basePath.'/bootstrap/cache/routes-v7.php', glob($basePath.'/routes/*.php') ?: []);
        self::dropIfOlder($basePath.'/bootstrap/cache/config.php', [...(glob($basePath.'/config/*.php') ?: []), $basePath.'/.env']);
    }

    /** @param  array<int, string>  $sources */
    private static function dropIfOlder(string $cache, array $sources): void
    {
        if (! is_file($cache)) {
            return;
        }

        $cachedAt = (int) @filemtime($cache);

        foreach ($sources as $source) {
            if (is_file($source) && filemtime($source) > $cachedAt) {
                @unlink($cache);
                clearstatcache(true, $cache);

                return;
            }
        }
    }
}
