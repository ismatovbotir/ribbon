<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Support\BrandLogos;
use Database\Seeders\BrandSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BrandLogosTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeded_brands_get_standard_logos_and_uploads_are_kept(): void
    {
        Storage::fake('public');
        Brand::create(['name' => 'No Brand']);
        Brand::create(['name' => 'Zebra', 'logo_path' => 'logos/own.png']);

        $this->seed(BrandSeeder::class);

        $this->assertSame('logos/own.png', Brand::where('name', 'Zebra')->value('logo_path'));
        $this->assertSame('logos/brands/toshiba-tec.png', Brand::where('name', 'Toshiba TEC')->value('logo_path'));
        Storage::disk('public')->assertExists('logos/brands/toshiba-tec.png');
        $this->assertEqualsCanonicalizing(['No Brand', "Datamax-O'Neil", 'Seagull Scientific'], Brand::whereNull('logo_path')->pluck('name')->all());
        $this->assertSame(0, BrandLogos::install());
    }

    public function test_every_file_is_standard_and_belongs_to_a_brand(): void
    {
        Storage::fake('public');
        $this->seed(BrandSeeder::class);
        $slugs = Brand::pluck('name')->map(fn (string $name) => str($name)->slug()->value())->all();
        $files = glob(database_path('seeders/brand-logos/*.png'));

        $this->assertCount(22, $files);
        foreach ($files as $file) {
            $this->assertContains(basename($file, '.png'), $slugs);
            [$width, $height, $type] = getimagesize($file);
            $this->assertSame([480, 240, IMAGETYPE_PNG], [$width, $height, $type], $file);
        }
    }
}
