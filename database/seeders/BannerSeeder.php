<?php

namespace Database\Seeders;

use App\Models\Banner;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * Demo banners for the home page slider: Zebra products in the catalog, and
 * the owner's two other projects (labelstock.uz, markor.uz). The pictures
 * are in database/seeders/banners (2464x616 desktop, 1080x608 phone).
 */
class BannerSeeder extends Seeder
{
    /** By the picture each one replaced (the first demo set), so the 2026-12-30 migration can find the old rows. */
    public const DEMO = [
        'banners/zebra-scanners.jpg' => [
            'key' => 'zebra',
            'title' => ['uz' => 'Zebra printerlari, skanerlari va TSD terminallari', 'ru' => 'Принтеры, сканеры и ТСД Zebra', 'en' => 'Zebra printers, scanners and mobile computers'],
            'link' => '/search?q=Zebra',
            'sort' => 0,
        ],
        'banners/honeywell-printers.jpg' => [
            'key' => 'labelstock',
            'title' => ['uz' => 'LabelStock — ortiqcha etiketkalar', 'ru' => 'LabelStock — излишки этикеток', 'en' => 'LabelStock — surplus labels'],
            'link' => 'https://labelstock.uz/?utm_source=ribbon.uz&utm_medium=banner',
            'sort' => 1,
        ],
        'banners/ribbons.jpg' => [
            'key' => 'markor',
            'title' => ['uz' => 'Markor — etiketka chop etish va Asl Belgisi kodlari', 'ru' => 'Markor — печать этикеток и коды Asl Belgisi', 'en' => 'Markor — label printing and Asl Belgisi codes'],
            'link' => 'https://markor.uz/?utm_source=ribbon.uz&utm_medium=banner',
            'sort' => 2,
        ],
    ];

    public function run(): void
    {
        foreach (self::DEMO as $banner) {
            if (! self::publish($banner['key'])) {
                continue;
            }

            Banner::updateOrCreate(
                ['image_path' => "banners/demo-{$banner['key']}-desktop.jpg"],
                [
                    'title' => $banner['title'],
                    'mobile_image_path' => "banners/demo-{$banner['key']}-mobile.jpg",
                    'link_url' => $banner['link'],
                    'placement' => 'home_hero',
                    'sort_order' => $banner['sort'],
                    'is_active' => true,
                    'starts_at' => null,
                    'ends_at' => null,
                ],
            );
        }
    }

    /** Copies one demo banner's two pictures to the public disk; false when the source files are missing. */
    public static function publish(string $key): bool
    {
        foreach (['desktop', 'mobile'] as $size) {
            $source = database_path("seeders/banners/{$key}-{$size}.jpg");

            if (! is_file($source)) {
                return false;
            }

            Storage::disk('public')->put("banners/demo-{$key}-{$size}.jpg", file_get_contents($source));
        }

        return true;
    }
}
