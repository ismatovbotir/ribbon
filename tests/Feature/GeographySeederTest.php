<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Region;
use Database\Seeders\GeographySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GeographySeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_seeds_all_regions_with_cities_in_every_locale(): void
    {
        $this->seed(GeographySeeder::class);

        $this->assertSame(14, Region::count());
        $this->assertSame(0, Region::doesntHave('cities')->count());

        foreach (City::all() as $city) {
            foreach (config('ribbon.locales') as $locale) {
                $this->assertNotEmpty($city->name[$locale] ?? null);
            }

            $this->assertDoesNotMatchRegularExpression('/\p{Cyrillic}/u', $city->name['uz'].$city->name['en']);
            $this->assertDoesNotMatchRegularExpression('/[a-z]/i', $city->name['ru']);
        }

        // Matching is by English name, so a repeat within a region would
        // silently overwrite the earlier city.
        foreach (Region::with('cities')->get() as $region) {
            foreach (config('ribbon.locales') as $locale) {
                $names = $region->cities->map(fn (City $city) => $city->name[$locale]);
                $this->assertSame($names->count(), $names->unique()->count());
            }
        }
    }

    public function test_running_it_again_keeps_the_same_rows(): void
    {
        $this->seed(GeographySeeder::class);
        $before = City::orderBy('id')->pluck('region_id', 'id')->all();

        $this->seed(GeographySeeder::class);

        $this->assertSame($before, City::orderBy('id')->pluck('region_id', 'id')->all());
        $this->assertSame(14, Region::count());
    }
}
