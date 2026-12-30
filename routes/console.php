<?php

use App\Models\AiBotVisit;
use App\Models\BotUnanswered;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Telegram alerts (new sellers, requests, decisions). First, so nothing delays them.
Schedule::command('telegram:send')->everyMinute()->withoutOverlapping(5);

// Shared hosting runs only `schedule:run` from cron; the command is
// idempotent (see seller_subscription_reminders), so overlapping/repeated
// runs are safe.
Schedule::command('subscriptions:remind')->dailyAt('09:00');

// Chat button messages: needs cron to run `schedule:run` every minute.
Schedule::command('chat-messages:send')->everyMinute()->withoutOverlapping();

// Clears old bot Unanswered questions (see BotUnanswered::prunable).
Schedule::command('model:prune', ['--model' => [BotUnanswered::class, AiBotVisit::class]])->dailyAt('03:30');

// Speed on shared hosting (see WarmSite): compiled caches are built when
// missing and the home page is requested so PHP stays awake; every evening
// the caches are rebuilt and all main pages are requested.
Schedule::command('site:warm --home')->everyFiveMinutes()->withoutOverlapping(5);
Schedule::command('site:warm --rebuild')->dailyAt('21:00')->withoutOverlapping(30);

// Claude writing jobs from the admin panel. Last, because one run can take
// minutes. The lock expires on its own if the host kills the process.
Schedule::command('content:write')->everyMinute()->withoutOverlapping(20);
