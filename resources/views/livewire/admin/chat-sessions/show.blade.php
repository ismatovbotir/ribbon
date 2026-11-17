{{-- Transcript of one registered chat session. Buyer PII: Super Admin only, enforced by the component. --}}
<div class="mx-auto w-full max-w-3xl">
    <x-page-header :title="trim($session->first_name.' '.$session->surname)" :subtitle="__('admin.chat_sessions.pii_note')">
        <x-slot:actions>
            <x-button tag="a" href="{{ route('admin.chat-sessions.index') }}" wire:navigate variant="ghost">{{ __('admin.chat_sessions.back') }}</x-button>
        </x-slot:actions>
    </x-page-header>

    <section aria-labelledby="cs-details" class="mb-6 rounded-md border border-border-strong bg-surface-raised">
        <div class="border-b border-border bg-surface-subtle px-5 py-3">
            <h2 id="cs-details" class="text-lg font-semibold text-text-primary">{{ __('admin.chat_sessions.details') }}</h2>
        </div>
        <dl class="grid gap-x-10 gap-y-3 px-5 py-4 text-sm sm:grid-cols-2">
            <div><dt class="text-xs text-text-muted">{{ __('admin.chat_sessions.col_phone') }}</dt><dd class="font-mono tabular-nums"><a href="tel:{{ preg_replace('/[^\d+]/', '', $session->phone) }}" class="text-accent-700 hover:underline">{{ $session->phone }}</a></dd></div>
            <div><dt class="text-xs text-text-muted">{{ __('admin.chat_sessions.col_channel') }}</dt><dd>{{ __('admin.chat_sessions.channel_'.$session->channel) }} <span class="font-mono text-xs text-text-secondary uppercase">{{ $session->locale }}</span></dd></div>
            <div><dt class="text-xs text-text-muted">{{ __('admin.chat_sessions.col_started') }}</dt><dd class="tabular-nums">{{ $session->created_at?->translatedFormat('M j, Y H:i') }}</dd></div>
            <div><dt class="text-xs text-text-muted">{{ __('admin.chat_sessions.col_last') }}</dt><dd class="tabular-nums">{{ $session->last_message_at?->translatedFormat('M j, Y H:i') ?? '—' }}</dd></div>
            <div><dt class="text-xs text-text-muted">{{ __('admin.chat_sessions.col_messages') }} / {{ __('admin.chat_sessions.ai_turns') }}</dt><dd class="font-mono tabular-nums">{{ $session->messages_count }} / {{ $session->ai_turns }}</dd></div>
            <div><dt class="text-xs text-text-muted">{{ __('admin.chat_sessions.col_page') }}</dt><dd class="font-mono text-xs break-all">{{ $session->page ?: '—' }}</dd></div>
            @php
                $utm = collect($session->utm ?? [])->filter(fn ($v) => is_scalar($v) && $v !== '')->map(fn ($v, $k) => $k.'='.$v)->implode(', ');
            @endphp
            @if ($utm !== '' || $session->referrer)
                <div class="sm:col-span-2"><dt class="text-xs text-text-muted">{{ __('admin.chat_sessions.source') }}</dt><dd class="text-xs break-all text-text-secondary">{{ trim($utm.' '.$session->referrer) }}</dd></div>
            @endif
        </dl>
    </section>

    @php
        $profile = collect(is_array($session->profile ?? null) ? $session->profile : [])->filter(fn ($v) => is_scalar($v) && trim((string) $v) !== '');
        $pendingOptions = collect(is_array($session->pending ?? null) ? ($session->pending['options'] ?? (array_is_list($session->pending) ? $session->pending : [])) : [])->filter('is_string')->values();
        $lastAiId = $messages->where('from', 'ai')->last()?->id;
    @endphp

    <section aria-labelledby="cs-profile" class="mb-6 rounded-md border border-border-strong bg-surface-raised">
        <div class="border-b border-border bg-surface-subtle px-5 py-3">
            <h2 id="cs-profile" class="text-lg font-semibold text-text-primary">{{ __('admin.chat_sessions.profile_title') }}</h2>
        </div>
        @if ($profile->isEmpty())
            <p class="px-5 py-4 text-sm text-text-muted">{{ __('admin.chat_sessions.profile_empty') }}</p>
        @else
            <dl class="grid gap-x-10 gap-y-3 px-5 py-4 text-sm sm:grid-cols-2">
                @foreach ($profile as $key => $value)
                    <div>
                        <dt class="text-xs text-text-muted">{{ \Illuminate\Support\Facades\Lang::has('admin.chat_sessions.profile_'.$key) ? __('admin.chat_sessions.profile_'.$key) : \Illuminate\Support\Str::headline((string) $key) }}</dt>
                        <dd class="break-words">{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>
        @endif
    </section>

    <section aria-labelledby="cs-transcript" class="rounded-md border border-border-strong bg-surface-raised">
        <div class="border-b border-border bg-surface-subtle px-5 py-3">
            <h2 id="cs-transcript" class="text-lg font-semibold text-text-primary">{{ __('admin.chat_sessions.transcript') }}</h2>
        </div>
        <ol class="flex flex-col gap-3 p-4">
            @forelse ($messages as $message)
                <li wire:key="csm-{{ $message->id }}" class="{{ $message->from === 'user' ? 'ml-auto' : '' }} max-w-[85%]">
                    @if ($message->from === 'user')
                        <div class="rounded-md bg-accent-700 px-3 py-2 text-sm whitespace-pre-line text-white">{{ $message->text }}</div>
                    @else
                        <div class="rounded-md border border-border bg-surface px-3 py-2 text-sm whitespace-pre-line text-text-primary">
                            @if ($message->from === 'ai')<x-icon name="chat" class="mr-1 inline size-4 align-text-bottom text-accent-700" />@endif{{ $message->text }}
                        </div>
                        @if ($message->id === $lastAiId && $pendingOptions->isNotEmpty())
                            <p class="mt-1 flex flex-wrap items-center gap-1 text-xs text-text-secondary">
                                <span>{{ __('admin.chat_sessions.options') }}:</span>
                                @foreach ($pendingOptions as $option)
                                    <span class="rounded-full border border-border bg-surface px-2 py-0.5">{{ $option }}</span>
                                @endforeach
                            </p>
                        @endif
                    @endif
                    <p class="mt-1 font-mono text-[11px] text-text-muted {{ $message->from === 'user' ? 'text-right' : '' }}">
                        {{ __('admin.chat_sessions.from_'.$message->from) }}
                        · {{ $message->created_at?->translatedFormat('M j, H:i') }}
                        @if ($message->matched_by) · {{ $message->matched_by }} @endif
                    </p>
                </li>
            @empty
                <li class="text-sm text-text-muted">{{ __('admin.chat_sessions.no_messages') }}</li>
            @endforelse
        </ol>
    </section>
</div>
