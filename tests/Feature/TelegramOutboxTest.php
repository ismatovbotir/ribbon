<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Setting;
use App\Models\TelegramOutboxMessage;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TelegramOutboxTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.telegram.bot_token' => 'TEST']);
    }

    public function test_the_task_runs_every_minute(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains((string) $event->command, 'telegram:send'));

        $this->assertSame('* * * * *', $event?->expression);
    }

    public function test_a_failed_message_waits_and_others_still_go(): void
    {
        Http::fake(['api.telegram.org/*' => fn ($r) => $r['chat_id'] === '1' ? Http::response(['ok' => false], 403) : Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);
        TelegramOutboxMessage::add(1, 'blocked');
        TelegramOutboxMessage::add(2, 'fine');

        $this->artisan('telegram:send');
        $this->assertSame(['1', 1], [TelegramOutboxMessage::sole()->chat_id, TelegramOutboxMessage::sole()->attempts]);

        $this->artisan('telegram:send'); // not due yet
        Http::assertSentCount(2);

        foreach (range(2, 10) as $attempt) {
            $this->travel(61)->minutes();
            $this->artisan('telegram:send');
        }
        $this->assertSame(0, TelegramOutboxMessage::count()); // given up after 10 tries
        Http::assertSentCount(11);
    }

    public function test_an_outage_stops_the_run_early_and_loses_nothing(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response([], 500)]);
        foreach (range(1, 8) as $chat) {
            TelegramOutboxMessage::add($chat, 'x');
        }

        $this->artisan('telegram:send');

        Http::assertSentCount(5);
        $this->assertSame(8, TelegramOutboxMessage::count());
    }

    public function test_messages_wait_until_a_bot_is_connected(): void
    {
        config(['services.telegram.bot_token' => null]);
        Setting::current()->update(['telegram_bot_token' => null]);
        Http::fake();
        TelegramOutboxMessage::add(1, 'x');

        $this->artisan('telegram:send');

        Http::assertNothingSent();
        $this->assertSame(1, TelegramOutboxMessage::count());
    }

    public function test_the_super_admin_is_warned_when_messages_are_stuck(): void
    {
        $admin = User::factory()->create();
        $admin->roles()->attach(Role::where('slug', 'super-admin')->firstOrFail());
        TelegramOutboxMessage::add(1, 'x');

        $this->actingAs($admin)->get(route('admin.categories.index'))->assertOk()->assertDontSee(__('admin.telegram_outbox_stuck'));
        $this->travel(16)->minutes();
        $this->get(route('admin.categories.index'))->assertOk()->assertSee(__('admin.telegram_outbox_stuck'));
    }

    public function test_a_missing_table_does_not_break_anything(): void
    {
        Schema::drop('telegram_outbox');

        TelegramOutboxMessage::add(1, 'x');

        $this->assertFalse(TelegramOutboxMessage::isStuck());
    }
}
