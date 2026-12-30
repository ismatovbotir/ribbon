<?php

namespace Tests\Feature;

use App\Livewire\Sellers\TelegramConnect;
use App\Models\City;
use App\Models\Country;
use App\Models\Region;
use App\Models\Role;
use App\Models\Seller;
use App\Models\Setting;
use App\Models\TelegramLink;
use App\Models\TelegramMessage;
use App\Models\User;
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
        $this->webhook(['text' => '/start seller'], $chatId);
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

    public function test_start_asks_for_the_number_and_does_not_connect_yet(): void
    {
        $this->start();

        $this->assertSame(0, TelegramLink::count());
        Http::assertSent(fn (Request $r) => ($r['reply_markup']['keyboard'][0][0]['request_contact'] ?? false) === true);
    }

    public function test_sharing_the_number_finds_the_owner_and_connects(): void
    {
        $this->start();
        $this->share('+998 90 123 45 67');

        $this->assertSame('555', $this->owner->telegramLink()->sole()->chat_id);
        $this->assertNotNull($this->owner->fresh()->mobile_verified_at);
        $this->assertBotSaid('New buyer requests will arrive here');
        $this->assertSame(0, TelegramMessage::count()); // the number is not kept in the inbox
    }

    public function test_unknown_numbers_and_other_peoples_contacts_are_refused(): void
    {
        $this->start();
        $this->share('+998 90 999 99 99');
        $this->assertBotSaid(__('sellers.telegram.number_unknown'));

        // Someone else's contact card carrying the owner's number.
        $this->share('+998901234567', 999);
        $this->assertSame(0, TelegramLink::count());

        // Still waiting: the right, own number connects.
        $this->share('998901234567');
        $this->assertSame(1, TelegramLink::count());
    }

    public function test_an_employee_or_an_unapproved_company_number_is_not_connected(): void
    {
        $employee = $this->seller->addEmployee(['name' => 'Emp', 'email' => 'emp9@example.test', 'password' => 'password']);
        $employee->update(['mobile' => '998907770011']);

        $this->start(600);
        $this->webhook(['contact' => ['phone_number' => '+998907770011', 'user_id' => 600]], 600);
        $this->assertSame(0, TelegramLink::count());

        $this->seller->forceFill(['status' => 'pending'])->save();
        $this->start();
        $this->share('+998901234567');
        $this->assertSame(0, TelegramLink::count());
    }

    public function test_a_number_without_start_or_after_expiry_is_not_a_seller_connection(): void
    {
        $this->share('+998901234567');
        $this->assertSame(0, TelegramLink::count());

        $this->start();
        $this->travel(16)->minutes();
        $this->share('+998901234567');
        $this->assertSame(0, TelegramLink::count());
    }

    public function test_the_card_is_a_plain_bot_link_then_the_connected_state(): void
    {
        Livewire::actingAs($this->owner)->test(TelegramConnect::class)
            ->assertSee('+998901234567')
            ->assertSee('https://t.me/ribbon_bot?start=seller')
            ->assertSee(__('sellers.connect.open'));

        $this->start();
        $this->share('998901234567');

        $page = Livewire::actingAs($this->owner->fresh())->test(TelegramConnect::class)
            ->assertSee(__('sellers.telegram.connected'))
            ->assertDontSee('https://t.me/ribbon_bot?start=seller');
        $page->set('mobile', '+998905555555')->call('saveMobile')->assertForbidden();

        $this->actingAs($this->owner->fresh())->get('/seller/dashboard')->assertOk()->assertSee(__('sellers.telegram.connected'));
    }

    public function test_the_dashboard_shows_the_bot_status_and_only_the_owner_can_connect(): void
    {
        $this->seller->forceFill(['status' => 'approved'])->save();
        $employee = $this->seller->addEmployee(['name' => 'Emp', 'email' => 'emp@example.test', 'password' => 'password']);

        // Owner, not connected: the offer to add and start the bot.
        $this->actingAs($this->owner)->get(route('seller.dashboard'))->assertOk()
            ->assertSee('data-telegram-status="not-connected"', false)
            ->assertSee(__('sellers.connect.dashboard_not_connected'))
            ->assertSee(__('sellers.connect.open'));

        // Employee: status only, and the card's actions are refused.
        $this->actingAs($employee)->get(route('seller.dashboard'))->assertOk()
            ->assertSee(__('sellers.connect.dashboard_owner_only'))
            ->assertDontSee(__('sellers.connect.open'));
        $employee->update(['mobile' => '998907777777']);
        Livewire::actingAs($employee->fresh())->test(TelegramConnect::class)->set('mobile', '+998907777777')->call('saveMobile')->assertForbidden();

        // After the owner shares the matching number, both see it connected.
        $this->start();
        $this->share('+998901234567');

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
            ->assertSee(__('sellers.connect.open'));

        $this->actingAs($employee)->get(route('seller.telegram'))->assertOk()
            ->assertSee(__('sellers.bot.benefit_instant'))
            ->assertSee(__('sellers.connect.dashboard_owner_only'))
            ->assertDontSee(__('sellers.connect.open'));

        $this->get(route('seller.dashboard'))->assertOk()->assertSee(route('seller.telegram'));
    }

    public function test_the_bot_is_not_offered_or_connectable_before_the_company_is_approved(): void
    {
        $this->seller->forceFill(['status' => 'pending'])->save();

        $this->actingAs($this->owner)->get(route('seller.company'))->assertOk()
            ->assertDontSee(__('sellers.connect.title'))
            ->assertDontSee(__('sellers.connect.open'));

        Livewire::actingAs($this->owner)->test(TelegramConnect::class)->assertDontSee('https://t.me/ribbon_bot');

        $this->start();
        $this->share('+998901234567');
        $this->assertSame(0, TelegramLink::count());
    }

    public function test_the_decision_is_sent_to_the_connected_seller(): void
    {
        $this->start();
        $this->share('+998901234567');

        $this->seller->approve($this->admin());
        $this->artisan('telegram:send');
        $this->assertBotSaid('<b>New &lt;Co&gt;</b> is approved');
    }

    public function test_a_rejection_reaches_telegram_although_the_application_is_deleted(): void
    {
        $this->start();
        $this->share('+998901234567');

        $this->seller->reject($this->admin(), 'INN <wrong>');
        $this->assertNull(Seller::find($this->seller->id));

        $this->artisan('telegram:send');
        $this->assertBotSaid('<b>New &lt;Co&gt;</b> was not approved.'."\n".'Reason: INN &lt;wrong&gt;');
    }
}
