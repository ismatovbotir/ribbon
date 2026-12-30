<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The standard brand logos in database/seeders/brand-logos: one 480x240 white
 * PNG per brand, named after the brand's slug, all with the same visual weight.
 */
class BrandLogos
{
    /** Gives a logo to every known brand that has none. Uploaded logos stay. */
    public static function install(): int
    {
        $installed = 0;

        foreach (DB::table('brands')->whereNull('logo_path')->get(['id', 'name']) as $brand) {
            $file = Str::slug($brand->name).'.png';
            $source = database_path("seeders/brand-logos/{$file}");

            if (! is_file($source) || ! Storage::disk('public')->put("logos/brands/{$file}", file_get_contents($source))) {
                continue;
            }

            $installed += DB::table('brands')->where('id', $brand->id)->whereNull('logo_path')->update(['logo_path' => "logos/brands/{$file}"]);
        }

        return $installed;
    }
}
