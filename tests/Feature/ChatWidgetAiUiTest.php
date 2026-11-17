<?php

namespace Tests\Feature;

use Anthropic\Messages\Message;
use App\Livewire\Storefront\ChatWidget;
use App\Models\Category;
use App\Models\ChatSession;
use App\Models\Setting;
use App\Services\Bot\Ai\ClaudeClient;
use App\Services\Bot\Ai\FakeClaudeClient;
use App\Support\CatalogFilterUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class ChatWidgetAiUiTest extends TestCase
{
    use RefreshDatabase;

    private FakeClaudeClient $fake;

    private string $linkUrl;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::current()->update(['bot_web_enabled' => true, 'bot_ai_enabled' => true]);
        config(['services.anthropic.key' => 'test']);
        $this->fake = new FakeClaudeClient;
        $this->app->instance(ClaudeClient::class, $this->fake);

        // A URL a tool returns (list_categories): only such links are accepted from the model.
        $category = Category::create([
            'name' => ['uz' => 'Lenta', 'ru' => 'Лента', 'en' => 'Ribbon'],
            'slug' => ['uz' => 'lenta', 'ru' => 'lenta-ru', 'en' => 'ribbon'],
            'is_active' => true,
            'requires_subscription' => false,
        ]);
        $this->linkUrl = CatalogFilterUrl::category($category);
    }

    private function jsonReply(array $data): Message
    {
        return FakeClaudeClient::text(json_encode($data));
    }

    private function question(): Message
    {
        return $this->jsonReply([
            'text' => 'Good day! Happy to help.',
            'question' => ['text' => 'What kind of business are you?', 'options' => ['Pharmacy', 'Retail']],
            'links' => [['type' => 'article', 'label' => 'Ribbon guide', 'url' => $this->linkUrl]],
            'profile' => null,
        ]);
    }

    private function registered(): Testable
    {
        $widget = Livewire::test(ChatWidget::class);
        $this->travel(5)->seconds();

        return $widget->set('firstName', 'Aziz')->set('surname', 'Karimov')->set('regPhone', '+998901234567')->call('register');
    }

    public function test_question_chips_skip_cancel_and_link_render_from_the_reply(): void
    {
        $this->fake->push(FakeClaudeClient::toolUse('list_categories'))->push($this->question());

        $this->registered()->set('text', 'I need a ribbon')->call('ask')
            ->assertSee('Good day! Happy to help.')
            ->assertSee('What kind of business are you?')
            ->assertSeeHtml('rounded-full border border-accent-700')
            ->assertSee('Pharmacy')
            ->assertSee('Retail')
            ->assertSee(__('storefront.bot.ai_skip'))
            ->assertSee(__('storefront.bot.ai_cancel'))
            ->assertSee('Ribbon guide')
            ->assertSeeHtml('href="'.$this->linkUrl.'"')
            ->assertSee(__('storefront.chat.assistant'));
    }

    public function test_pressing_an_option_records_its_text_as_a_user_turn_and_reaches_the_ai(): void
    {
        $this->fake->push($this->question())->push($this->jsonReply(['text' => 'Thank you. Which printer do you use?', 'question' => null, 'links' => [], 'profile' => null]));

        $widget = $this->registered()->set('text', 'I need a ribbon')->call('ask');

        $messages = $widget->get('messages');
        $last = array_key_last($messages);
        $buttons = $messages[$last]['buttons'];
        $index = array_search('ai_option', array_column($buttons, 'action'), true);

        $widget->call('press', $last, $index)->assertSee('Thank you. Which printer do you use?');

        $turns = collect($widget->get('messages'))->where('from', 'user')->values();
        $this->assertSame('Pharmacy', $turns[1]['text']);
        $this->assertFalse($turns[1]['typed']);
        $this->assertSame('ai_option', $turns[1]['action']);
        $this->assertCount(2, $this->fake->calls);
        $this->assertStringContainsString('Pharmacy', json_encode($this->fake->calls[1]['messages']));
        $this->assertContains('Pharmacy', ChatSession::sole()->messages->pluck('text')->all());
    }

    public function test_a_stale_chip_press_is_ignored(): void
    {
        $this->fake->push($this->question());

        $widget = $this->registered()->set('text', 'I need a ribbon')->call('ask');
        ChatSession::sole()->update(['pending' => ['n' => 1, 'options' => ['Pharmacy', 'Retail']]]);

        $messages = $widget->get('messages');
        $last = array_key_last($messages);
        $index = array_search('ai_option', array_column($messages[$last]['buttons'], 'action'), true);

        $widget->call('press', $last, $index);

        $this->assertSame($messages, $widget->get('messages'));
        $this->assertCount(1, $this->fake->calls);
    }

    public function test_the_transcript_is_rebuilt_from_stored_messages_when_the_session_cache_is_empty(): void
    {
        $this->fake->push($this->question());

        $this->registered()->set('text', 'I need a ribbon')->call('ask');

        session()->forget('bot.chat');

        $widget = Livewire::test(ChatWidget::class);

        $this->assertNotEmpty($widget->get('messages'));
        $widget->assertSee('I need a ribbon')
            ->assertSee('Good day! Happy to help.')
            ->assertSee('Pharmacy')
            ->assertSee(__('storefront.bot.ai_skip'));
    }

    public function test_a_link_to_a_foreign_host_is_not_rendered(): void
    {
        $this->registered();

        session()->put('bot.chat', ['locale' => app()->getLocale(), 'form' => null, 'messages' => [[
            'from' => 'bot', 'kind' => 'answer', 'text' => 'See this', 'matchedBy' => 'ai',
            'meta' => ['question' => null, 'links' => [], 'profile' => null],
            'buttons' => [
                ['label' => 'Evil link', 'action' => 'ai_link', 'target' => 'product', 'url' => 'https://evil.example/phish'],
                ['label' => 'JS link', 'action' => 'ai_link', 'target' => 'product', 'url' => 'javascript:alert(1)'],
                ['label' => 'Own page', 'action' => 'ai_link', 'target' => 'product', 'url' => url('/ru/catalog')],
            ],
        ]]]);

        Livewire::test(ChatWidget::class)
            ->assertDontSee('Evil link')
            ->assertDontSee('JS link')
            ->assertDontSeeHtml('href="https://evil.example')
            ->assertSee('Own page');
    }
}
