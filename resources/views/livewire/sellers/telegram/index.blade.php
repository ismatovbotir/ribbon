<div>
    <x-page-header :title="__('sellers.bot.title')" :subtitle="__('sellers.bot.subtitle')" />

    <x-section :title="__('sellers.bot.benefits_title')">
        <ul class="grid gap-4 md:grid-cols-2">
            @foreach (['instant', 'outcome', 'decision', 'reminder'] as $benefit)
                <li class="flex gap-3">
                    <x-icon name="check" class="mt-0.5 size-5 shrink-0 text-accent-700" />
                    <div>
                        <p class="text-sm font-semibold text-text-primary">{{ __("sellers.bot.benefit_{$benefit}") }}</p>
                        <p class="mt-0.5 text-sm text-text-secondary">{{ __("sellers.bot.benefit_{$benefit}_text") }}</p>
                    </div>
                </li>
            @endforeach
        </ul>
    </x-section>

    {{-- Said plainly: what a free seller gets and what comes with a subscription. --}}
    <x-section :title="__('sellers.bot.plans_title')" class="mt-6">
        <div class="grid gap-4 md:grid-cols-2">
            <div class="border border-border p-4 {{ $fullAlerts ? '' : 'border-accent-700' }}">
                <p class="text-sm font-semibold text-text-primary">{{ __('sellers.bot.plan_free') }}</p>
                <p class="mt-1 text-sm text-text-secondary">{{ __('sellers.telegram.tier_free') }}</p>
            </div>
            <div class="border border-border p-4 {{ $fullAlerts ? 'border-accent-700' : '' }}">
                <p class="text-sm font-semibold text-text-primary">{{ __('sellers.bot.plan_paid') }}</p>
                <p class="mt-1 text-sm text-text-secondary">{{ __('sellers.telegram.tier_full') }}</p>
            </div>
        </div>
        <p class="mt-3 text-sm text-text-primary">{{ $fullAlerts ? __('sellers.bot.you_have_full') : __('sellers.bot.you_have_free') }}</p>
    </x-section>

    <div data-telegram-status="{{ $connected ? 'connected' : 'not-connected' }}">
        @if (! $botAvailable)
            <x-section :title="__('sellers.connect.dashboard_title')" class="mt-6">
                <p class="text-sm text-text-muted">{{ __('sellers.telegram.unavailable') }}</p>
            </x-section>
        @elseif ($isOwner)
            <livewire:sellers.telegram-connect context="dashboard" />
        @else
            <x-section :title="__('sellers.connect.dashboard_title')" class="mt-6">
                <x-badge :variant="$connected ? 'success' : 'warning'" :dot="true">{{ $connected ? __('sellers.telegram.connected') : __('sellers.connect.dashboard_not_connected') }}</x-badge>
                <p class="mt-2 text-sm text-text-secondary">{{ __('sellers.connect.dashboard_owner_only') }}</p>
            </x-section>
        @endif
    </div>
</div>
