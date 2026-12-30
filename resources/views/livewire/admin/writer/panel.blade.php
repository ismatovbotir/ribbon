{{-- "Write with Claude" on the article and page forms; see Livewire\Concerns\WritesWithClaude. --}}
<x-section :title="__('admin.writer.title')">
    @if ($writerTask?->isWaiting())
        <div wire:poll.5s class="flex items-start gap-3" role="status">
            <x-badge variant="info" :dot="true">{{ __('admin.writer.status.'.$writerTask->status) }}</x-badge>
            <p class="text-sm text-text-secondary">{{ __('admin.writer.waiting') }}</p>
        </div>
    @elseif ($writerTask?->status === 'ready')
        <div role="status">
            <p class="text-sm font-medium text-text-primary">{{ __('admin.writer.ready_'.$writerTask->kind) }}</p>
            <p class="mt-1 text-sm text-text-secondary">{{ __('admin.writer.ready_hint', ['locales' => strtoupper(implode(', ', array_keys($writerTask->result['locales'])))]) }}</p>
            <div class="mt-3 flex flex-wrap gap-2">
                <x-button type="button" variant="primary" wire:click="applyWriterTask" wire:loading.attr="disabled" wire:target="applyWriterTask">{{ __('admin.writer.apply') }}</x-button>
                <x-button type="button" variant="ghost" wire:click="dismissWriterTask">{{ __('admin.writer.discard') }}</x-button>
            </div>
        </div>
    @else
        @if ($writerTask?->status === 'failed')
            <p class="mb-3 text-sm text-danger-700" role="alert">{{ __('admin.writer.error.'.$writerTask->error) }}</p>
        @endif

        @if ($writerNotes)
            <x-alert variant="warning">
                <p class="font-medium">{{ __('admin.writer.applied') }}</p>
                @if ($writerNotes['gaps'])
                    <p class="mt-1">{{ __('admin.writer.gaps') }}</p>
                @endif
                @if ($writerNotes['numbers'])
                    <p class="mt-1">{{ __('admin.writer.numbers') }} <span class="font-mono">{{ implode(', ', $writerNotes['numbers']) }}</span></p>
                @endif
                @if ($writerNotes['changes'])
                    <ul class="mt-2 list-disc space-y-1 pl-5">
                        @foreach ($writerNotes['changes'] as $change)
                            <li>{{ $change }}</li>
                        @endforeach
                    </ul>
                @endif
            </x-alert>
        @endif

        @if ($writerBlocked)
            <p class="text-sm text-text-secondary">{{ __('admin.writer.error.'.$writerBlocked) }}</p>
        @else
            <div class="flex flex-wrap items-end gap-3">
                <div>
                    <label for="writer-locale" class="mb-1 block text-sm font-medium text-text-primary">{{ __('admin.writer.from') }}</label>
                    <x-select id="writer-locale" wire:model="writerLocale" class="w-28">
                        @foreach (config('ribbon.locales') as $locale)
                            <option value="{{ $locale }}">{{ strtoupper($locale) }}</option>
                        @endforeach
                    </x-select>
                </div>
                <x-button type="button" variant="secondary" wire:click="translateWithClaude" wire:loading.attr="disabled" wire:target="translateWithClaude, improveWithClaude">{{ __('admin.writer.translate') }}</x-button>
                @if ($writerCanImprove)
                    <x-button type="button" variant="secondary" wire:click="improveWithClaude" wire:loading.attr="disabled" wire:target="translateWithClaude, improveWithClaude">{{ __('admin.writer.improve') }}</x-button>
                @endif
            </div>
            <label class="mt-3 inline-flex items-center gap-2 text-sm text-text-primary">
                <input type="checkbox" wire:model="writerOverwrite" class="size-4 accent-accent-700">
                {{ __('admin.writer.overwrite') }}
            </label>
            <p class="mt-2 text-xs text-text-muted">{{ __('admin.writer.panel_hint') }}</p>
        @endif

        @error('writer')
            <p class="mt-2 text-sm text-danger-700" role="alert">{{ $message }}</p>
        @enderror
    @endif
</x-section>
