<?php

namespace Tests\Feature;

use App\Livewire\Admin\Banners\Form;
use App\Models\Banner;
use App\Models\Category;
use App\Models\ContentTask;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Services\Bot\Ai\ClaudeClient;
use App\Services\Bot\Ai\FakeClaudeClient;
use App\Services\Content\ContentWriter;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Banners drawn by the site from text, and AI writing their texts for the Super Admin. */
class BannerDesignTest extends TestCase
{
    use RefreshDatabase;

    private FakeClaudeClient $claude;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
        config(['services.anthropic.key' => 'key']);
        Setting::current()->update(['content_ai_enabled' => true, 'content_ai_monthly_usd' => 5]);

        $this->claude = new FakeClaudeClient;
        $this->app->when(ContentWriter::class)->needs(ClaudeClient::class)->give(fn () => $this->claude);
        $this->app->instance(ClaudeClient::class, $this->claude);
    }

    private function admin(string $role = 'super-admin'): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::where('slug', $role)->firstOrFail());

        return $user;
    }

    /** @return array<string, string> */
    private function all(string $text): array
    {
        return array_fill_keys(config('ribbon.locales'), $text);
    }

    public function test_a_drawn_banner_is_saved_without_a_picture_and_shown_on_the_home_page(): void
    {
        Livewire::actingAs($this->admin())->test(Form::class)
            ->set('look', 'design')
            // Without a headline it can't be saved; a picture is not asked for.
            ->call('save')->assertHasErrors(['headline.uz'])->assertHasNoErrors(['imageUpload'])
            ->set('headline', $this->all('New <b>printers</b>'))
            ->set('subline', $this->all('In stock'))
            ->set('cta', $this->all('View'))
            ->set('theme', 'new_year')
            ->set('linkUrl', '/catalog')
            ->call('save')->assertHasNoErrors();

        // Empty headlines in every language are not a drawn banner.
        $this->assertFalse((new Banner(['design' => ['headline' => $this->all('')]]))->isDesigned());

        $banner = Banner::sole();
        $this->assertNull($banner->image_path);
        $this->assertTrue($banner->isDesigned());
        $this->assertSame('new_year', $banner->designTheme());
        // Named after its headline when no title was typed.
        $this->assertSame('New <b>printers</b>', $banner->title['uz']);

        $this->get('/')->assertOk()
            ->assertSee('data-designed-banner="new_year"', false)
            ->assertSee('New &lt;b&gt;printers&lt;/b&gt;', false)
            ->assertDontSee('<b>printers</b>', false)
            ->assertSee('In stock');

        // Editing keeps the look; switching to a picture asks for one.
        Livewire::actingAs($this->admin())->test(Form::class, ['banner' => $banner])
            ->assertSet('look', 'design')->assertSet('theme', 'new_year')
            ->set('look', 'image')->call('save')->assertHasErrors(['imageUpload']);
    }

    public function test_an_unknown_theme_or_too_long_text_is_refused(): void
    {
        Livewire::actingAs($this->admin())->test(Form::class)
            ->set('look', 'design')
            ->set('headline', $this->all(str_repeat('x', Banner::DESIGN_LIMITS['headline'] + 1)))
            ->set('theme', 'made-up')
            ->call('save')->assertHasErrors(['headline.uz', 'theme']);

        $this->assertSame(0, Banner::count());
    }

    public function test_ai_writes_the_texts_for_the_super_admin_and_the_banner_starts_switched_off(): void
    {
        $t = fn (string $v) => $this->all($v);
        $category = Category::create(['name' => $t('Label printers'), 'slug' => $t('label-printers'), 'is_active' => true, 'requires_subscription' => true]);

        $this->claude->push(FakeClaudeClient::json([
            'theme' => 'new_arrival',
            'headline_uz' => 'Yangi printerlar <script>', 'headline_ru' => 'Новые принтеры', 'headline_en' => str_repeat('Long ', 40),
            'subline_uz' => 'Katalogda', 'subline_ru' => 'В каталоге', 'subline_en' => 'In the catalog',
            'cta_uz' => "Ko'rish", 'cta_ru' => 'Смотреть', 'cta_en' => 'View',
        ]));

        $form = Livewire::actingAs($this->admin())->test(Form::class)
            ->set('look', 'design')
            // Nothing to write from.
            ->call('askAi')->assertHasErrors(['aiNote'])
            ->set('aiNote', 'New Zebra printers')
            ->set('aiSubject', 'category')->set('aiCategoryId', $category->id)
            ->call('askAi')->assertHasNoErrors();

        $task = ContentTask::sole();
        $this->assertSame(['banner', 'queued', 'Label printers'], [$task->kind, $task->status, $task->input['subject']['name']['en']]);

        $this->artisan('content:write')->assertSuccessful();
        $this->assertSame('ready', $task->fresh()->status);

        $form->call('checkAi')
            ->assertSet('theme', 'new_arrival')
            ->assertSet('headline.ru', 'Новые принтеры')
            // Tags are stripped and long text is cut to the limit.
            ->assertSet('headline.uz', 'Yangi printerlar')
            ->assertSet('isActive', false)
            ->assertSet('linkUrl', '/catalog/label-printers')
            ->assertSet('title.ru', 'Новые принтеры');
        $this->assertSame(Banner::DESIGN_LIMITS['headline'], mb_strlen($form->get('headline.en')));

        // Nothing is saved until Save.
        $this->assertSame(0, Banner::count());
        $form->call('save')->assertHasNoErrors();
        $this->assertFalse(Banner::sole()->is_active);
        $this->get('/')->assertOk()->assertDontSee('data-designed-banner', false);

        // What was sent: the note and the category's public facts only.
        $sent = json_encode($this->claude->calls, JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('New Zebra printers', $sent);
        $this->assertStringContainsString('Label printers', $sent);
    }

    public function test_only_the_super_admin_uses_ai_for_banners(): void
    {
        $moderator = $this->admin('moderator');

        Livewire::actingAs($moderator)->test(Form::class)
            ->assertDontSee(__('admin.banner_ai.ai_title'))
            ->set('aiNote', 'Something')
            ->call('askAi')->assertForbidden();
        Livewire::actingAs($moderator)->test(Form::class)->call('checkAi')->assertForbidden();
        $this->assertSame(0, ContentTask::count());

        // A Moderator can still make a drawn banner by hand.
        Livewire::actingAs($moderator)->test(Form::class)
            ->set('look', 'design')->set('headline', $this->all('By hand'))
            ->call('save')->assertHasNoErrors();
        $this->assertTrue(Banner::sole()->isDesigned());

        // AI switched off: the Super Admin sees why, and nothing is queued.
        Setting::current()->update(['content_ai_enabled' => false]);
        Livewire::actingAs($this->admin())->test(Form::class)->set('aiNote', 'Something')->call('askAi')->assertHasErrors(['aiNote']);
        $this->assertSame(0, ContentTask::count());
    }
}
