<?php

use Database\Seeders\BannerSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Owner request 2026-12-30: the three demo banners are about Zebra products
 * in the catalog and the owner's two other projects, labelstock.uz and
 * markor.uz. The pictures live in database/seeders/banners and are copied to
 * the public disk here; a banner an admin already replaced is left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (BannerSeeder::DEMO as $old => $banner) {
            // Nothing to replace (a new install, or the admin removed it): no files are written.
            if (! DB::table('banners')->where('image_path', $old)->exists() || ! BannerSeeder::publish($banner['key'])) {
                continue;
            }

            DB::table('banners')->where('image_path', $old)->update([
                'image_path' => "banners/demo-{$banner['key']}-desktop.jpg",
                'mobile_image_path' => "banners/demo-{$banner['key']}-mobile.jpg",
                'title' => json_encode($banner['title'], JSON_UNESCAPED_UNICODE),
                'link_url' => $banner['link'],
                'sort_order' => $banner['sort'],
            ]);
        }
    }

    public function down(): void
    {
        foreach (BannerSeeder::DEMO as $old => $banner) {
            DB::table('banners')->where('image_path', "banners/demo-{$banner['key']}-desktop.jpg")
                ->update(['image_path' => $old, 'mobile_image_path' => null, 'link_url' => null]);
            Storage::disk('public')->delete(["banners/demo-{$banner['key']}-desktop.jpg", "banners/demo-{$banner['key']}-mobile.jpg"]);
        }
    }
};
