{{-- Without a phone picture the desktop one is shown whole on phones, never cropped. --}}
@props(['banners', 'locale', 'defaultLocale', 'aspect' => 'aspect-[16/9] md:aspect-[4/1]', 'wide' => 'aspect-[4/1]'])

{{-- Hero banner frame (spec 23 section 4.1): sits on the cobalt hero band; no caption bar, the title is the image alt
     plus screen-reader text. Arrows overlay the image from md up, indicators sit under the frame. --}}
@php
    $disk = \Illuminate\Support\Facades\Storage::disk('public');
    // A link clipped by the frame would lose its ring, so the frame draws it.
    $frame = 'overflow-hidden rounded-lg border border-white/20 has-[a:focus-visible]:outline-2 has-[a:focus-visible]:outline-offset-2 has-[a:focus-visible]:outline-white';
    $arrow = 'absolute top-1/2 hidden size-11 -translate-y-1/2 items-center justify-center rounded-sm border border-graphite-300 bg-surface text-text-primary hover:bg-surface-hover focus-visible:border-2 focus-visible:border-cobalt-700 md:flex';
@endphp

@if ($banners->count() === 1)
    @php $banner = $banners->first(); $bannerTitle = $banner->title[$locale] ?? ($banner->title[$defaultLocale] ?? ''); @endphp
    <div class="{{ $frame }}">
        <x-storefront.banner-frame :href="$banner->link_url" class="block">
            @if ($banner->isDesigned())
                <x-storefront.designed-banner :banner="$banner" :locale="$locale" shape="hero" />
            @else
                <picture>
                    @if ($banner->mobile_image_path)
                        <source media="(max-width: 767px)" srcset="{{ $disk->url($banner->mobile_image_path) }}" width="1080" height="608">
                    @endif
                    <img src="{{ $disk->url($banner->image_path) }}" alt="{{ $bannerTitle }}" width="2464" height="616" class="{{ $banner->mobile_image_path ? $aspect : $wide }} w-full object-cover" loading="eager" fetchpriority="high">
                </picture>
                @if ($bannerTitle !== '')
                    <p class="sr-only">{{ $bannerTitle }}</p>
                @endif
            @endif
        </x-storefront.banner-frame>
    </div>
@else
    <div
        x-data="{
            current: 0,
            total: {{ $banners->count() }},
            timer: null,
            touchX: null,
            manual: false,
            reduceMotion: window.matchMedia('(prefers-reduced-motion: reduce)').matches,
            init() { this.play(); },
            play() { this.stop(); if (this.reduceMotion || this.manual) return; this.timer = setInterval(() => this.current = (this.current + 1) % this.total, 5500); },
            stop() { if (this.timer) { clearInterval(this.timer); this.timer = null; } },
            {{-- Any action by the visitor ends autoplay for this page view. --}}
            choose(index) { this.manual = true; this.stop(); this.current = (index + this.total) % this.total; },
        }"
        x-on:mouseenter="stop()"
        x-on:mouseleave="play()"
        x-on:focusin="stop()"
        x-on:focusout="play()"
        {{-- Swipe on phones: left = next, right = previous. --}}
        x-on:touchstart.passive="touchX = $event.touches[0].clientX"
        x-on:touchend.passive="if (touchX !== null) { const dx = $event.changedTouches[0].clientX - touchX; touchX = null; if (Math.abs(dx) > 40) choose(current + (dx < 0 ? 1 : -1)); }"
        x-on:keydown.left="choose(current - 1)"
        x-on:keydown.right="choose(current + 1)"
        role="region"
        aria-roledescription="carousel"
        aria-label="{{ __('storefront.home.hero_carousel_label') }}"
    >
        <div class="relative {{ $frame }}">
            {{-- All slides stay in the DOM (crawlable); off-screen ones are aria-hidden and out of the tab order. --}}
            <div class="flex transition-transform duration-500 ease-out motion-reduce:transition-none" :style="`transform: translateX(-${current * 100}%)`">
                @foreach ($banners as $banner)
                    @php $bannerTitle = $banner->title[$locale] ?? ($banner->title[$defaultLocale] ?? ''); @endphp
                    <div class="w-full shrink-0" :aria-hidden="current !== {{ $loop->index }} ? 'true' : 'false'">
                        <x-storefront.banner-frame :href="$banner->link_url" class="block" x-bind:tabindex="current === {{ $loop->index }} ? 0 : -1">
                            @if ($banner->isDesigned())
                                <x-storefront.designed-banner :banner="$banner" :locale="$locale" shape="hero" />
                            @else
                                <picture>
                                    @if ($banner->mobile_image_path)
                                        <source media="(max-width: 767px)" srcset="{{ $disk->url($banner->mobile_image_path) }}" width="1080" height="608">
                                    @endif
                                    <img src="{{ $disk->url($banner->image_path) }}" alt="{{ $bannerTitle }}" width="2464" height="616" class="{{ $banner->mobile_image_path ? $aspect : $wide }} w-full object-cover" loading="{{ $loop->first ? 'eager' : 'lazy' }}" fetchpriority="{{ $loop->first ? 'high' : 'auto' }}">
                                </picture>
                                @if ($bannerTitle !== '')
                                    <p class="sr-only">{{ $bannerTitle }}</p>
                                @endif
                            @endif
                        </x-storefront.banner-frame>
                    </div>
                @endforeach
            </div>

            <button type="button" x-on:click="choose(current - 1)" aria-label="{{ __('storefront.home.hero_carousel_prev') }}" class="{{ $arrow }} left-3">
                <x-storefront.icon name="chevron-left" class="size-5" stroke="2" />
            </button>
            <button type="button" x-on:click="choose(current + 1)" aria-label="{{ __('storefront.home.hero_carousel_next') }}" class="{{ $arrow }} right-3">
                <x-storefront.icon name="chevron-right" class="size-5" stroke="2" />
            </button>
        </div>

        <div class="mt-2 flex justify-center gap-1">
            @foreach ($banners as $banner)
                <button
                    type="button"
                    x-on:click="choose({{ $loop->index }})"
                    aria-label="{{ __('storefront.home.hero_carousel_goto', ['n' => $loop->iteration]) }}"
                    @if ($loop->first) aria-current="true" @endif
                    :aria-current="current === {{ $loop->index }} ? 'true' : null"
                    class="hit flex h-6 w-11 items-center justify-center rounded-sm"
                >
                    <span class="h-1 rounded-xs {{ $loop->first ? 'w-8 bg-white' : 'w-4 bg-cobalt-300' }}" :class="current === {{ $loop->index }} ? 'w-8 bg-white' : 'w-4 bg-cobalt-300'"></span>
                </button>
            @endforeach
        </div>
    </div>
@endif
