@props(['href', 'name', 'count' => null, 'image' => null, 'icon' => null])

{{-- Compact category tile (spec 23 section 4.2): stacked on phones and tablets, icon-left row from lg up (three tablet
     columns are too narrow for icon, name and arrow side by side). --}}
<a href="{{ $href }}" wire:navigate {{ $attributes->class(['group flex min-h-28 flex-col items-start gap-2 rounded-md border border-border bg-surface p-3 text-left hover:border-accent-700 hover:bg-surface-tint md:min-h-24 md:p-4 lg:flex-row lg:items-center lg:gap-4']) }}>
    <span class="flex size-10 shrink-0 items-center justify-center overflow-hidden rounded-sm bg-surface-tint text-accent-700 group-hover:bg-accent-700 group-hover:text-white md:size-14">
        @if ($image)
            <img src="{{ $image }}" alt="" width="56" height="56" loading="lazy" class="size-full object-cover">
        @else
            <x-storefront.icon :name="$icon ?: 'product'" class="size-6 md:size-8" />
        @endif
    </span>
    <span class="min-w-0 lg:flex-1">
        <span class="line-clamp-3 font-display text-sm font-semibold wrap-anywhere hyphens-auto text-text-primary group-hover:text-accent-700 md:text-base">{{ $name }}</span>
        @if ($count)
            <span class="mt-0.5 block text-xs text-text-muted tabular-nums md:text-sm">{{ trans_choice('storefront.home.tile_count', $count, ['count' => $count]) }}</span>
        @endif
    </span>
    <x-storefront.icon name="arrow-right" class="hidden size-4 shrink-0 text-text-muted group-hover:text-accent-700 lg:block" stroke="2" />
</a>
