{{-- Super Admin's chat with AI. Every message is escaped; answers are plain text. --}}
<div class="mx-auto w-full max-w-3xl">
    <x-page-header :title="__('admin.ai.chat_title')" :subtitle="__('admin.ai.chat_subtitle')">
        <x-slot:actions>
            @if ($messages)
                <x-button variant="ghost" wire:click="clear" wire:confirm="{{ __('admin.ai.clear_confirm') }}">{{ __('admin.ai.clear') }}</x-button>
            @endif
        </x-slot:actions>
    </x-page-header>

    @if ($blocked)
        <div class="mb-4 rounded-md border border-warning-200 bg-warning-50 p-3 text-sm text-warning-700" role="status">
            {{ __('admin.writer.error.'.$blocked) }}
        </div>
    @endif

    <div class="rounded-md border border-border-strong bg-surface-raised">
        <div
            x-data
            x-init="$el.scrollTop = $el.scrollHeight"
            x-on:assistant-answered.window="$nextTick(() => $el.scrollTop = $el.scrollHeight)"
            class="flex max-h-[60vh] min-h-48 flex-col gap-3 overflow-y-auto px-4 py-4"
            aria-live="polite"
        >
            @forelse ($messages as $index => $message)
                <div wire:key="message-{{ $index }}" @class(['max-w-[85%] rounded-md px-3 py-2 text-sm whitespace-pre-wrap break-words', 'self-end bg-accent-50 text-text-primary' => $message['role'] === 'user', 'self-start border border-border bg-surface text-text-primary' => $message['role'] !== 'user'])>
                    <span class="sr-only">{{ $message['role'] === 'user' ? __('admin.ai.you') : __('admin.ai.assistant') }}:</span>{{ $message['text'] }}
                </div>
            @empty
                <div class="m-auto max-w-md text-center text-sm text-text-secondary">
                    <p class="font-medium text-text-primary">{{ __('admin.ai.empty_title') }}</p>
                    <p class="mt-1">{{ __('admin.ai.empty_hint') }}</p>
                </div>
            @endforelse
            <div wire:loading.flex wire:target="ask" class="self-start rounded-md border border-border bg-surface px-3 py-2 text-sm text-text-secondary" role="status">{{ __('admin.ai.thinking') }}</div>
        </div>

        <form wire:submit="ask" class="border-t border-border px-4 py-3">
            <label for="field-question" class="sr-only">{{ __('admin.ai.question') }}</label>
            <textarea
                id="field-question"
                rows="3"
                wire:model="question"
                maxlength="{{ \App\Services\Content\AdminAssistant::QUESTION_CHARS }}"
                placeholder="{{ __('admin.ai.placeholder') }}"
                x-data
                x-on:keydown.enter="if (! $event.shiftKey) { $event.preventDefault(); $wire.ask() }"
                class="block w-full rounded-sm border border-border-strong bg-surface px-3 py-2 text-sm text-text-primary focus:border-accent-700 focus:outline-none"
            ></textarea>
            @error('question')
                <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
            @enderror
            @error('ai')
                <p class="mt-1 text-sm text-danger-600" role="alert">{{ $message }}</p>
            @enderror
            <div class="mt-2 flex flex-wrap items-center justify-between gap-2">
                <p class="text-xs text-text-muted">{{ __('admin.ai.privacy') }}</p>
                <x-button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="ask">{{ __('admin.ai.send') }}</x-button>
            </div>
        </form>
    </div>
</div>
