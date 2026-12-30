{{--
    Single form editing the one sitewide Setting row — see
    Livewire\Admin\Settings\Show's docblock.
--}}
<div class="w-full">
    <x-page-header :title="__('admin.ui.settings')" :subtitle="__('admin.ui.settings_subtitle')">
        <x-slot:actions>
            <x-button variant="primary" wire:click="save" wire:loading.attr="disabled" wire:target="save">
                {{ __('admin.ui.save_settings') }}
            </x-button>
        </x-slot:actions>
    </x-page-header>

    @if (session('status'))
        <div class="mb-6 rounded-md border border-success-200 bg-success-50 p-3 text-sm text-success-700">
            {{ session('status') }}
        </div>
    @endif

    <div class="grid grid-cols-1 gap-6 xl:grid-cols-2">
        {{-- Telegram bot --}}
        <div class="rounded-md border border-border-strong bg-surface-raised">
            <div class="border-b border-border bg-surface-subtle px-5 py-3">
                <h2 class="text-lg font-semibold text-text-primary">{{ __('admin.ui.telegram_bot') }}</h2>
            </div>
            <div class="px-5 py-5">
                @if ($setting->isTelegramBotConnected())
                    <div class="flex items-center justify-between rounded-sm border border-success-200 bg-success-50 px-4 py-3">
                        <div>
                            <p class="text-sm font-medium text-success-700">{{ __('admin.ui.connected_as', ['username' => $setting->telegram_bot_username]) }}</p>
                            <p class="mt-0.5 text-xs text-success-700">{{ __('admin.ui.webhook_registered_messages_sent_to_this_bot_appear_in_the_i') }} <a href="{{ route('admin.telegram.show') }}" wire:navigate class="underline">{{ __('admin.ui.open_inbox') }}</a></p>
                        </div>
                        <x-button type="button" variant="ghost" wire:click="disconnectTelegramBot" wire:loading.attr="disabled" wire:target="disconnectTelegramBot" wire:confirm="{{ __('admin.ui.disconnect_the_telegram_bot_notifications_and_the_messages_i') }}">
                            {{ __('admin.ui.disconnect') }}
                        </x-button>
                    </div>
                @else
                    <label for="field-telegramBotToken" class="mb-1 block text-sm font-medium text-text-primary">{{ __('admin.ui.bot_token') }}</label>
                    <div class="flex max-w-lg flex-col items-stretch gap-2 sm:flex-row sm:items-start">
                        <div class="min-w-0 flex-1">
                            <x-input id="field-telegramBotToken" type="text" wire:model="telegramBotToken" :error="$errors->has('telegramBotToken')" placeholder="123456789:AAExampleTokenFromBotFather" />
                            @error('telegramBotToken')
                                <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
                            @enderror
                        </div>
                        <x-button type="button" variant="primary" wire:click="connectTelegramBot" wire:loading.attr="disabled" wire:target="connectTelegramBot" class="shrink-0">
                            <span wire:loading.remove wire:target="connectTelegramBot">{{ __('admin.ui.connect_set_webhook') }}</span>
                            <span wire:loading wire:target="connectTelegramBot">{{ __('admin.ui.connecting') }}</span>
                        </x-button>
                    </div>
                    <p class="mt-1 text-xs text-text-muted">{{ $envTokenMasked ? __('admin.ui.bot_token_env_hint') : __('admin.ui.botfather_caption') }}</p>
                @endif

                {{-- Set on the server in .env; shown for information, changed only there. --}}
                <dl class="mt-5 max-w-lg border-t border-border pt-3 text-sm">
                    <div class="grid grid-cols-[2fr_3fr] gap-3 py-1.5">
                        <dt class="text-text-secondary">{{ __('admin.ui.bot_token_env') }}</dt>
                        <dd class="font-mono break-all text-text-primary" data-env-token>{{ $envTokenMasked ?? __('admin.ui.env_not_set') }}</dd>
                    </div>
                    <div class="grid grid-cols-[2fr_3fr] gap-3 py-1.5">
                        <dt class="text-text-secondary">{{ __('admin.ui.admin_chat_id_env') }}</dt>
                        <dd class="font-mono text-text-primary" data-env-chat>{{ $envAdminChatId ?: __('admin.ui.env_not_set') }}</dd>
                    </div>
                </dl>
            </div>
        </div>

        {{-- Contact --}}
        <div class="rounded-md border border-border-strong bg-surface-raised">
            <div class="border-b border-border bg-surface-subtle px-5 py-3">
                <h2 class="text-lg font-semibold text-text-primary">{{ __('admin.ui.contact') }}</h2>
            </div>
            <div class="grid grid-cols-1 gap-5 px-5 py-5 sm:grid-cols-2">
                <div>
                    <label for="field-adminPhone" class="mb-1 block text-sm font-medium text-text-primary">{{ __('admin.ui.admin_phone') }}</label>
                    <x-input id="field-adminPhone" type="text" wire:model="adminPhone" :error="$errors->has('adminPhone')" placeholder="+998 90 123 45 67" />
                    @error('adminPhone')
                        <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="field-adminEmail" class="mb-1 block text-sm font-medium text-text-primary">{{ __('admin.ui.admin_email') }}</label>
                    <x-input id="field-adminEmail" type="email" wire:model="adminEmail" :error="$errors->has('adminEmail')" placeholder="hello@ribbon.uz" />
                    @error('adminEmail')
                        <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="field-workingHours" class="mb-1 block text-sm font-medium text-text-primary">{{ __('admin.ui.working_hours') }}</label>
                    <x-input id="field-workingHours" type="text" wire:model="workingHours" maxlength="60" :error="$errors->has('workingHours')" placeholder="24/7" />
                    <p class="mt-1 text-xs text-text-muted">{{ __('admin.ui.working_hours_hint') }}</p>
                    @error('workingHours')
                        <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
                    @enderror
                </div>
            </div>
            <p class="px-5 pb-5 text-xs text-text-muted">{{ __('admin.ui.shown_in_the_storefront_footer_when_set') }}</p>
        </div>

        {{-- Subscriptions --}}
        <div class="xl:col-span-2 rounded-md border border-border-strong bg-surface-raised">
            <div class="border-b border-border bg-surface-subtle px-5 py-3">
                <h2 class="text-lg font-semibold text-text-primary">{{ __('admin.settings.subscriptions') }}</h2>
            </div>
            <div class="grid grid-cols-1 gap-5 px-5 py-5 sm:grid-cols-3">
                <x-field :label="__('admin.settings.price')" for="subscriptionPrice" :hint="__('admin.settings.price_hint')" :error="$errors->first('subscriptionPrice')">
                    <x-input id="subscriptionPrice" type="number" inputmode="numeric" min="0" step="1" class="font-mono" wire:model="subscriptionPrice" :error="$errors->has('subscriptionPrice')" />
                </x-field>
                <x-field :label="__('admin.settings.grace_days')" for="graceDays" :hint="__('admin.settings.grace_hint')" :error="$errors->first('graceDays')">
                    <x-input id="graceDays" type="number" inputmode="numeric" min="0" max="60" step="1" class="font-mono" wire:model="graceDays" :error="$errors->has('graceDays')" />
                </x-field>
                <x-field :label="__('admin.settings.reminder_days')" for="reminderDays" :hint="__('admin.settings.reminder_hint')" :error="$errors->first('reminderDays')">
                    <x-input id="reminderDays" type="number" inputmode="numeric" min="0" max="30" step="1" class="font-mono" wire:model="reminderDays" :error="$errors->has('reminderDays')" />
                </x-field>
            </div>
        </div>

        <div class="flex items-center justify-end gap-2 xl:col-span-2">
            <x-button variant="primary" wire:click="save" wire:loading.attr="disabled" wire:target="save">
                {{ __('admin.ui.save_settings') }}
            </x-button>
        </div>
    </div>
</div>
