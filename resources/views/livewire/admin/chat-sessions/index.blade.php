{{-- Buyer PII (names, phones): Super Admin only, enforced by the component. Admin panel: straight, violet. --}}
<div>
    <x-page-header :title="__('admin.chat_sessions.title')" :subtitle="__('admin.chat_sessions.subtitle')" />

    <div class="mb-4">
        <label for="cs-search" class="mb-1 block text-xs font-medium text-text-secondary">{{ __('admin.chat_sessions.search') }}</label>
        <x-input id="cs-search" type="search" wire:model.live.debounce.400ms="search" autocomplete="off" class="max-w-sm" />
    </div>

    <div class="overflow-hidden rounded-md border border-border-strong bg-surface-raised">
        <div class="relative overflow-x-auto">
            <table class="w-full min-w-[960px] border-collapse">
                <thead class="bg-surface-subtle">
                    <tr class="border-b border-border text-left text-xs font-medium text-text-muted uppercase">
                        <th class="px-4 py-2.5">{{ __('admin.chat_sessions.col_name') }}</th>
                        <th class="px-4 py-2.5">{{ __('admin.chat_sessions.col_surname') }}</th>
                        <th class="px-4 py-2.5">{{ __('admin.chat_sessions.col_phone') }}</th>
                        <th class="px-4 py-2.5">{{ __('admin.chat_sessions.col_channel') }}</th>
                        <th class="px-4 py-2.5">{{ __('admin.chat_sessions.col_locale') }}</th>
                        <th class="px-4 py-2.5">{{ __('admin.chat_sessions.col_started') }}</th>
                        <th class="px-4 py-2.5">{{ __('admin.chat_sessions.col_last') }}</th>
                        <th class="px-4 py-2.5 text-right">{{ __('admin.chat_sessions.col_messages') }}</th>
                        <th class="px-4 py-2.5">{{ __('admin.chat_sessions.col_page') }}</th>
                        <th class="px-4 py-2.5"><span class="sr-only">{{ __('admin.ui.actions') }}</span></th>
                    </tr>
                </thead>
                <tbody wire:loading.class="opacity-50" wire:target="search" class="divide-y divide-border">
                    @forelse ($sessions as $session)
                        <tr wire:key="cs-{{ $session->id }}" class="text-sm text-text-primary hover:bg-surface-hover">
                            <td class="px-4 py-3 font-medium">
                                <a href="{{ route('admin.chat-sessions.show', $session) }}" wire:navigate class="hover:text-accent-700 hover:underline">{{ $session->first_name }}</a>
                            </td>
                            <td class="px-4 py-3">{{ $session->surname }}</td>
                            <td class="px-4 py-3 font-mono text-xs whitespace-nowrap tabular-nums">{{ $session->phone }}</td>
                            <td class="px-4 py-3"><x-badge :variant="$session->channel === 'telegram' ? 'info' : 'muted'">{{ __('admin.chat_sessions.channel_'.$session->channel) }}</x-badge></td>
                            <td class="px-4 py-3 font-mono text-xs text-text-secondary uppercase">{{ $session->locale }}</td>
                            <td class="px-4 py-3 text-xs whitespace-nowrap text-text-secondary tabular-nums">{{ $session->created_at?->translatedFormat('M j, Y H:i') }}</td>
                            <td class="px-4 py-3 text-xs whitespace-nowrap text-text-secondary tabular-nums">{{ $session->last_message_at?->translatedFormat('M j, Y H:i') ?? '—' }}</td>
                            <td class="px-4 py-3 text-right font-mono text-xs tabular-nums">{{ $session->messages_count }}</td>
                            <td class="max-w-48 truncate px-4 py-3 font-mono text-xs text-text-secondary" title="{{ $session->page }}">{{ $session->page ?: '—' }}</td>
                            <td class="px-4 py-3 text-right">
                                <x-button tag="a" href="{{ route('admin.chat-sessions.show', $session) }}" wire:navigate variant="secondary" size="sm">{{ __('admin.chat_sessions.view') }}</x-button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="px-4 py-16 text-center">
                                <p class="text-sm font-medium text-text-primary">{{ trim($search) !== '' ? __('admin.chat_sessions.empty_search') : __('admin.chat_sessions.empty') }}</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($sessions->hasPages())
            <div class="border-t border-border px-4 py-3">
                {{ $sessions->links() }}
            </div>
        @endif
    </div>
</div>
