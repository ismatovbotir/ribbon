<?php

namespace Tests\Feature;

use App\Livewire\Admin\Bot\Index;
use App\Livewire\Admin\Bot\TestChat;
use App\Livewire\Admin\ChatSessions\Index as SessionsIndex;
use App\Livewire\Admin\ChatSessions\Show as SessionsShow;
use App\Models\ChatSession;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Services\Bot\Ai\ClaudeClient;
use App\Services\Bot\Ai\FakeClaudeClient;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

class AdminChatSessionsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(string $role): User
    {
        $this->seed(PermissionSeeder::class);
        $user = User::factory()->create();
        $user->roles()->attach(Role::where('slug', $role)->firstOrFail());

        return $user;
    }

    private function chat(array $attributes = []): ChatSession
    {
        static $n = 0;
        $n++;

        return ChatSession::create($attributes + [
            'channel' => 'web', 'first_name' => "First{$n}", 'surname' => "Surname{$n}", 'phone' => '+99890123456'.$n, 'locale' => 'ru', 'state' => 'active',
            'page' => '/catalog', 'last_message_at' => now(),
        ]);
    }

    public function test_a_moderator_gets_403_on_the_routes_and_components(): void
    {
        $moderator = $this->admin('moderator');
        $session = $this->chat();

        $this->actingAs($moderator)->get('/admin/chat-sessions')->assertForbidden();
        $this->actingAs($moderator)->get('/admin/chat-sessions/'.$session->id)->assertForbidden();

        Livewire::actingAs($moderator)->test(SessionsIndex::class)->assertForbidden();
        Livewire::actingAs($moderator)->test(SessionsShow::class, ['session' => $session])->assertForbidden();
    }

    public function test_guests_and_sellers_cannot_reach_the_pages(): void
    {
        $session = $this->chat();

        $this->get('/admin/chat-sessions')->assertRedirect();
        $this->get('/admin/chat-sessions/'.$session->id)->assertRedirect();

        // A plain user (no admin role, e.g. a seller) never gets the page.
        $this->assertContains($this->actingAs(User::factory()->create())->get('/admin/chat-sessions')->status(), [302, 403]);
    }

    public function test_the_moderator_nav_hides_the_chat_sessions_link_and_super_admin_sees_it(): void
    {
        $this->actingAs($this->admin('moderator'))->get('/admin/bot')->assertOk()->assertDontSee(route('admin.chat-sessions.index'), false);
        $this->actingAs($this->admin('super-admin'))->get('/admin/bot')->assertOk()->assertSee(route('admin.chat-sessions.index'), false);
    }

    public function test_super_admin_sees_the_list_and_can_search_by_phone_digits_and_name(): void
    {
        $admin = $this->admin('super-admin');
        $aziz = $this->chat(['first_name' => 'Aziz', 'surname' => 'Karimov', 'phone' => '+998901112233']);
        $bobur = $this->chat(['first_name' => 'Bobur', 'surname' => 'Rahimov', 'phone' => '+998934445566', 'channel' => 'telegram']);

        $this->actingAs($admin)->get('/admin/chat-sessions')->assertOk()->assertSee('Aziz')->assertSee('Rahimov');

        Livewire::actingAs($admin)->test(SessionsIndex::class)
            ->assertSee('Aziz')->assertSee('Bobur')
            ->set('search', '+998901112233')->assertSee('Aziz')->assertDontSee('Bobur')
            ->set('search', '9344455')->assertSee('Bobur')->assertDontSee('Aziz')
            ->set('search', 'karim')->assertSee('Aziz')->assertDontSee('Bobur')
            ->set('search', 'Bobur')->assertSee('Rahimov')->assertDontSee('Karimov')
            ->set('search', 'nobody-here')->assertDontSee('Aziz')->assertDontSee('Bobur')->assertSee(__('admin.chat_sessions.empty_search'));
    }

    public function test_searching_by_phone_digits_finds_a_phone_stored_with_spaces(): void
    {
        // KNOWN PRODUCT BUG: Admin\ChatSessions\Index only LIKE-matches the stored string, so digits typed
        // without the spaces/brackets the buyer used ("998901112233" vs "+998 90 111 22 33") find nothing.

        $this->chat(['first_name' => 'Aziz', 'phone' => '+998 90 111 22 33']);

        Livewire::actingAs($this->admin('super-admin'))->test(SessionsIndex::class)
            ->set('search', '998901112233')->assertSee('Aziz');
    }

    public function test_the_transcript_is_visible_and_message_text_is_escaped(): void
    {
        $admin = $this->admin('super-admin');
        $session = $this->chat(['first_name' => 'Aziz', 'surname' => 'Karimov']);
        $session->appendTurn('user', 'hello <script>alert(1)</script> <b>bold</b>');
        $session->appendTurn('ai', 'Use wax. <img src=x onerror=alert(2)>', 'ai');
        $session->appendTurn('bot', 'Prices are per unit.', 'keyword: price');

        $response = $this->actingAs($admin)->get('/admin/chat-sessions/'.$session->id)->assertOk();

        $response->assertSee('Aziz Karimov')->assertSee('Prices are per unit.')->assertSee('keyword: price')
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertDontSee('<img src=x onerror=alert(2)>', false)
            ->assertDontSee('<b>bold</b>', false);

        Livewire::actingAs($admin)->test(SessionsShow::class, ['session' => $session])
            ->assertSee('hello')->assertSee('Use wax.');
    }

    public function test_the_session_id_on_the_transcript_page_cannot_be_changed_by_the_client(): void
    {
        $admin = $this->admin('super-admin');
        $session = $this->chat();

        $this->expectException(CannotUpdateLockedPropertyException::class);
        Livewire::actingAs($admin)->test(SessionsShow::class, ['session' => $session])->set('sessionId', 999);
    }

    public function test_a_moderator_cannot_switch_the_ai_on_but_super_admin_can(): void
    {
        Livewire::actingAs($this->admin('moderator'))->test(Index::class)
            ->set('aiEnabled', true)->assertForbidden();
        $this->assertFalse((bool) Setting::current()->bot_ai_enabled);

        Livewire::actingAs($this->admin('super-admin'))->test(Index::class)
            ->set('aiEnabled', true);
        $this->assertTrue((bool) Setting::current()->fresh()->bot_ai_enabled);

        Livewire::actingAs($this->admin('super-admin'))->test(Index::class)
            ->assertSet('aiEnabled', true)
            ->set('aiEnabled', false);
        $this->assertFalse((bool) Setting::current()->fresh()->bot_ai_enabled);
    }

    public function test_the_switch_screen_shows_the_ai_status_to_a_moderator_read_only(): void
    {
        config(['services.anthropic.key' => null]);
        $moderator = $this->admin('moderator');

        Livewire::actingAs($moderator)->test(Index::class)
            ->assertSee(__('admin.bot.key_missing'))
            ->assertDontSee('wire:model.live="aiEnabled"', false);

        config(['services.anthropic.key' => 'test']);
        Livewire::actingAs($this->admin('super-admin'))->test(Index::class)
            ->assertSee(__('admin.bot.key_ok'))
            ->assertSee('wire:model.live="aiEnabled"', false);
    }

    public function test_the_test_chat_shows_matched_ai_when_the_ai_is_available(): void
    {
        Setting::current()->update(['bot_ai_enabled' => true]);
        config(['services.anthropic.key' => 'test']);
        $fake = (new FakeClaudeClient)->push(FakeClaudeClient::text('An AI answer for staff.'));
        $this->app->instance(ClaudeClient::class, $fake);

        Livewire::actingAs($this->admin('moderator'))->test(TestChat::class)
            ->set('text', 'what ribbon for paper?')->call('send')
            ->assertSee('An AI answer for staff.')
            ->assertSee(__('admin.bot.matched').':', false);

        // Nothing is persisted for the throwaway session.
        $this->assertSame(0, ChatSession::count());
    }

    public function test_the_test_chat_marks_the_reply_as_ai_and_uses_the_rule_bot_when_the_ai_is_off(): void
    {
        Setting::current()->update(['bot_ai_enabled' => true]);
        config(['services.anthropic.key' => 'test']);
        $this->app->instance(ClaudeClient::class, (new FakeClaudeClient)->push(FakeClaudeClient::text('AI reply')));

        $component = Livewire::actingAs($this->admin('super-admin'))->test(TestChat::class)->set('text', 'anything')->call('send');
        $this->assertSame('ai', collect($component->get('messages'))->last()['matchedBy']);

        // Switched off: the rule bot answers, no AI call is made.
        Setting::current()->update(['bot_ai_enabled' => false]);
        $fake = new FakeClaudeClient;
        $this->app->instance(ClaudeClient::class, $fake);

        $off = Livewire::actingAs($this->admin('super-admin'))->test(TestChat::class)->set('text', 'zzz unknown')->call('send');
        $this->assertNotSame('ai', collect($off->get('messages'))->last()['matchedBy'] ?? null);
        $this->assertSame([], $fake->calls);
    }
}
