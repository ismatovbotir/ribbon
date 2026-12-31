<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use Database\Seeders\BrandCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BrandCategorySeederTest extends TestCase
{
    use RefreshDatabase;

    private function category(string $name): Category
    {
        return Category::create(['name' => array_fill_keys(config('ribbon.locales'), $name), 'slug' => array_fill_keys(config('ribbon.locales'), str($name)->slug()->toString()), 'is_active' => true, 'requires_subscription' => true]);
    }

    public function test_brands_are_added_and_matched_without_touching_what_exists(): void
    {
        $ribbons = $this->category('Thermal transfer ribbons');
        $scanners = $this->category('Barcode scanners');
        $noBrand = Brand::firstOrCreate(['name' => Brand::NO_BRAND]);

        // Set by hand before: a logo, and a match the list does not have.
        $armor = Brand::create(['name' => 'Armor', 'logo_path' => 'logos/brands/armor.png']);
        $armor->categories()->attach($scanners->id);

        BrandCategorySeeder::apply();
        $brands = Brand::count();
        $matches = DB::table('brand_category')->count();
        BrandCategorySeeder::apply();

        $this->assertSame([$brands, $matches], [Brand::count(), DB::table('brand_category')->count()]);
        $this->assertSame(1, Brand::where('name', 'Armor')->count());
        $this->assertSame('logos/brands/armor.png', $armor->fresh()->logo_path);
        $this->assertEqualsCanonicalizing([$ribbons->id, $scanners->id], $armor->categories()->pluck('categories.id')->all());

        $forRibbons = Brand::forCategory($ribbons->id)->pluck('name')->all();
        $this->assertSame(Brand::NO_BRAND, $forRibbons[0]);
        foreach (['Todaytec', 'AEBO', 'Zebra', 'TSC'] as $name) {
            $this->assertContains($name, $forRibbons);
        }
        // Brands of categories that do not exist here are created but shown nowhere wrong.
        $forScanners = Brand::forCategory($scanners->id)->pluck('name')->all();
        foreach (['Henex', 'Syble', 'Mertech'] as $name) {
            $this->assertContains($name, $forScanners);
        }
        $this->assertNotContains('Todaytec', $forScanners);
        $this->assertSame(0, $noBrand->categories()->count());
        // No brand is listed twice.
        $this->assertSame(Brand::count(), Brand::distinct()->count('name'));
    }
}
