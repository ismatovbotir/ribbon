<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StorefrontBalanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_contact_page_has_no_empty_details_heading_when_nothing_is_set(): void
    {
        Setting::current()->update(['admin_phone' => '', 'admin_email' => '', 'working_hours' => null]);

        $this->get('/contact')->assertOk()
            ->assertDontSee('id="contact-details"', false)
            ->assertSee('aria-labelledby="contact-next"', false);

        Setting::current()->update(['admin_phone' => '+998901234567']);

        $this->get('/contact')->assertOk()->assertSee('id="contact-details"', false);
    }

    public function test_the_contact_page_has_two_equal_columns_and_a_real_breadcrumb(): void
    {
        $this->get('/contact')->assertOk()
            ->assertSee('grid gap-8 lg:grid-cols-2 lg:items-start', false)
            ->assertSee('<nav aria-label="'.e(__('storefront.catalog.breadcrumb_label')).'"', false);
    }

    public function test_home_centres_its_intro_and_gives_how_it_works_three_equal_columns(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('mx-auto max-w-4xl text-center', false)
            ->assertSee('md:grid-cols-3', false)
            ->assertSee(__('storefront.home.lead'))
            ->assertSee(__('storefront.home.intro'))
            ->assertSee('id="home-categories-heading"', false)
            ->assertSee('id="home-how-heading"', false);
    }

    public function test_category_tiles_use_the_balanced_grid_and_hide_an_empty_count(): void
    {
        $text = fn (string $value) => array_fill_keys(config('ribbon.locales'), $value);

        Category::create([
            'name' => $text('Printers'),
            'slug' => $text('printers'),
            'is_active' => true,
            'requires_subscription' => true,
        ]);

        $this->get('/')->assertOk()
            ->assertSee('grid-balanced', false)
            ->assertSee('Printers')
            ->assertDontSee(trans_choice('storefront.home.tile_count', 0, ['count' => 0]));
    }

    public function test_the_top_line_shows_only_the_contacts_that_are_set(): void
    {
        Setting::current()->update(['working_hours' => null]);
        $this->get('/')->assertOk()->assertDontSee('bg-graphite-900 text-xs', false);

        Setting::current()->update(['admin_phone' => '+998 71 200 00 00', 'admin_email' => 'info@example.test']);

        $this->get('/')->assertOk()
            ->assertSee('bg-graphite-900 text-xs', false)
            ->assertSee('href="tel:+998712000000"', false)
            ->assertSee('href="mailto:info@example.test"', false);
    }
}
