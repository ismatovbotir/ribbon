<?php

namespace App\Livewire\Admin\Settings;

use App\Livewire\Concerns\AuthorizesAdmin;
use App\Models\Setting;
use App\Services\TelegramBotService;
use Illuminate\Support\Str;
use Livewire\Component;

/**
 * Single form editing the one sitewide Setting row (see Setting::current())
 * — no create/index/edit routes, just this one page at admin.settings.show,
 * Super Admin only (see routes/web.php and EnsureUserIsSuperAdmin).
 */
class Show extends Component
{
    use AuthorizesAdmin;

    protected function adminAccess(): ?string
    {
        return 'super-admin';
    }

    public Setting $setting;

    public ?string $adminPhone = null;

    public ?string $adminEmail = null;

    /** One text for all three languages, for example "24/7" or "9:00-18:00". */
    public ?string $workingHours = null;

    public ?string $telegramBotToken = null;

    public ?string $subscriptionPrice = null;

    public ?string $graceDays = null;

    public ?string $reminderDays = null;

    public function mount(): void
    {
        $this->authorizeSuperAdmin();

        $this->setting = Setting::current();
        $this->resetForm();
    }

    protected function resetForm(): void
    {
        $this->adminPhone = $this->setting->admin_phone;
        $this->adminEmail = $this->setting->admin_email;
        $this->workingHours = $this->setting->working_hours[config('ribbon.locales')[0]] ?? null;
        // The saved token is never sent back to the page.
        $this->subscriptionPrice = $this->setting->subscription_price_uzs !== null ? (string) $this->setting->subscription_price_uzs : null;
        $this->graceDays = (string) $this->setting->graceDays();
        $this->reminderDays = (string) $this->setting->reminderDays();
    }

    /**
     * Verifies the typed token against Telegram's own getMe endpoint (so a
     * typo or revoked token is caught immediately, not discovered later
     * when notifications silently stop working), then registers this
     * app's webhook URL with a freshly generated secret. Only persists
     * anything once both steps succeed — a bad token never gets saved as
     * if it were good.
     */
    public function connectTelegramBot(TelegramBotService $telegram): void
    {
        $this->authorizeSuperAdmin();

        // With a token in .env the field may stay empty: that token is used.
        $envToken = (string) config('services.telegram.bot_token');

        $this->validate([
            'telegramBotToken' => [$envToken === '' ? 'required' : 'nullable', 'string', 'max:255'],
        ]);

        $this->telegramBotToken = filled($this->telegramBotToken) ? trim($this->telegramBotToken) : $envToken;

        $me = $telegram->getMe($this->telegramBotToken);

        if (! $me) {
            $this->addError('telegramBotToken', __('admin.ui.could_not_verify_this_token_with_telegram_double_check_it_an'));

            return;
        }

        $webhookSecret = Str::random(40);

        if (! $telegram->setWebhook($this->telegramBotToken, route('telegram.webhook'), $webhookSecret)) {
            $this->addError('telegramBotToken', __('admin.ui.the_token_is_valid_but_registering_the_webhook_with_telegram'));

            return;
        }

        $this->setting->update([
            'telegram_bot_token' => $this->telegramBotToken,
            'telegram_bot_username' => $me['username'],
            'telegram_webhook_secret' => $webhookSecret,
        ]);

        $this->telegramBotToken = null;

        session()->flash('status', "Connected as @{$me['username']} — webhook registered.");
    }

    public function disconnectTelegramBot(TelegramBotService $telegram): void
    {
        $this->authorizeSuperAdmin();

        if ($token = $this->setting->telegram_bot_token) {
            $telegram->deleteWebhook($token);
        }

        $this->setting->update([
            'telegram_bot_token' => null,
            'telegram_bot_username' => null,
            'telegram_webhook_secret' => null,
        ]);

        $this->telegramBotToken = null;

        session()->flash('status', __('admin.ui.telegram_bot_disconnected'));
    }

    public function save(): void
    {
        $this->authorizeSuperAdmin();

        $this->validate([
            'adminPhone' => ['nullable', 'string', 'max:32'],
            'adminEmail' => ['nullable', 'email', 'max:255'],
            'workingHours' => ['nullable', 'string', 'max:60'],
            'subscriptionPrice' => ['nullable', 'integer', 'min:0', 'max:2000000000'],
            'graceDays' => ['required', 'integer', 'min:0', 'max:60'],
            'reminderDays' => ['required', 'integer', 'min:0', 'max:30'],
        ]);

        $this->setting->update([
            'admin_phone' => $this->adminPhone,
            'admin_email' => $this->adminEmail,
            'working_hours' => filled($this->workingHours) ? array_fill_keys(config('ribbon.locales'), trim($this->workingHours)) : null,
            'subscription_price_uzs' => filled($this->subscriptionPrice) ? (int) $this->subscriptionPrice : null,
            'subscription_grace_days' => (int) $this->graceDays,
            'subscription_reminder_days' => (int) $this->reminderDays,
        ]);

        $this->resetForm();

        session()->flash('status', __('admin.ui.settings_saved'));
    }

    public function render()
    {
        $envToken = (string) config('services.telegram.bot_token');

        return view('livewire.admin.settings.show', [
            // The values from .env, for information. The token's secret part is
            // never sent to the page: only the bot's number and the last 4 characters.
            'envTokenMasked' => $envToken === '' ? null : Str::before($envToken, ':').':••••••••'.substr($envToken, -4),
            'envAdminChatId' => config('services.telegram.super_admin_chat_id'),
        ])->layout('layouts.admin', [
            'title' => __('admin.ui.settings'),
            'breadcrumb' => [
                ['label' => __('admin.ui.settings')],
            ],
        ]);
    }
}
