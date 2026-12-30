<?php

namespace Tests\Feature;

use App\Livewire\Admin\Settings\Show;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class AdminSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsAdmin(): User
    {
        $admin = User::factory()->create();
        $admin->roles()->attach(Role::where('slug', 'super-admin')->firstOrFail());
        Auth::login($admin);

        return $admin;
    }

    public function test_env_telegram_values_are_shown_with_the_token_masked_and_connect_uses_the_env_token(): void
    {
        config(['services.telegram.bot_token' => '123456789:AAsecretSECRETsecretWXYZ', 'services.telegram.super_admin_chat_id' => '777000111']);
        Http::fake([
            'api.telegram.org/bot123456789:AAsecretSECRETsecretWXYZ/getMe' => Http::response(['ok' => true, 'result' => ['id' => 1, 'username' => 'ribbon_bot']]),
            'api.telegram.org/*' => Http::response(['ok' => true]),
        ]);
        $this->actingAsAdmin();

        Livewire::test(Show::class)
            ->assertSee('777000111')
            ->assertSee('123456789:••••••••WXYZ')
            // The secret part never reaches the page.
            ->assertDontSee('AAsecretSECRETsecret')
            ->assertSee(__('admin.ui.bot_token_env_hint'))
            // Empty field: the .env token is used.
            ->call('connectTelegramBot')
            ->assertHasNoErrors();

        $this->assertSame('ribbon_bot', Setting::current()->telegram_bot_username);
        $this->assertSame('123456789:AAsecretSECRETsecretWXYZ', Setting::current()->telegram_bot_token);
    }

    public function test_without_env_values_the_form_says_so_and_a_token_is_required(): void
    {
        config(['services.telegram.bot_token' => null, 'services.telegram.super_admin_chat_id' => null]);
        $this->actingAsAdmin();

        Livewire::test(Show::class)
            ->assertSee(__('admin.ui.env_not_set'))
            ->call('connectTelegramBot')
            ->assertHasErrors('telegramBotToken');
    }

    public function test_setting_current_creates_singleton_row_on_first_access(): void
    {
        $this->assertDatabaseCount('settings', 0);

        $setting = Setting::current();

        $this->assertDatabaseCount('settings', 1);
        $this->assertSame(1, $setting->id);
        $this->assertSame($setting->id, Setting::current()->id);
    }

    public function test_super_admin_can_save_settings(): void
    {
        $this->actingAsAdmin();

        Livewire::test(Show::class)
            ->set('adminPhone', '+998901234567')
            ->set('adminEmail', 'hello@ribbon.uz')
            ->call('save')
            ->assertHasNoErrors();

        $setting = Setting::current();

        $this->assertSame('hello@ribbon.uz', $setting->admin_email);
    }

    public function test_non_super_admin_cannot_access_settings_page(): void
    {
        $admin = User::factory()->create();
        $nonSuperAdminRole = Role::create(['type' => 'admin', 'name' => 'Moderator', 'slug' => 'moderator', 'is_super_admin' => false]);
        $admin->roles()->attach($nonSuperAdminRole);
        Auth::login($admin);

        $this->get(route('admin.settings.show'))->assertForbidden();
    }

    public function test_storefront_renders_analytics_and_verification_tags_when_configured(): void
    {
        config(['ribbon.seo' => [
            'google_analytics_id' => 'G-ABC123',
            'yandex_metrica_id' => '999999',
            'google_site_verification' => 'gsc-token-value',
            'yandex_site_verification' => 'yandex-token-value',
        ]]);

        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('G-ABC123', false);
        $response->assertSee('999999', false);
        $response->assertSee('gsc-token-value', false);
        $response->assertSee('yandex-token-value', false);
    }

    public function test_storefront_omits_analytics_tags_when_not_configured(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertDontSee('googletagmanager.com');
        $response->assertDontSee('mc.yandex.ru');
    }

    public function test_storefront_footer_shows_contact_info_when_configured(): void
    {
        Setting::current()->update([
            'admin_phone' => '+998901234567',
            'admin_email' => 'hello@ribbon.uz',
        ]);

        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('+998901234567');
        $response->assertSee('hello@ribbon.uz');
    }

    public function test_working_hours_default_to_24_7_and_can_be_changed_or_cleared(): void
    {
        config(['services.telegram.bot_token' => null]);
        $admin = User::factory()->create();
        $admin->roles()->attach(Role::where('slug', 'super-admin')->firstOrFail());

        $this->get('/')->assertOk()->assertSee('24/7');

        $component = Livewire::actingAs($admin)->test(Show::class)->assertSet('workingHours', '24/7')
            ->set('workingHours', '9:00-18:00')->call('save')->assertHasNoErrors();
        $this->assertSame(['uz' => '9:00-18:00', 'ru' => '9:00-18:00', 'en' => '9:00-18:00'], Setting::current()->working_hours);
        $this->get('/contact')->assertOk()->assertSee('9:00-18:00');

        $component->set('workingHours', '')->call('save')->assertHasNoErrors();
        $this->assertNull(Setting::current()->working_hours);
        $this->get('/')->assertOk()->assertDontSee('bg-graphite-900 text-xs', false);
    }
}
