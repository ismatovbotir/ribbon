@php($localeName = fn (array $names) => $names[app()->getLocale()] ?? $names[config('ribbon.locales')[0]] ?? '')
<div class="w-full" @if ($waiting) wire:poll.5s @endif>
    <x-page-header :title="__('admin.writer.title')" :subtitle="__('admin.writer.subtitle')" />

    @if (session('status'))
        <x-alert variant="success">{{ session('status') }}</x-alert>
    @endif
    @if ($blocked)
        <x-alert variant="warning">{{ __('admin.writer.error.'.$blocked) }}</x-alert>
    @endif
    @error('writer')
        <x-alert variant="warning">{{ $message }}</x-alert>
    @enderror

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <x-section :title="__('admin.writer.new_draft')">
            <form wire:submit="writeDraft" class="space-y-4" novalidate>
                <div class="grid grid-cols-2 gap-4">
                    <x-field :label="__('admin.ui.type')" for="writer-type" :error="$errors->first('type')">
                        <x-select id="writer-type" wire:model="type">
                            <option value="article">{{ __('admin.ui.article') }}</option>
                            <option value="news">{{ __('admin.ui.news') }}</option>
                        </x-select>
                    </x-field>
                    <x-field :label="__('admin.ui.language')" for="writer-draft-locale" :error="$errors->first('locale')">
                        <x-select id="writer-draft-locale" wire:model="locale">
                            @foreach (config('ribbon.locales') as $code)
                                <option value="{{ $code }}">{{ strtoupper($code) }}</option>
                            @endforeach
                        </x-select>
                    </x-field>
                </div>
                <x-field :label="__('admin.writer.topic')" for="writer-topic" :required="true" :error="$errors->first('topic')">
                    <x-input id="writer-topic" type="text" maxlength="200" wire:model="topic" :error="$errors->has('topic')" />
                </x-field>
                <x-field :label="__('admin.writer.notes')" for="writer-notes" :required="true" :hint="__('admin.writer.notes_hint')" :error="$errors->first('notes')">
                    <x-textarea id="writer-notes" rows="8" wire:model="notes" :error="$errors->has('notes')" />
                </x-field>
                <fieldset>
                    <legend class="mb-1 text-sm font-medium text-text-primary">{{ __('admin.ui.categories') }}</legend>
                    <div class="flex flex-wrap gap-x-5 gap-y-1">
                        @foreach ($categories as $category)
                            <label class="inline-flex min-h-9 items-center gap-2 text-sm text-text-primary">
                                <input type="checkbox" wire:model="categoryIds" value="{{ $category->id }}" class="size-4 accent-accent-700">
                                {{ $localeName($category->name) }}
                            </label>
                        @endforeach
                    </div>
                </fieldset>
                <x-button type="submit" variant="primary" :disabled="(bool) $blocked" wire:loading.attr="disabled" wire:target="writeDraft">{{ __('admin.writer.write_draft') }}</x-button>
            </form>
        </x-section>

        <div>
            <x-section :title="__('admin.writer.new_post')">
                <form wire:submit="writePost" class="space-y-4" novalidate>
                    <x-field :label="__('admin.ui.article')" for="writer-article" :required="true" :error="$errors->first('postArticleId')">
                        <x-select id="writer-article" wire:model="postArticleId" :error="$errors->has('postArticleId')">
                            <option value="">—</option>
                            @foreach ($articles as $article)
                                <option value="{{ $article->id }}">{{ $localeName($article->title) }}</option>
                            @endforeach
                        </x-select>
                    </x-field>
                    <x-field :label="__('admin.ui.language')" for="writer-post-locale">
                        <x-select id="writer-post-locale" wire:model="postLocale" class="max-w-28">
                            @foreach (config('ribbon.locales') as $code)
                                <option value="{{ $code }}">{{ strtoupper($code) }}</option>
                            @endforeach
                        </x-select>
                    </x-field>
                    <x-button type="submit" variant="primary" :disabled="(bool) $blocked" wire:loading.attr="disabled" wire:target="writePost">{{ __('admin.writer.write_post') }}</x-button>
                </form>
            </x-section>

            <x-section :title="__('admin.writer.usage')">
                <p class="text-sm text-text-primary">{{ __('admin.writer.spent') }} <span class="font-mono tabular-nums">${{ number_format($spent, 3) }} / ${{ number_format($limit, 0) }}</span></p>
                @if ($isSuper)
                    <form wire:submit="saveSettings" class="mt-4 space-y-4" novalidate>
                        <x-toggle wire:model="enabled" :label="__('admin.writer.switch')" />
                        <x-field :label="__('admin.writer.monthly_limit')" for="writer-limit" :hint="__('admin.writer.limit_hint')" :error="$errors->first('monthlyUsd')">
                            <x-input id="writer-limit" type="number" min="1" max="500" step="1" class="max-w-28 font-mono" wire:model="monthlyUsd" :error="$errors->has('monthlyUsd')" />
                        </x-field>
                        <x-button type="submit" variant="secondary" wire:loading.attr="disabled" wire:target="saveSettings">{{ __('admin.ui.save') }}</x-button>
                    </form>
                @endif
            </x-section>
        </div>
    </div>

    @if ($editingId)
        <x-section :title="__('admin.writer.post_text')">
            <x-field :label="__('admin.writer.post_text')" for="writer-post" :hint="__('admin.writer.post_hint')" :error="$errors->first('postText')">
                <x-textarea id="writer-post" rows="10" maxlength="3500" wire:model.live.debounce.500ms="postText" :error="$errors->has('postText')" />
            </x-field>
            <div class="mt-4 flex flex-wrap items-center gap-2">
                @if ($confirming)
                    <p class="w-full text-sm font-medium text-text-primary">{{ __('admin.writer.confirm_post', ['channel' => $channel]) }}</p>
                    <x-button type="button" variant="primary" wire:click="publishPost" wire:loading.attr="disabled" wire:target="publishPost">{{ __('admin.writer.confirm_yes') }}</x-button>
                @else
                    @if ($isSuper)
                        <x-button type="button" variant="primary" wire:click="askToPublish" wire:loading.attr="disabled" wire:target="askToPublish">{{ __('admin.writer.publish') }}</x-button>
                    @endif
                    <x-button type="button" variant="secondary" wire:click="savePost">{{ __('admin.ui.save') }}</x-button>
                @endif
                <x-button type="button" variant="ghost" wire:click="closePost">{{ __('admin.ui.cancel') }}</x-button>
            </div>
        </x-section>
    @endif

    <x-section :title="__('admin.writer.tasks')" :flush="true">
        <ul class="divide-y divide-border">
            @forelse ($tasks as $task)
                <li wire:key="task-{{ $task->id }}" class="flex flex-wrap items-center gap-x-4 gap-y-2 px-5 py-3 text-sm">
                    <div class="min-w-0 flex-1 basis-64">
                        <p class="truncate font-medium text-text-primary">{{ $task->article ? $localeName($task->article->title) : ($task->input['topic'] ?? $task->input['fields']['title'] ?? '—') }}</p>
                        <p class="text-xs text-text-muted">{{ __('admin.writer.kind.'.$task->kind) }} · {{ $task->user?->name ?? '—' }} · {{ $task->created_at->format('d.m.Y H:i') }} · <span class="font-mono">${{ number_format($task->cost_micros / 1000000, 4) }}</span></p>
                        @if ($task->status === 'failed')
                            <p class="mt-1 text-xs text-danger-700">{{ __('admin.writer.error.'.$task->error) }}</p>
                        @elseif ($task->kind === 'telegram' && ($task->result['numbers'] ?? []))
                            <p class="mt-1 text-xs text-warning-700">{{ __('admin.writer.numbers') }} {{ implode(', ', $task->result['numbers']) }}</p>
                        @endif
                    </div>
                    <x-badge :variant="$task->published_at ? 'success' : ['ready' => 'success', 'failed' => 'danger'][$task->status] ?? 'info'" :dot="true">{{ $task->published_at ? __('admin.writer.status.posted') : __('admin.writer.status.'.$task->status) }}</x-badge>
                    @if ($task->status === 'failed')
                        <x-button type="button" size="sm" variant="secondary" wire:click="retry({{ $task->id }})">{{ __('admin.writer.retry') }}</x-button>
                    @elseif ($task->status === 'ready' && $task->kind !== 'telegram')
                        <x-button tag="a" size="sm" variant="secondary" href="{{ $task->article_id ? route('admin.articles.edit', [$task->article_id, 'task' => $task->id]) : route('admin.articles.create', ['task' => $task->id]) }}">{{ __('admin.writer.open') }}</x-button>
                    @elseif ($task->status === 'ready' && ! $task->published_at)
                        <x-button type="button" size="sm" variant="secondary" wire:click="editPost({{ $task->id }})">{{ __('admin.writer.open') }}</x-button>
                    @endif
                </li>
            @empty
                <li class="px-5 py-6 text-sm text-text-muted">{{ __('admin.writer.empty') }}</li>
            @endforelse
        </ul>
    </x-section>
</div>
