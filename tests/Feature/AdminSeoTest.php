<?php

namespace Tests\Feature;

use App\Livewire\Admin\Seo\Show;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class AdminSeoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
    }

    private function superAdmin(): User
    {
        $admin = User::factory()->create();
        $admin->roles()->attach(Role::where('slug', 'super-admin')->firstOrFail());

        return $admin;
    }

    private function moderator(): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::where('slug', 'moderator')->firstOrFail());

        return $user;
    }

    public function test_only_super_admin_can_open_the_page_and_see_the_menu_item(): void
    {
        $this->get(route('admin.seo.show'))->assertRedirect(route('login'));

        $this->actingAs($this->moderator())->get(route('admin.seo.show'))->assertForbidden();
        Livewire::actingAs($this->moderator())->test(Show::class)->assertForbidden();
        $this->actingAs($this->moderator())->get(route('admin.categories.index'))->assertOk()->assertDontSee(route('admin.seo.show'));

        $this->actingAs($this->superAdmin())->get(route('admin.seo.show'))->assertOk()->assertSee(route('admin.seo.show'));
    }

    public function test_each_language_gets_its_own_description_and_empty_ones_use_the_old_text(): void
    {
        Setting::current()->update(['default_meta_description' => 'Old shared text']);

        Livewire::actingAs($this->superAdmin())->test(Show::class)
            ->assertSee('Old shared text')
            ->set('descriptions.ru', ' Описание ')
            ->call('save')
            ->assertHasNoErrors();

        $setting = Setting::current();
        $this->assertSame(['ru' => 'Описание'], $setting->seo_descriptions);
        $this->assertSame('Описание', $setting->metaDescriptionFor('ru'));
        $this->assertSame('Old shared text', $setting->metaDescriptionFor('uz'));
    }

    public function test_too_long_descriptions_are_rejected(): void
    {
        Livewire::actingAs($this->superAdmin())->test(Show::class)
            ->set('descriptions.uz', str_repeat('a', 301))
            ->call('save')
            ->assertHasErrors(['descriptions.uz']);
    }

    public function test_share_image_can_be_saved_and_removed(): void
    {
        Storage::fake('public');

        $page = Livewire::actingAs($this->superAdmin())->test(Show::class)
            ->set('ogImageUpload', UploadedFile::fake()->image('share.png'))
            ->call('save')
            ->assertHasNoErrors();

        Storage::disk('public')->assertExists(Setting::current()->default_og_image_path);

        $page->call('removeOgImage')->call('save');
        $this->assertNull(Setting::current()->default_og_image_path);
    }

    public function test_it_shows_which_env_ids_are_set(): void
    {
        config(['ribbon.seo.google_analytics_id' => 'G-ABC123']);

        Livewire::actingAs($this->superAdmin())->test(Show::class)
            ->assertSee('G-ABC123')
            ->assertSee(__('admin.seo.not_set'));
    }

    public function test_sitemap_can_be_regenerated(): void
    {
        $path = public_path('sitemap.xml');
        $original = File::exists($path) ? File::get($path) : null;

        try {
            Livewire::actingAs($this->superAdmin())->test(Show::class)->call('regenerateSitemap')->assertHasNoErrors();

            $this->assertNotNull(Setting::current()->sitemap_generated_at);
            $this->assertTrue(File::exists($path));
        } finally {
            $original === null ? File::delete($path) : File::put($path, $original);
        }
    }
}
