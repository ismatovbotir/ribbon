<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\Category;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The brand list per category, agreed with the owner category by category
 * (2026-12-31). A seller adding a product sees the brands matched to that
 * category, so every brand here is matched to what its maker really sells.
 *
 * Only adds: missing brands and missing matches. Brands, logos and matches
 * the Super Admin made by hand are never removed, so it is safe to run
 * again. Categories are found by their English names; one that does not
 * exist is skipped.
 */
class BrandCategorySeeder extends Seeder
{
    private const PRINTERS = [
        'Zebra', 'Honeywell', 'TSC', 'Godex', 'Citizen', 'Sato', 'Argox', 'Toshiba TEC', "Datamax-O'Neil", 'Printronix',
        'Urovo', 'Geksagon', 'Mertech', 'Meferi',
        'Xprinter', 'Gainscha', 'HPRT', 'iDPRT', 'Rongta', 'Postek', 'Bixolon', 'Sewoo', 'Epson', 'Cab',
    ];

    private const SCANNERS = [
        'Zebra', 'Honeywell', 'Datalogic', 'Newland', 'Mindeo', 'Cipherlab', 'Argox',
        'Mertech', 'Geksagon', 'Meferi', 'Urovo', 'Point Mobile', 'Henex', 'Syble',
        'Unitech', 'Opticon', 'Zebex', 'Winson', 'Sunlux', 'Netum', 'Symbol',
    ];

    private const MOBILE = [
        'Zebra', 'Honeywell', 'Datalogic', 'Newland', 'Mindeo', 'Cipherlab', 'Urovo', 'Point Mobile',
        'Meferi', 'Mertech', 'Syble', 'Chainway', 'iData', 'Sunmi', 'Unitech', 'M3 Mobile', 'Bluebird', 'Seuic', 'Symbol',
    ];

    /** @return array<string, list<string>> category (English name) => brands */
    public static function map(): array
    {
        return [
            'Thermal transfer ribbons' => ['Zebra', 'TSC', 'Todaytec', 'AEBO', 'Zhuoli', 'Tiande', 'Fineray', 'Armor', 'Inkanto', 'DNP', 'Ricoh', 'Sony'],
            'TT labels' => ['Zebra', 'TSC', 'Honeywell', 'Sato', 'Godex', 'Avery Dennison', 'UPM Raflatac', 'Lintec', 'Guanhao', 'Rightint', 'Jiangnan', 'Jinda'],
            // The Huzhou label-cloth mills sell tape under their own names.
            'Textile labels' => ['Zebra', 'Avery Dennison', 'Sato', 'TSC', 'Hengxin', 'Best Label', 'Great Star', 'Dimacolor', 'Yongfei', 'SINY'],
            'Label printers' => self::PRINTERS,
            'Printheads & spare parts' => [
                'Zebra', 'Honeywell', 'TSC', 'Godex', 'Citizen', 'Sato', 'Argox', 'Toshiba TEC', "Datamax-O'Neil", 'Printronix',
                'Urovo', 'Geksagon', 'Mertech', 'Meferi',
                // Printhead makers.
                'Kyocera', 'Rohm', 'TDK', 'SHEC',
            ],
            'Barcode scanners' => self::SCANNERS,
            'PDA / mobile computers' => self::MOBILE,
            // Accessories follow the device: every printer, scanner and mobile computer brand.
            'Accessories' => array_values(array_unique([...self::PRINTERS, ...self::SCANNERS, ...self::MOBILE])),
            // Vendors, and the product names sellers and buyers actually look for.
            'Label design & printing software' => ['Zebra', 'Seagull Scientific', 'BarTender', 'Loftware', 'NiceLabel', 'TEKLYNX', 'Godex', 'GoLabel', 'TSC', 'Sato', 'Cab', 'Toshiba TEC'],
        ];
    }

    public function run(): void
    {
        static::apply();
    }

    public static function apply(): void
    {
        if (! Schema::hasTable('brand_category')) {
            return;
        }

        // "No Brand" must exist first: it is the default brand of every product.
        Brand::firstOrCreate(['name' => Brand::NO_BRAND]);

        foreach (static::map() as $categoryName => $brands) {
            $categoryId = Category::where('name->en', $categoryName)->value('id');

            foreach ($brands as $name) {
                $brand = Brand::firstOrCreate(['name' => $name]);

                if ($categoryId) {
                    DB::table('brand_category')->insertOrIgnore(['brand_id' => $brand->id, 'category_id' => $categoryId]);
                }
            }
        }
    }
}
