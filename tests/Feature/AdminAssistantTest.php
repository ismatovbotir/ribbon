<?php

namespace Tests\Feature;

use App\Livewire\Admin\Assistant\Index as Assistant;
use App\Livewire\Admin\Categories\Index as Categories;
use App\Models\Category;
use App\Models\ContentTask;
use App\Models\OfferRequest;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Services\Bot\Ai\ClaudeClient;
use App\Services\Bot\Ai\FakeClaudeClient;
use App\Services\Content\AdminAssistant;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** AI inside the admin panel: the "fill other languages" button and the Super Admin's chat. */
class AdminAssistantTest extends TestCase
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
        $this->app->when(AdminAssistant::class)->needs(ClaudeClient::class)->give(fn () => $this->claude);
    }

    private function admin(string $role = 'super-admin'): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::where('slug', $role)->firstOrFail());

        return $user;
    }

    public function test_the_button_fills_only_the_empty_languages_and_saves_nothing(): void
    {
        $this->claude->push(FakeClaudeClient::json(['t0_ru' => 'Сканеры <b>x</b>', 't0_en' => 'Scanners']));

        Livewire::actingAs($this->admin())->test(Categories::class)
            ->call('toggleCreateForm')
            ->assertSee(__('admin.ai.fill'))
            // Nothing typed yet.
            ->call('aiFillLanguages', 'uz', ['name'])->assertHasErrors(['ai'])
            ->set('name.uz', 'Skanerlar')
            ->set('name.en', 'My own')
            // A property that is not a listed text field is ignored.
            ->call('aiFillLanguages', 'uz', ['name', 'search', 'banner'])
            ->assertHasNoErrors()
            ->assertSet('name.ru', 'Сканеры x')
            ->assertSet('name.en', 'My own')
            ->assertSet('name.uz', 'Skanerlar');

        $this->assertSame(0, Category::count());
        $task = ContentTask::sole();
        $this->assertSame(['fill', 'ready'], [$task->kind, $task->status]);
        // What was sent is not kept.
        $this->assertStringNotContainsString('Skanerlar', json_encode($task->getAttributes(), JSON_UNESCAPED_UNICODE));
        $this->assertStringContainsString('Skanerlar', json_encode($this->claude->calls, JSON_UNESCAPED_UNICODE));
    }

    public function test_the_button_is_for_the_super_admin_and_respects_the_switch(): void
    {
        Livewire::actingAs($this->admin('moderator'))->test(Categories::class)
            ->call('toggleCreateForm')
            ->assertDontSee(__('admin.ai.fill'))
            ->set('name.uz', 'Skanerlar')
            ->call('aiFillLanguages', 'uz', ['name'])->assertForbidden();

        Setting::current()->update(['content_ai_enabled' => false]);
        Livewire::actingAs($this->admin())->test(Categories::class)
            ->set('name.uz', 'Skanerlar')
            ->call('aiFillLanguages', 'uz', ['name'])
            ->assertHasErrors(['ai'])->assertSet('name.ru', '');

        $this->assertSame(0, ContentTask::count());
        $this->assertSame([], $this->claude->calls);
    }

    public function test_the_chat_answers_remembers_the_conversation_and_sends_no_buyer_data(): void
    {
        $t = fn (string $v) => array_fill_keys(config('ribbon.locales'), $v);
        Category::create(['name' => $t('Label printers'), 'slug' => $t('label-printers'), 'is_active' => true, 'requires_subscription' => true]);
        OfferRequest::forceCreate(['phone' => '+998901112233', 'company_name' => 'Secret Buyer LLC']);

        $this->claude->push(FakeClaudeClient::text('First <b>answer</b>'))->push(FakeClaudeClient::text('Second answer'));
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.assistant.index'))->assertOk();

        Livewire::actingAs($admin)->test(Assistant::class)
            ->call('ask')->assertHasErrors(['question'])
            ->set('question', 'How many categories?')
            ->call('ask')->assertHasNoErrors()
            ->assertSet('question', '')
            ->assertSee('How many categories?')
            // Answers are shown as text, never as HTML.
            ->assertSee('First &lt;b&gt;answer&lt;/b&gt;', false)
            ->set('question', 'And then?')
            ->call('ask')
            ->assertSee('Second answer');

        $this->assertCount(2, $this->claude->calls);
        $second = json_encode($this->claude->calls[1], JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('How many categories?', $second);
        $this->assertStringContainsString('First <b>answer<\/b>', $second);
        $this->assertStringContainsString('Label printers', $second);
        $this->assertStringContainsString('offer_requests_last_30_days', $second);
        $this->assertStringNotContainsString('998901112233', $second);
        $this->assertStringNotContainsString('Secret Buyer', $second);

        $this->assertSame(2, ContentTask::where('kind', 'chat')->where('status', 'ready')->count());

        Livewire::actingAs($admin)->test(Assistant::class)->assertSee('Second answer')->call('clear')->assertDontSee('Second answer');
    }

    public function test_the_chat_is_for_the_super_admin_only(): void
    {
        $moderator = $this->admin('moderator');

        $this->actingAs($moderator)->get(route('admin.assistant.index'))->assertForbidden();
        Livewire::actingAs($moderator)->test(Assistant::class)->assertForbidden();
        $this->assertSame([], $this->claude->calls);
    }

    public function test_a_failed_answer_keeps_the_question_and_the_limit_stops_the_chat(): void
    {
        $this->claude->push(FakeClaudeClient::text('cut', 'max_tokens'));
        $admin = $this->admin();

        Livewire::actingAs($admin)->test(Assistant::class)
            ->set('question', 'Long one')
            ->call('ask')->assertHasErrors(['ai'])->assertSet('question', 'Long one');
        $this->assertSame('failed', ContentTask::sole()->status);

        Setting::current()->update(['content_ai_monthly_usd' => 0]);
        Livewire::actingAs($admin)->test(Assistant::class)
            ->assertSee(__('admin.writer.error.limit'))
            ->set('question', 'Again')
            ->call('ask')->assertHasErrors(['ai']);
        $this->assertCount(1, $this->claude->calls);
    }
}
