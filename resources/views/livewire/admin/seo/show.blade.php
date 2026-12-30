{{-- Sitewide SEO defaults: see Livewire\Admin\Seo\Show's docblock. --}}
<div class="w-full">
    <x-page-header title="SEO" :subtitle="__('admin.seo.subtitle')">
        <x-slot:actions>
            <x-button variant="primary" wire:click="save" wire:loading.attr="disabled" wire:target="save, ogImageUpload">
                {{ __('admin.seo.save') }}
            </x-button>
        </x-slot:actions>
    </x-page-header>

    @if (session('status'))
        <div class="mb-6 rounded-md border border-success-200 bg-success-50 p-3 text-sm text-success-700">
            {{ session('status') }}
        </div>
    @endif

    <div class="grid grid-cols-1 gap-6 xl:grid-cols-2">
        {{-- Default descriptions --}}
        <div class="xl:col-span-2 rounded-md border border-border-strong bg-surface-raised">
            <div class="border-b border-border bg-surface-subtle px-5 py-3">
                <h2 class="text-lg font-semibold text-text-primary">{{ __('admin.ui.default_meta_description') }}</h2>
            </div>
            <div class="px-5 py-5">
                <div class="grid grid-cols-1 gap-5 lg:grid-cols-3">
                    @foreach (config('ribbon.locales') as $locale)
                        <x-field :label="strtoupper($locale)" for="field-description-{{ $locale }}" :error="$errors->first('descriptions.'.$locale)">
                            <x-textarea id="field-description-{{ $locale }}" lang="{{ $locale }}" rows="4" maxlength="300" wire:model="descriptions.{{ $locale }}" :error="$errors->has('descriptions.'.$locale)" />
                        </x-field>
                    @endforeach
                </div>
                <p class="mt-3 text-xs text-text-muted">{{ __('admin.seo.description_hint') }}</p>
                @if ($fallbackDescription)
                    <p class="mt-1 text-xs text-text-muted">{{ __('admin.seo.description_fallback', ['text' => $fallbackDescription]) }}</p>
                @endif
            </div>
        </div>

        {{-- Share image --}}
        <div class="rounded-md border border-border-strong bg-surface-raised">
            <div class="border-b border-border bg-surface-subtle px-5 py-3">
                <h2 class="text-lg font-semibold text-text-primary"><label for="field-ogImageUpload">{{ __('admin.ui.default_share_image') }}</label></h2>
            </div>
            <div class="px-5 py-5">
                @if ($ogImageUpload)
                    <img src="{{ $ogImageUpload->temporaryUrl() }}" alt="{{ __('admin.ui.new_default_share_image_preview') }}" class="mb-2 h-40 w-full max-w-md rounded-sm border border-border object-cover">
                @elseif ($existingOgImagePath)
                    <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($existingOgImagePath) }}" alt="{{ __('admin.ui.current_default_share_image') }}" class="mb-2 h-40 w-full max-w-md rounded-sm border border-border object-cover">
                @endif

                <input id="field-ogImageUpload" type="file" wire:model="ogImageUpload" accept="image/jpeg,image/png,image/webp" class="block w-full max-w-md text-sm text-text-secondary file:mr-3 file:rounded-sm file:border file:border-border-strong file:bg-surface file:px-3 file:py-1.5 file:text-sm file:font-medium file:text-text-primary hover:file:bg-surface-hover">

                <div wire:loading wire:target="ogImageUpload" class="mt-1 text-xs text-text-muted">{{ __('admin.ui.uploading') }}</div>

                @error('ogImageUpload')
                    <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
                @enderror
                <p class="mt-1 text-xs text-text-muted">{{ __('admin.ui.used_for_social_share_previews_open_graph_twitter_when_a_pag') }}</p>

                @if ($existingOgImagePath || $ogImageUpload)
                    <button type="button" wire:click="removeOgImage" class="mt-1 text-xs text-danger-600 hover:underline">{{ __('admin.ui.remove_image') }}</button>
                @endif
            </div>
        </div>

        {{-- Google / Yandex, read-only --}}
        <div class="rounded-md border border-border-strong bg-surface-raised">
            <div class="border-b border-border bg-surface-subtle px-5 py-3">
                <h2 class="text-lg font-semibold text-text-primary">{{ __('admin.seo.tools') }}</h2>
            </div>
            <dl class="divide-y divide-border px-5">
                @foreach ($tools as $tool)
                    <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 py-3">
                        <dt>
                            <span class="block text-sm font-medium text-text-primary">{{ $tool['label'] }}</span>
                            <span class="font-mono text-xs text-text-muted">{{ $tool['key'] }}</span>
                        </dt>
                        <dd class="min-w-0">
                            @if ($tool['value'])
                                <span class="font-mono text-xs break-all text-text-primary">{{ $tool['value'] }}</span>
                            @else
                                <x-badge>{{ __('admin.seo.not_set') }}</x-badge>
                            @endif
                        </dd>
                    </div>
                @endforeach
            </dl>
            <p class="border-t border-border px-5 py-3 text-xs text-text-muted">{{ __('admin.seo.tools_hint') }}</p>
        </div>

        {{-- Sitemap --}}
        <div class="xl:col-span-2 rounded-md border border-border-strong bg-surface-raised">
            <div class="border-b border-border bg-surface-subtle px-5 py-3">
                <h2 class="text-lg font-semibold text-text-primary">{{ __('admin.ui.sitemap') }}</h2>
            </div>
            <div class="flex flex-wrap items-center justify-between gap-4 px-5 py-5">
                <div>
                    <p class="text-sm text-text-primary">
                        @if ($sitemapGeneratedAt)
                            {{ __('admin.ui.last_generated', ['when' => $sitemapGeneratedAt->diffForHumans()]) }}
                        @else
                            {{ __('admin.ui.never_generated') }}
                        @endif
                    </p>
                    @if ($sitemapGeneratedAt)
                        <a href="{{ route('sitemap.xml') }}" target="_blank" rel="noopener" class="mt-1 inline-block text-xs text-accent-600 hover:underline">{{ __('admin.ui.view_live_sitemap_xml') }}</a>
                    @endif
                </div>
                <x-button type="button" variant="primary" wire:click="regenerateSitemap" wire:loading.attr="disabled" wire:target="regenerateSitemap" class="shrink-0">
                    <span wire:loading.remove wire:target="regenerateSitemap">{{ __('admin.ui.regenerate_now') }}</span>
                    <span wire:loading wire:target="regenerateSitemap">{{ __('admin.ui.regenerating') }}</span>
                </x-button>
            </div>
        </div>

        {{-- AI bots: what they may read and what they did read. --}}
        <div class="rounded-md border border-border-strong bg-surface-raised">
            <div class="border-b border-border bg-surface-subtle px-5 py-3">
                <h2 class="text-lg font-semibold text-text-primary">{{ __('admin.aibots.title') }}</h2>
            </div>
            <div class="px-5 py-5">
                <p class="text-sm text-text-secondary">{{ __('admin.aibots.intro') }}</p>
                <p class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs">
                    <a href="{{ route('robots.txt') }}" target="_blank" rel="noopener" class="text-accent-600 hover:underline">robots.txt</a>
                    <a href="{{ route('llms.txt') }}" target="_blank" rel="noopener" class="text-accent-600 hover:underline">llms.txt</a>
                </p>

                @if ($botRows->isEmpty())
                    <p class="mt-4 text-sm text-text-muted">{{ __('admin.aibots.empty') }}</p>
                @else
                    <div class="mt-4 overflow-x-auto">
                        <table class="w-full min-w-[36rem] text-left text-sm">
                            <caption class="sr-only">{{ __('admin.aibots.title') }}</caption>
                            <thead class="border-b border-border text-xs text-text-secondary">
                                <tr>
                                    <th scope="col" class="py-2 pr-4 font-medium">{{ __('admin.aibots.bot') }}</th>
                                    <th scope="col" class="py-2 pr-4 font-medium">{{ __('admin.aibots.purpose') }}</th>
                                    <th scope="col" class="py-2 pr-4 text-right font-medium">{{ __('admin.aibots.hits') }}</th>
                                    <th scope="col" class="py-2 pr-4 text-right font-medium">{{ __('admin.aibots.pages') }}</th>
                                    <th scope="col" class="py-2 font-medium">{{ __('admin.aibots.last') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border">
                                @foreach ($botRows as $row)
                                    <tr>
                                        <td class="py-2 pr-4"><span class="font-mono text-text-primary">{{ $row['bot'] }}</span> <span class="text-text-secondary">{{ $row['owner'] }}</span></td>
                                        <td class="py-2 pr-4 text-text-secondary">{{ __('admin.aibots.purpose_'.$row['purpose']) }}</td>
                                        <td class="py-2 pr-4 text-right font-mono tabular-nums">{{ $row['hits'] }}</td>
                                        <td class="py-2 pr-4 text-right font-mono tabular-nums">{{ $row['pages'] }}</td>
                                        <td class="py-2 text-text-secondary">{{ \Illuminate\Support\Carbon::parse($row['last_at'])->diffForHumans() }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    @if ($botPages->isNotEmpty())
                        <h3 class="mt-5 text-sm font-semibold text-text-primary">{{ __('admin.aibots.top_pages') }}</h3>
                        <ol class="mt-2 space-y-1 text-sm">
                            @foreach ($botPages as $page)
                                <li class="flex items-baseline justify-between gap-4">
                                    <span class="min-w-0 truncate font-mono text-text-primary">{{ $page->path }}</span>
                                    <span class="shrink-0 font-mono text-text-secondary tabular-nums">{{ $page->hits }}</span>
                                </li>
                            @endforeach
                        </ol>
                    @endif
                @endif
            </div>
        </div>
    </div>
</div>
