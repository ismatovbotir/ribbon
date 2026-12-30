@props(['settings'])

{{-- Thin contact line above the header (scrolls away; the header below stays sticky). Shows only what is filled in
     in admin Settings: phone, email, working hours, Telegram. Phones get the phone number and Telegram only. --}}
@php
    $locale = app()->getLocale();
    $hours = $settings->working_hours[$locale] ?? ($settings->working_hours[config('ribbon.locales')[0]] ?? '');
    $hours = trim((string) preg_replace('/\s*\R\s*/', ', ', trim((string) $hours)));
    $phone = $settings->admin_phone;
    $email = $settings->admin_email;
    $bot = $settings->isTelegramBotConnected() ? 'https://t.me/'.$settings->telegram_bot_username : null;
    $channel = $settings->telegram_channel_url;
    $link = 'hit inline-flex h-9 items-center gap-1.5 whitespace-nowrap text-graphite-200 hover:text-white hover:underline';
@endphp
@if ($phone || $email || $hours !== '' || $bot || $channel)
    <div class="bg-graphite-900 text-xs text-graphite-200">
        <div class="mx-auto flex h-9 max-w-7xl items-center justify-between gap-x-6 px-4 md:px-6">
            <ul class="flex min-w-0 items-center gap-x-6">
                @if ($phone)
                    <li><a href="tel:{{ preg_replace('/[^\d+]/', '', $phone) }}" class="{{ $link }} font-mono tabular-nums"><x-storefront.icon name="phone" class="size-4 shrink-0" />{{ $phone }}</a></li>
                @endif
                @if ($email)
                    <li class="{{ $phone ? 'hidden md:block' : '' }}"><a href="mailto:{{ $email }}" class="{{ $link }}"><x-storefront.icon name="email" class="size-4 shrink-0" />{{ $email }}</a></li>
                @endif
                @if ($hours !== '')
                    <li class="hidden min-w-0 items-center gap-1.5 lg:flex"><x-storefront.icon name="time" class="size-4 shrink-0" /><span class="truncate">{{ $hours }}</span></li>
                @endif
            </ul>
            <ul class="flex shrink-0 items-center gap-x-6">
                @if ($bot)
                    <li><a href="{{ $bot }}" target="_blank" rel="noopener" class="{{ $link }}"><x-storefront.icon name="paper-plane" class="size-4 shrink-0" />{{ __('storefront.footer.chat_telegram') }}</a></li>
                @endif
                @if ($channel)
                    <li class="{{ $bot ? 'hidden md:block' : '' }}"><a href="{{ $channel }}" target="_blank" rel="noopener" class="{{ $link }}">{{ __('storefront.contact.channel') }}</a></li>
                @endif
            </ul>
        </div>
    </div>
@endif
