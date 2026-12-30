<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">

        <link rel="icon" type="image/svg+xml" href="/favicon.svg">
        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">

        <title>{{ isset($title) ? $title.' · Ribbon Seller' : 'Ribbon Seller' }}</title>

        <x-upload-limit />

        @fonts

        @vite(['resources/css/app.css', 'resources/js/app.js'])

        @livewireStyles
    </head>
    <body class="panel-seller bg-surface text-text-primary text-sm antialiased">
        @php
            // Null or not approved only on the company page (seller.company);
            // every other page is behind `seller.auth`.
            $sellerCompany = Auth::user()->sellers()->first();
        @endphp

        <x-panel.shell
            :tag="trim(\Illuminate\Support\Str::after(__('sellers.nav.brand'), 'Ribbon'))"
            :user-name="Auth::user()->name"
            :user-sub="$sellerCompany?->name"
            :breadcrumb="$breadcrumb ?? [['label' => __('sellers.nav.dashboard')]]"
            :logout-label="__('sellers.nav.logout')"
            :open-label="__('sellers.nav.open_menu')"
            :close-label="__('sellers.nav.close_menu')"
        >
            <x-slot:nav><x-seller.nav /></x-slot:nav>
            <x-slot:sidebarFooter>
                @if ($sellerCompany)<p class="truncate text-xs font-medium text-text-primary">{{ $sellerCompany->name }}</p>@endif
                <p class="text-xs text-text-muted">{{ __('sellers.nav.company_panel_label') }}</p>
            </x-slot:sidebarFooter>
            {{-- The seller's own moderation status stays persistently visible (design doc 02). --}}
            <x-slot:topbarExtra>
                @if ($sellerCompany)
                    <span class="hidden sm:inline-flex"><x-status-badge :status="$sellerCompany->status">{{ __('sellers.status.'.$sellerCompany->status) }}</x-status-badge></span>
                @endif
            </x-slot:topbarExtra>
            {{ $slot }}
        </x-panel.shell>

        <x-dev.role-switcher />

        @livewireScripts
    </body>
</html>
