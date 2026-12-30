<?php

namespace Tests\Feature;

use App\Livewire\Admin\Sellers\Show as AdminSellerShow;
use App\Livewire\Sellers\TelegramConnect;
use App\Models\City;
use App\Models\Country;
use App\Models\Region;
use App\Models\Role;
use App\Models\Seller;
use App\Models\Setting;
use App\Models\TelegramLink;
use App\Models\TelegramLinkToken;
use App\Models\TelegramMessage;
use App\Models\User;
use App\Services\SellerTelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/** Connecting Telegram by sharing the mobile saved at sign-up. */
class SellerTelegramNumberTest extends TestCase
{
    use RefreshDatabase;

    private Seller $seller;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);
        Setting::current()->update(['telegram_bot_token' => 'bot-token', 'telegram_bot_username' => 'ribbon_bot', 'telegram_webhook_secret' => 'the-secret']);

        $names = array_fill_keys(config('ribbon.locales'), 'X');
        $country = Country::create(['name' => $names]);
        $region = Region::create(['country_id' => $country->id, 'name' => $names]);
        $city = City::create(['region_id' => $region->id, 'name' => $names]);

        $this->seller = Seller::register(
            ['name' => 'New <Co>', 'address' => 'A', 'country_id' => $country->id, 'region_id' => $region->id, 'city_id' => $city->id, 'vat_number' => '300123456', 'phone' => '+998711234567'],
            ['name' => 'Ali Valiyev', 'email' => 'ali@example.test', 'password' => 'password', 'locale' => 'en', 'mobile' => '998901234567'],
        );
        // The bot is connected only after the company is approved.
        $this->seller->forceFill(['status' => 'approved'])->save();
        $this->owner = $this->seller->users()->sole();
    }

    private function webhook(array $message, int $chatId = 555): void
    {
        $this->postJson('/telegram/webhook', ['message' => $message + [
            'message_id' => 1, 'chat' => ['id' => $chatId, 'type' => 'private'], 'from' => ['id' => $chatId, 'username' => 'ali'],
        ]], ['X-Telegram-Bot-Api-Secret-Token' => 'the-secret'])->assertOk();
    }

    private function start(int $chatId = 555): void
    {
        $url = app(SellerTelegramService::class)->linkUrlFor($this->owner);
        $this->webhook(['text' => '/start '.substr($url, strpos($url, 'start=') + 6)], $chatId);
    }

    private function share(string $phone, ?int $ownerId = 555, int $chatId = 555): void
    {
        $this->webhook(['contact' => ['phone_number' => $phone, 'user_id' => $ownerId]], $chatId);
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->roles()->attach(Role::where('slug', 'super-admin')->firstOrFail());

        return $admin;
    }

    private function assertBotSaid(string $text): void
    {
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/sendMessage') && str_contains($r['text'], $text));
    }

    public function test_start_alone_does_not_connect_and_asks_for_the_number(): void
    {
        $this->start();

        $this->assertSame(0, TelegramLink::count());
        Http::assertSent(fn (Request $r) => ($r['reply_markup']['keyboard'][0][0]['request_contact'] ?? false) === true);
    }

    public function test_sharing_the_same_number_connects_and_confirms_it(): void
    {
        $this->start();
        $this->share('+998 90 123 45 67');

        $this->assertSame('555', $this->owner->telegramLink()->sole()->chat_id);
        $this->assertNotNull($this->owner->fresh()->mobile_verified_at);
        $this->assertBotSaid('New buyer requests will arrive here');
        $this->assertSame(0, TelegramMessage::count()); // the number is not kept in the inbox
    }

    public function test_other_numbers_and_other_peoples_contacts_are_refused(): void
    {
        $this->start();
        $this->share('998909999999');
        $this->assertBotSaid('does not match');

        $this->share('998901234567', 777);  // someone else's contact card
        $this->share('998901234567', null); // address-book entry without an account

        $this->assertSame(0, TelegramLink::count());
        $this->assertNull($this->owner->fresh()->mobile_verified_at);

        // Corrected on the site, the same chat can simply share again.
        Livewire::actingAs($this->owner->fresh())->test(TelegramConnect::class)->set('mobile', '+998909999999')->call('saveMobile')->assertHasNoErrors();
        $this->share('998909999999');
        $this->assertSame(1, TelegramLink::count());
    }

    public function test_a_number_without_an_open_link_or_after_expiry_does_nothing(): void
    {
        $this->share('998901234567');
        $this->start();
        $this->share('998901234567', 556, 556); // another chat
        $this->travel(16)->minutes();
        $this->share('998901234567');

        $this->assertSame(0, TelegramLink::count());
    }

    public function test_the_card_shows_a_link_and_qr_then_the_confirmed_state(): void
    {
        $card = Livewire::actingAs($this->owner)->test(TelegramConnect::class)
            ->assertSee('+998901234567')
            ->call('connect')
            ->assertSeeHtml('<svg')
            ->assertSee('https://t.me/ribbon_bot?start=');

        $token = substr($card->get('linkUrl'), strpos($card->get('linkUrl'), 'start=') + 6);
        $this->webhook(['text' => "/start {$token}"]);
        $this->share('998901234567');

        $page = Livewire::actingAs($this->owner->fresh())->test(TelegramConnect::class)->assertSee(__('sellers.connect.done'));
        $page->set('mobile', '+998905555555')->call('saveMobile')->assertForbidden();

        $this->actingAs($this->owner->fresh())->get('/seller/dashboard')->assertOk()->assertSee(__('sellers.connect.done'));
        Livewire::actingAs($this->admin())->test(AdminSellerShow::class, ['seller' => $this->seller])->assertSee(__('admin.sellers.mobile_confirmed'));
    }

    public function test_the_dashboard_shows_the_bot_status_and_only_the_owner_can_connect(): void
    {
        $this->seller->forceFill(['status' => 'approved'])->save();
        $employee = $this->seller->addEmployee(['name' => 'Emp', 'email' => 'emp@example.test', 'password' => 'password']);

        // Owner, not connected: the offer to add and start the bot.
        $this->actingAs($this->owner)->get(route('seller.dashboard'))->assertOk()
            ->assertSee('data-telegram-status="not-connected"', false)
            ->assertSee(__('sellers.connect.dashboard_not_connected'))
            ->assertSee(__('sellers.telegram.connect'));

        // Employee: status only, and the card's actions are refused.
        $this->actingAs($employee)->get(route('seller.dashboard'))->assertOk()
            ->assertSee(__('sellers.connect.dashboard_owner_only'))
            ->assertDontSee(__('sellers.telegram.connect'));
        $employee->update(['mobile' => '998907777777']);
        Livewire::actingAs($employee->fresh())->test(TelegramConnect::class)->call('connect')->assertForbidden();

        // After the owner shares the matching number, both see it connected.
        $this->start();
        $this->webhook(['contact' => ['phone_number' => '+998901234567', 'user_id' => 555]]);

        foreach ([$this->owner, $employee] as $user) {
            $this->actingAs($user->fresh())->get(route('seller.dashboard'))->assertOk()
                ->assertSee('data-telegram-status="connected"', false)
                ->assertDontSee(__('sellers.connect.dashboard_not_connected'));
        }
    }

    public function test_the_bot_page_explains_the_bot_and_lets_only_the_owner_connect(): void
    {
        $this->seller->forceFill(['status' => 'approved'])->save();
        $employee = $this->seller->addEmployee(['name' => 'Emp', 'email' => 'emp2@example.test', 'password' => 'password']);

        $this->actingAs($this->owner)->get(route('seller.telegram'))->assertOk()
            ->assertSee(__('sellers.bot.benefit_instant'))
            ->assertSee(__('sellers.bot.plan_free'))
            ->assertSee(__('sellers.bot.you_have_free'))
            ->assertSee(__('sellers.telegram.connect'));

        $this->actingAs($employee)->get(route('seller.telegram'))->assertOk()
            ->assertSee(__('sellers.bot.benefit_instant'))
            ->assertSee(__('sellers.connect.dashboard_owner_only'))
            ->assertDontSee(__('sellers.telegram.connect'));

        $this->get(route('seller.dashboard'))->assertOk()->assertSee(route('seller.telegram'));
    }

    public function test_the_bot_is_not_offered_or_connectable_before_the_company_is_approved(): void
    {
        $this->seller->forceFill(['status' => 'pending'])->save();

        $this->actingAs($this->owner)->get(route('seller.company'))->assertOk()
            ->assertDontSee(__('sellers.connect.title'))
            ->assertDontSee(__('sellers.telegram.connect'));

        $this->assertNull(app(SellerTelegramService::class)->linkUrlFor($this->owner->fresh()));
        Livewire::actingAs($this->owner)->test(TelegramConnect::class)->call('connect')->assertForbidden();
        $this->assertSame(0, TelegramLinkToken::count());
    }

    public function test_the_decision_is_sent_to_the_connected_seller(): void
    {
        $this->start();
        $this->share('998901234567');

        $this->seller->approve($this->admin());
        $this->artisan('telegram:send');
        $this->assertBotSaid('<b>New &lt;Co&gt;</b> is approved');
    }

    public function test_a_rejection_reaches_telegram_although_the_application_is_deleted(): void
    {
        $this->start();
        $this->share('998901234567');

        $this->seller->reject($this->admin(), 'INN <wrong>');
        $this->assertNull(Seller::find($this->seller->id));

        $this->artisan('telegram:send');
        $this->assertBotSaid('<b>New &lt;Co&gt;</b> was not approved.'."\n".'Reason: INN &lt;wrong&gt;');
    }
}
