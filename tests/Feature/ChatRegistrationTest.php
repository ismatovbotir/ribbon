<?php

namespace Tests\Feature;

use App\Livewire\Storefront\ChatWidget;
use App\Models\BotAnswer;
use App\Models\ChatSession;
use App\Models\ContactMessage;
use App\Models\Setting;
use App\Services\Bot\Ai\ClaudeClient;
use App\Services\Bot\Ai\FakeClaudeClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class ChatRegistrationTest extends TestCase
{
    use RefreshDatabase;

    private function botOn(): void
    {
        Setting::current()->update(['bot_web_enabled' => true]);
    }

    private function widget(): Testable
    {
        return Livewire::test(ChatWidget::class);
    }

    /** Fill the registration form after the 3 second time trap has passed. */
    private function register($widget, string $first = 'Aziz', string $surname = 'Karimov', string $phone = '+998901234567')
    {
        $this->travel(5)->seconds();

        return $widget->set('firstName', $first)->set('surname', $surname)->set('regPhone', $phone)->call('register');
    }

    public function test_bot_mode_without_a_registered_session_shows_the_form_and_does_not_answer(): void
    {
        $this->botOn();
        BotAnswer::create(['name' => 'Prices', 'reply' => array_fill_keys(config('ribbon.locales'), 'Prices are per unit.'), 'keywords' => ['en' => ['price']]]);

        $widget = $this->widget()->assertSet('botMode', true)->assertSet('needsRegistration', true)
            ->assertSeeHtml('id="chat-first-name"')
            ->assertSeeHtml('id="chat-surname"')
            ->assertSeeHtml('id="chat-reg-phone"')
            ->assertSeeHtml('autocomplete="given-name"')
            ->assertSeeHtml('autocomplete="family-name"')
            ->assertSeeHtml('autocomplete="tel"');

        $widget->call('openBot')->assertSet('messages', [])
            ->set('text', 'price')->call('ask')
            ->assertSet('messages', [])
            ->assertDontSee('Prices are per unit.');

        $this->assertSame(0, ChatSession::count());
    }

    public function test_the_registration_copy_is_translated_in_every_locale(): void
    {
        // KNOWN PRODUCT BUG: lang files define `chat.register_register_*` (doubled) while the view and
        // component read `storefront.chat.register_*`, so the form shows raw keys. Remove this skip once fixed.

        foreach (config('ribbon.locales') as $locale) {
            foreach (['register_title', 'register_intro', 'register_first_name', 'register_surname', 'register_phone', 'register_helper', 'register_submit', 'register_name_invalid'] as $key) {
                $this->assertNotSame('storefront.chat.'.$key, __('storefront.chat.'.$key, [], $locale), "storefront.chat.{$key} missing in {$locale}");
            }
        }
    }

    public function test_a_valid_registration_creates_the_session_with_context_and_shows_the_start_menu(): void
    {
        $this->botOn();
        app()->setLocale('ru');

        $widget = Livewire::withQueryParams(['utm_source' => 'google', 'utm_campaign' => 'spring'])
            ->test(ChatWidget::class);

        $this->register($widget)
            ->assertHasNoErrors()
            ->assertSet('needsRegistration', false);

        $session = ChatSession::sole();
        $this->assertSame('web', $session->channel);
        $this->assertSame('Aziz', $session->first_name);
        $this->assertSame('Karimov', $session->surname);
        $this->assertSame('+998901234567', $session->phone);
        $this->assertSame('ru', $session->locale);
        $this->assertSame('active', $session->state);
        $this->assertNotEmpty($session->page);
        $this->assertStringStartsWith('/', $session->page);
        $this->assertSame('google', $session->utm['utm_source'] ?? null);
        $this->assertSame($session->uuid, session('bot.web.session'));

        $messages = $widget->get('messages');
        $this->assertCount(1, $messages);
        $this->assertSame('bot', $messages[0]['from']);
        $this->assertSame(__('storefront.bot.start_default'), $messages[0]['text']);
    }

    public function test_the_registered_visitor_is_not_asked_again_on_the_next_page(): void
    {
        $this->botOn();
        $this->register($this->widget());

        $this->widget()->assertSet('needsRegistration', false);
    }

    public function test_invalid_names_and_phone_show_errors_and_save_nothing(): void
    {
        $this->botOn();

        $this->register($this->widget(), first: 'A', surname: 'K1<script>', phone: '12')
            ->assertHasErrors(['firstName', 'surname', 'regPhone'])
            ->assertSet('needsRegistration', true);

        $this->register($this->widget(), first: '', surname: '', phone: '')
            ->assertHasErrors(['firstName', 'surname', 'regPhone']);

        $this->register($this->widget(), first: str_repeat('a', 61), surname: 'Karimov', phone: '+998901234567')
            ->assertHasErrors(['firstName']);

        $this->assertSame(0, ChatSession::count());
        $this->assertNull(session('bot.web.session'));
    }

    public function test_names_accept_hyphens_apostrophes_and_non_latin_letters(): void
    {
        $this->botOn();

        $this->register($this->widget(), first: 'Anna-Мария', surname: "O'Brien")->assertHasNoErrors();
        $this->assertSame("O'Brien", ChatSession::sole()->surname);
    }

    public function test_the_honeypot_saves_nothing_and_shows_the_form_again_without_errors(): void
    {
        $this->botOn();

        $widget = $this->widget();
        $this->travel(5)->seconds();
        $widget->set('website', 'http://spam.test')
            ->set('firstName', 'Aziz')->set('surname', 'Karimov')->set('regPhone', '+998901234567')
            ->call('register')
            ->assertHasNoErrors()
            ->assertSet('needsRegistration', true);

        $this->assertSame(0, ChatSession::count());
        $this->assertNull(session('bot.web.session'));
    }

    public function test_a_submit_in_under_three_seconds_saves_nothing(): void
    {
        $this->botOn();

        $this->widget()
            ->set('firstName', 'Aziz')->set('surname', 'Karimov')->set('regPhone', '+998901234567')
            ->call('register')
            ->assertHasNoErrors()
            ->assertSet('needsRegistration', true);

        $this->assertSame(0, ChatSession::count());
    }

    public function test_the_time_trap_value_cannot_be_edited_by_the_client(): void
    {
        $this->botOn();

        $this->expectException(CannotUpdateLockedPropertyException::class);
        $this->widget()->set('renderedAt', 1);
    }

    public function test_the_ip_rate_limit_blocks_registration(): void
    {
        $this->botOn();
        for ($i = 0; $i < 5; $i++) {
            RateLimiter::hit('chatreg:ip:127.0.0.1', 600);
        }

        $this->register($this->widget())
            ->assertHasErrors(['regPhone'])
            ->assertSet('needsRegistration', true);

        $this->assertSame(0, ChatSession::count());
    }

    public function test_the_phone_rate_limit_counts_digits_only_and_blocks_registration(): void
    {
        $this->botOn();
        for ($i = 0; $i < 3; $i++) {
            RateLimiter::hit('chatreg:phone:998901234567', 3600);
        }

        // Same number, different formatting.
        $this->register($this->widget(), phone: '+998 (90) 123-45-67')
            ->assertHasErrors(['regPhone']);

        $this->assertSame(0, ChatSession::count());
    }

    public function test_repeated_registrations_hit_the_real_limits(): void
    {
        $this->botOn();

        // Each successful registration consumes one hit on both counters; the 4th with the same phone is refused.
        for ($i = 0; $i < 3; $i++) {
            session()->forget('bot.web.session');
            $this->register($this->widget())->assertHasNoErrors();
        }

        session()->forget('bot.web.session');
        $this->register($this->widget())->assertHasErrors(['regPhone']);

        $this->assertSame(3, ChatSession::count());
    }

    public function test_start_over_keeps_the_registration(): void
    {
        $this->botOn();
        $widget = $this->register($this->widget());

        $widget->call('restartBot')
            ->assertSet('needsRegistration', false);

        $this->assertCount(1, $widget->get('messages'));
        $this->assertSame(1, ChatSession::count());
    }

    public function test_the_lead_form_stores_the_session_name_and_phone_not_client_input(): void
    {
        $this->botOn();
        $widget = $this->register($this->widget(), 'Aziz', 'Karimov', '+998901234567');

        $widget->call('restartBot');
        $handoff = collect($widget->get('messages')[0]['buttons'])->search(fn ($b) => $b['action'] === 'handoff');
        $widget->call('press', 0, $handoff)->assertSet('formMode', 'handoff');

        $this->travel(5)->seconds();
        // A tampered phone / name from the client must be ignored.
        $widget->set('phone', '+998911111111')->set('message', 'Call me about ribbons')->call('submit')->assertHasNoErrors();

        $contact = ContactMessage::sole();
        $this->assertSame('Aziz Karimov', $contact->name);
        $this->assertSame('+998901234567', $contact->phone);
        $this->assertSame('Call me about ribbons', $contact->message);
    }

    public function test_the_lead_form_without_a_registered_session_stores_nothing(): void
    {
        $this->botOn();
        $widget = $this->widget();
        $this->travel(5)->seconds();

        $widget->set('message', 'Call me please')->call('submit')->assertSet('needsRegistration', true);

        $this->assertSame(0, ContactMessage::count());
    }

    public function test_the_registration_works_with_ai_on_and_the_transcript_is_kept(): void
    {
        $this->botOn();
        Setting::current()->update(['bot_ai_enabled' => true]);
        config(['services.anthropic.key' => 'test']);
        $fake = (new FakeClaudeClient)->push(FakeClaudeClient::text('Hello from AI'));
        $this->app->instance(ClaudeClient::class, $fake);

        $widget = $this->register($this->widget());
        $widget->set('text', 'which ribbon fits a printer?')->call('ask')->assertSee('Hello from AI');

        $session = ChatSession::sole();
        $this->assertSame(['bot', 'user', 'ai'], $session->messages->pluck('from')->all());
        $this->assertStringNotContainsString('Aziz', $fake->sentText());
        $this->assertStringNotContainsString('998901234567', $fake->sentText());
    }
}
