<?php

namespace Tests\Feature;

use Anthropic\Core\Exceptions\APIConnectionException;
use App\Models\BotAnswer;
use App\Models\Category;
use App\Models\ChatSession;
use App\Models\Setting;
use App\Models\TelegramLink;
use App\Models\TelegramMessage;
use App\Models\User;
use App\Services\Bot\Ai\ClaudeClient;
use App\Services\Bot\Ai\FakeClaudeClient;
use App\Support\CatalogFilterUrl;
use GuzzleHttp\Psr7\Request as PsrRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TelegramChatRegistrationTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN_CHAT = '9001';

    private FakeClaudeClient $fake;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 77]])]);

        Setting::current()->update([
            'telegram_bot_token' => 'bot-token',
            'telegram_bot_username' => 'ribbon_bot',
            'telegram_webhook_secret' => 'the-secret',
            'bot_telegram_enabled' => true,
        ]);
        config(['services.telegram.super_admin_chat_id' => self::ADMIN_CHAT]);

        $this->fake = new FakeClaudeClient;
        $this->app->instance(ClaudeClient::class, $this->fake);

        BotAnswer::create([
            'name' => 'Prices',
            'reply' => array_fill_keys(config('ribbon.locales'), 'Prices are per unit.'),
            'keywords' => ['en' => ['price']],
        ]);
    }

    private function enableAi(): void
    {
        Setting::current()->update(['bot_ai_enabled' => true]);
        config(['services.anthropic.key' => 'test']);
    }

    private function webhook(array $update)
    {
        return $this->postJson('/telegram/webhook', $update, ['X-Telegram-Bot-Api-Secret-Token' => 'the-secret'])->assertOk();
    }

    private function text(string $text, int $chatId = 555, string $type = 'private', array $from = []): array
    {
        return ['message' => [
            'message_id' => 11,
            'text' => $text,
            'chat' => ['id' => $chatId, 'type' => $type],
            'from' => $from + ['id' => $chatId, 'first_name' => 'Aziz', 'last_name' => 'Karimov', 'language_code' => 'en'],
        ]];
    }

    private function contact(string $phone, int $userId, int $chatId = 555): array
    {
        return ['message' => [
            'message_id' => 12,
            'contact' => ['phone_number' => $phone, 'first_name' => 'Aziz', 'user_id' => $userId],
            'chat' => ['id' => $chatId, 'type' => 'private'],
            'from' => ['id' => $chatId, 'language_code' => 'en'],
        ]];
    }

    private function press(string $data, int $chatId = 555): array
    {
        return ['callback_query' => [
            'id' => 'cb1',
            'from' => ['id' => $chatId, 'first_name' => 'Aziz', 'last_name' => 'Karimov', 'language_code' => 'en'],
            'data' => $data,
            'message' => ['message_id' => 77, 'chat' => ['id' => $chatId, 'type' => 'private']],
        ]];
    }

    private function media(array $payload, int $chatId = 555, string $type = 'private'): array
    {
        return ['message' => $payload + [
            'message_id' => 31,
            'chat' => ['id' => $chatId, 'type' => $type],
            'from' => ['id' => $chatId, 'language_code' => 'en'],
        ]];
    }

    /** @return list<HttpRequest> */
    private function calls(string $method, ?string $chatId = null): array
    {
        return collect(Http::recorded())->map(fn ($pair) => $pair[0])
            ->filter(fn (HttpRequest $r) => str_ends_with($r->url(), '/'.$method) && ($chatId === null || (string) $r['chat_id'] === $chatId))
            ->values()->all();
    }

    private function sent(string $chatId = '555'): array
    {
        return $this->calls('sendMessage', $chatId);
    }

    private function registered(string $state = 'active'): ChatSession
    {
        return ChatSession::create(['channel' => 'telegram', 'telegram_chat_id' => '555', 'locale' => 'en', 'state' => $state, 'first_name' => 'Aziz', 'surname' => 'Karimov', 'phone' => '+998901234567']);
    }

    // ---- registration steps ----

    public function test_a_new_private_chat_gets_the_name_step_and_nothing_else(): void
    {
        $this->webhook($this->text('price?'));

        $session = ChatSession::sole();
        $this->assertSame('telegram', $session->channel);
        $this->assertSame('555', $session->telegram_chat_id);
        $this->assertSame('awaiting_name', $session->state);

        $this->assertCount(1, $this->sent());
        $this->assertSame(__('storefront.bot.telegram_register_name', [], 'en'), $this->sent()[0]['text']);
        $this->assertStringNotContainsString('Prices are per unit.', $this->sent()[0]['text']);
        $this->assertSame(0, TelegramMessage::count());
        $this->assertSame([], $this->fake->calls);
    }

    public function test_the_name_step_offers_the_profile_name_and_accepts_it_by_button(): void
    {
        $this->webhook($this->text('/start'));

        $button = $this->sent()[0]['reply_markup']['inline_keyboard'][0][0];
        $this->assertSame('b|usename|', $button['callback_data']);

        $this->webhook($this->press('b|usename|'));

        $session = ChatSession::sole();
        $this->assertSame('awaiting_phone', $session->state);
        $this->assertSame('Aziz', $session->first_name);
        $this->assertSame('Karimov', $session->surname);
    }

    public function test_a_two_word_name_advances_to_the_phone_step_with_a_contact_button(): void
    {
        $this->webhook($this->text('/start'));
        $this->webhook($this->text('Aziz Karimov'));

        $session = ChatSession::sole();
        $this->assertSame('awaiting_phone', $session->state);
        $this->assertSame('Aziz', $session->first_name);
        $this->assertSame('Karimov', $session->surname);

        $ask = collect($this->sent())->last();
        $this->assertSame(__('storefront.bot.telegram_register_phone', [], 'en'), $ask['text']);
        $this->assertTrue($ask['reply_markup']['keyboard'][0][0]['request_contact']);
    }

    #[DataProvider('badNames')]
    public function test_an_invalid_name_repeats_the_step(string $input): void
    {
        $this->webhook($this->text('/start'));
        $this->webhook($this->text($input));

        $this->assertSame('awaiting_name', ChatSession::sole()->state);
        $this->assertSame(__('storefront.bot.telegram_register_name_invalid', [], 'en'), collect($this->sent())->last()['text']);
    }

    /** @return array<string, array{string}> */
    public static function badNames(): array
    {
        return ['one word' => ['Aziz'], 'three words' => ['Aziz Bek Karimov'], 'digits' => ['Aziz 123'], 'a url' => ['http://x.y z']];
    }

    public function test_a_contact_with_a_wrong_user_id_is_rejected_and_a_matching_one_activates_the_chat(): void
    {
        $this->registered('awaiting_phone');

        $this->webhook($this->contact('+998901234567', userId: 999));

        $this->assertSame('awaiting_phone', ChatSession::sole()->state);
        $this->assertSame(__('storefront.bot.telegram_register_phone_foreign', [], 'en'), collect($this->sent())->last()['text']);

        ChatSession::sole()->update(['phone' => null]);
        $this->webhook($this->contact('998935551122', userId: 555));

        $session = ChatSession::sole()->fresh();
        $this->assertSame('active', $session->state);
        $this->assertSame('+998935551122', $session->phone);

        $sent = $this->sent();
        $this->assertSame(['remove_keyboard' => true], $sent[count($sent) - 2]['reply_markup']);
        $this->assertSame(__('storefront.bot.start_default', [], 'en'), collect($sent)->last()['text']);
        // A shared contact during registration is not staff media.
        $this->assertSame(0, TelegramMessage::count());
        $this->assertSame([], $this->calls('forwardMessage'));
    }

    public function test_a_typed_valid_phone_is_accepted_and_an_invalid_one_is_not(): void
    {
        $this->registered('awaiting_phone');

        $this->webhook($this->text('12'));
        $this->assertSame('awaiting_phone', ChatSession::sole()->state);
        $this->assertSame(__('storefront.bot.telegram_register_phone_invalid', [], 'en'), collect($this->sent())->last()['text']);

        $this->webhook($this->text('+998 90 123 45 67'));
        $session = ChatSession::sole();
        $this->assertSame('active', $session->state);
        $this->assertSame('+998 90 123 45 67', $session->phone);
        $this->assertSame(__('storefront.bot.start_default', [], 'en'), collect($this->sent())->last()['text']);
    }

    public function test_button_presses_before_registration_do_not_answer_the_bot_menu(): void
    {
        $this->webhook($this->text('/start'));
        $before = count($this->sent());

        $this->webhook($this->press('b|finder|'));
        $this->webhook($this->press('b|handoff|'));

        $this->assertSame('awaiting_name', ChatSession::sole()->state);
        $texts = collect($this->sent())->pluck('text')->all();
        $this->assertCount($before + 2, $texts);
        // Only the registration prompt is repeated.
        $this->assertSame([__('storefront.bot.telegram_register_name', [], 'en')], array_values(array_unique($texts)));
        $this->assertSame(0, ChatSession::sole()->messages()->count());
    }

    public function test_a_button_press_with_no_session_at_all_starts_registration_only(): void
    {
        $this->webhook($this->press('b|finder|'));

        $this->assertSame('awaiting_name', ChatSession::sole()->state);
        $this->assertSame(__('storefront.bot.telegram_register_name', [], 'en'), $this->sent()[0]['text']);
    }

    public function test_start_during_registration_restarts_the_name_step(): void
    {
        $this->registered('awaiting_phone');

        $this->webhook($this->text('/start'));

        $session = ChatSession::sole();
        $this->assertSame('awaiting_name', $session->state);
        $this->assertNull($session->first_name);
        $this->assertNull($session->phone);
    }

    public function test_registration_is_off_when_the_bot_is_off(): void
    {
        Setting::current()->update(['bot_telegram_enabled' => false]);

        $this->webhook($this->text('hello'));

        $this->assertSame(0, ChatSession::count());
        $this->assertSame([], $this->sent());
        $this->assertSame(1, TelegramMessage::count());
    }

    public function test_group_chats_and_seller_chats_are_not_registered(): void
    {
        $this->webhook($this->text('hello', chatId: -100, type: 'group'));

        $seller = User::factory()->create();
        TelegramLink::create(['user_id' => $seller->id, 'chat_id' => '321']);
        $this->webhook($this->text('hello', chatId: 321));

        $this->assertSame(0, ChatSession::count());
        $this->assertSame([], $this->sent('-100'));
        $this->assertSame([], $this->sent('321'));
    }

    // ---- active session: AI then rules ----

    public function test_active_session_text_goes_to_the_ai_and_the_transcript_is_kept(): void
    {
        $this->enableAi();
        $session = $this->registered();
        $this->fake->push(FakeClaudeClient::text('AI says hello.'));

        $this->webhook($this->text('which ribbon fits my printer?'));

        $this->assertSame('🤖 AI says hello.', $this->sent()[0]['text']);
        $this->assertSame(['user', 'ai'], $session->messages()->pluck('from')->all());
        $this->assertSame(1, $session->fresh()->ai_turns);
        $this->assertSame(0, TelegramMessage::count());
    }

    public function test_structured_ai_reply_renders_markers_and_inline_buttons(): void
    {
        $this->enableAi();
        $session = $this->registered();
        $category = Category::create([
            'name' => ['uz' => 'Lenta', 'ru' => 'Lenta', 'en' => 'Ribbon'],
            'slug' => ['uz' => 'lenta', 'ru' => 'lenta-ru', 'en' => 'ribbon'],
            'is_active' => true,
            'requires_subscription' => false,
        ]);
        $link = CatalogFilterUrl::category($category, 'en');
        $this->fake->push(FakeClaudeClient::toolUse('list_categories'))->push(FakeClaudeClient::json([
            'text' => 'Good day.',
            'question' => ['text' => 'What printer do you have?', 'options' => ['Zebra ZD420', 'Other']],
            'links' => [['type' => 'article', 'label' => 'Guide', 'url' => $link]],
            'profile' => ['business_type' => 'Pharmacy'],
        ]));

        $this->webhook($this->text('need a ribbon'));

        $sent = $this->sent()[0];
        $this->assertStringContainsString('🤖 Good day.', $sent['text']);
        $this->assertStringContainsString('❓ What printer do you have?', $sent['text']);
        $buttons = collect($sent['reply_markup']['inline_keyboard'] ?? json_decode($sent['reply_markup'], true)['inline_keyboard'])->flatten(1);
        $data = $buttons->pluck('callback_data')->filter()->values()->all();
        $n = $session->fresh()->pending['n'];
        $this->assertSame(["b|ai|{$n}|0", "b|ai|{$n}|1", "b|ai|{$n}|skip", "b|ai|{$n}|cancel", 'b|handoff|'], $data);
        // Test app URL is http, so the link goes in the text instead of a url button.
        $this->assertStringContainsString('🔗 Guide: '.$link, $sent['text']);
        $this->assertSame(['n' => $n, 'options' => ['Zebra ZD420', 'Other']], $session->fresh()->pending);
        $this->assertSame('Pharmacy', $session->fresh()->profile['business_type']);
    }

    public function test_ai_callbacks_resolve_from_pending_and_reach_the_ai_as_user_turns(): void
    {
        $this->enableAi();
        $session = $this->registered();
        $session->update(['pending' => ['n' => 4242, 'options' => ['Zebra ZD420', 'Other']]]);
        $this->fake->push(FakeClaudeClient::text('Noted.'));

        $this->webhook($this->press('b|ai|4242|0'));

        $this->assertSame(['user', 'ai'], $session->messages()->pluck('from')->all());
        $this->assertSame('Zebra ZD420', $session->messages()->first()->text);
        $this->assertSame('Zebra ZD420', end($this->fake->calls[0]['messages'])['content']);
        $this->assertStringContainsString('Noted.', $this->sent()[0]['text']);
    }

    public function test_ai_skip_and_cancel_callbacks_become_translated_user_turns(): void
    {
        $this->enableAi();
        $session = $this->registered();

        foreach (['skip' => 'Skip', 'cancel' => 'Cancel'] as $data => $label) {
            $session->fresh()->update(['pending' => ['n' => 4242, 'options' => ['A']]]);
            $this->fake->push(FakeClaudeClient::text('ok'));
            $this->webhook($this->press('b|ai|4242|'.$data));
            $this->assertSame($label, $session->messages()->where('from', 'user')->reorder('id', 'desc')->first()->text);
        }
    }

    public function test_an_invalid_ai_callback_index_is_silently_ignored(): void
    {
        $this->enableAi();
        $session = $this->registered();
        $session->update(['pending' => ['n' => 4242, 'options' => ['A']]]);

        $this->webhook($this->press('b|ai|4242|5'));
        $this->webhook($this->press('b|ai|4242|abc'));
        $this->webhook($this->press('b|ai|1|0')); // stale nonce

        $this->assertSame([], $this->fake->calls);
        $this->assertSame(0, $session->messages()->count());
        $this->assertSame([], $this->sent());
    }

    public function test_an_ai_callback_without_a_pending_question_is_ignored(): void
    {
        $this->enableAi();
        $session = $this->registered();

        $this->webhook($this->press('b|ai|4242|skip'));

        $this->assertSame([], $this->fake->calls);
        $this->assertSame(0, $session->messages()->count());
    }

    public function test_active_session_text_falls_back_to_the_rules_when_the_ai_fails(): void
    {
        $this->enableAi();
        $session = $this->registered();
        $this->fake->push(new APIConnectionException(new PsrRequest('POST', '/v1/messages')));

        $this->webhook($this->text('price?'));

        $this->assertSame('Prices are per unit.', $this->sent()[0]['text']);
        $this->assertCount(1, $this->fake->calls);
        $this->assertNotContains('ai', $session->messages()->pluck('from')->all());
    }

    public function test_active_session_text_uses_the_rules_when_ai_is_off(): void
    {
        $this->registered();

        $this->webhook($this->text('price?'));

        $this->assertSame('Prices are per unit.', $this->sent()[0]['text']);
        $this->assertSame([], $this->fake->calls);
    }

    public function test_the_ai_never_receives_the_telegram_chat_id_or_name(): void
    {
        $this->enableAi();
        $this->registered();
        $this->fake->push(FakeClaudeClient::text('ok'));

        $this->webhook($this->text('hello, my chat is 555 and I am Aziz Karimov', chatId: 555, from: ['username' => 'azizk_official']));

        $sent = $this->fake->sentText();
        $this->assertNotSame('', $sent);
        // Only ids and the stored profile are checked; the buyer's own words are masked/limited separately.
        foreach (['"555"', 'chat_id', 'telegram_chat_id', 'azizk_official', '998901234567'] as $secret) {
            $this->assertStringNotContainsString($secret, $sent, $secret);
        }
    }

    // ---- non-text messages ----

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function mediaMessages(): array
    {
        return [
            'photo' => [['photo' => [['file_id' => 'a', 'width' => 1, 'height' => 1]], 'caption' => 'my label'], '[photo] my label'],
            'document' => [['document' => ['file_id' => 'd', 'file_name' => 'spec.pdf']], '[document: spec.pdf]'],
            'voice' => [['voice' => ['file_id' => 'v', 'duration' => 3]], '[voice]'],
            'sticker' => [['sticker' => ['file_id' => 's', 'emoji' => ':)']], '[sticker] :)'],
            'location' => [['location' => ['latitude' => 41.3, 'longitude' => 69.2]], '[location]'],
        ];
    }

    #[DataProvider('mediaMessages')]
    public function test_media_in_a_private_buyer_chat_gets_text_only_goes_to_the_inbox_and_is_forwarded(array $payload, string $body): void
    {
        $this->registered();

        $this->webhook($this->media($payload));

        $this->assertSame(__('storefront.bot.telegram_text_only', [], 'en'), $this->sent()[0]['text']);

        $stored = TelegramMessage::sole();
        $this->assertSame($body, $stored->body);
        $this->assertSame('in', $stored->direction);
        $this->assertSame(31, (int) $stored->telegram_message_id);

        $forward = $this->calls('forwardMessage');
        $this->assertCount(1, $forward);
        $this->assertSame(self::ADMIN_CHAT, (string) $forward[0]['chat_id']);
        $this->assertSame('555', (string) $forward[0]['from_chat_id']);
        $this->assertSame(31, $forward[0]['message_id']);

        $this->assertSame([], $this->fake->calls);
    }

    public function test_media_from_an_unregistered_private_chat_is_also_handled_as_text_only(): void
    {
        $this->webhook($this->media(['photo' => [['file_id' => 'a']]]));

        $this->assertSame(__('storefront.bot.telegram_text_only', [], 'en'), $this->sent()[0]['text']);
        $this->assertSame('[photo]', TelegramMessage::sole()->body);
        $this->assertCount(1, $this->calls('forwardMessage'));
    }

    public function test_a_contact_outside_the_phone_step_counts_as_media(): void
    {
        $this->registered();

        $this->webhook($this->contact('+998901234567', userId: 555));

        $this->assertSame(__('storefront.bot.telegram_text_only', [], 'en'), $this->sent()[0]['text']);
        $this->assertSame('[contact]', TelegramMessage::sole()->body);
        $this->assertCount(1, $this->calls('forwardMessage'));
    }

    public function test_media_is_not_forwarded_when_no_admin_chat_is_configured(): void
    {
        config(['services.telegram.super_admin_chat_id' => null]);
        $this->registered();

        $this->webhook($this->media(['photo' => [['file_id' => 'a']]]));

        $this->assertSame([], $this->calls('forwardMessage'));
        $this->assertSame(1, TelegramMessage::count());
    }

    public function test_media_in_a_group_chat_is_ignored(): void
    {
        $this->webhook($this->media(['photo' => [['file_id' => 'a']]], chatId: -100, type: 'group'));

        $this->assertSame([], $this->sent('-100'));
        $this->assertSame([], $this->calls('forwardMessage'));
        $this->assertSame(0, TelegramMessage::count());
        $this->assertSame(0, ChatSession::count());
    }

    public function test_media_in_a_seller_linked_chat_is_ignored(): void
    {
        $seller = User::factory()->create();
        TelegramLink::create(['user_id' => $seller->id, 'chat_id' => '321']);

        $this->webhook($this->media(['photo' => [['file_id' => 'a']]], chatId: 321));

        $this->assertSame([], $this->sent('321'));
        $this->assertSame([], $this->calls('forwardMessage'));
        $this->assertSame(0, TelegramMessage::count());
    }

    public function test_media_is_ignored_when_the_bot_is_off(): void
    {
        Setting::current()->update(['bot_telegram_enabled' => false]);

        $this->webhook($this->media(['photo' => [['file_id' => 'a']]]));

        $this->assertSame([], $this->sent());
        $this->assertSame(0, TelegramMessage::count());
    }
}
