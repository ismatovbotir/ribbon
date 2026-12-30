@props([])

{{-- Home reassurance strip (spec 20 8.3, look per spec 23 4.3). Server-rendered, no headings. Copy lives in lang storefront.trust.* (owner may edit). --}}
@php
    $items = [
        ['icon' => 'security', 'key' => 'verified'],
        ['icon' => 'money', 'key' => 'payment'],
        ['icon' => 'document', 'key' => 'prices'],
        ['icon' => 'chat', 'key' => 'request'],
    ];
@endphp
<section aria-label="{{ __('storefront.trust.label') }}" {{ $attributes->class(['on-dark bg-band-dark']) }}>
    <div class="page-wrap py-6 md:py-8">
        <ul class="grid grid-cols-2 gap-x-4 gap-y-6 lg:grid-cols-4 lg:gap-x-0">
            @foreach ($items as $i)
                <li class="flex flex-col items-center gap-3 text-center lg:flex-row lg:gap-4 lg:border-l lg:border-band-dark-line lg:px-5 lg:text-left lg:first:border-l-0 lg:first:pl-0 lg:last:pr-0">
                    <span class="flex size-12 shrink-0 items-center justify-center rounded-sm border border-band-dark-line bg-graphite-800 text-cobalt-300">
                        <x-storefront.icon :name="$i['icon']" class="size-6" />
                    </span>
                    <p class="text-sm font-semibold text-balance text-white lg:text-[0.9375rem] lg:leading-snug">{{ __('storefront.trust.'.$i['key']) }}</p>
                </li>
            @endforeach
        </ul>
    </div>
</section>
