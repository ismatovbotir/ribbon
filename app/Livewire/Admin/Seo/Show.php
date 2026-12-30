<?php

namespace App\Livewire\Admin\Seo;

use App\Livewire\Concerns\AuthorizesAdmin;
use App\Models\Setting;
use App\Services\SitemapGeneratorService;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Sitewide SEO defaults, stored on the one Setting row, plus the sitemap and
 * a read-only view of the Google/Yandex IDs, which are set in .env
 * (config('ribbon.seo')). Super Admin only.
 */
class Show extends Component
{
    use AuthorizesAdmin, WithFileUploads;

    /** @var array<string, string> Default meta description, keyed by locale. */
    public array $descriptions = [];

    public $ogImageUpload = null;

    #[Locked]
    public ?string $existingOgImagePath = null;

    protected function adminAccess(): ?string
    {
        return 'super-admin';
    }

    public function mount(): void
    {
        $this->authorizeSuperAdmin();

        $this->fillForm(Setting::current());
    }

    private function fillForm(Setting $setting): void
    {
        foreach (config('ribbon.locales') as $locale) {
            $this->descriptions[$locale] = $setting->seo_descriptions[$locale] ?? '';
        }

        $this->ogImageUpload = null;
        $this->existingOgImagePath = $setting->default_og_image_path;
    }

    public function removeOgImage(): void
    {
        $this->authorizeSuperAdmin();

        $this->ogImageUpload = null;
        $this->existingOgImagePath = null;
    }

    public function regenerateSitemap(SitemapGeneratorService $sitemap): void
    {
        $this->authorizeSuperAdmin();

        $urlCount = $sitemap->generateAndStore();

        session()->flash('status', __('admin.seo.sitemap_done', ['count' => $urlCount]));
    }

    public function save(): void
    {
        $this->authorizeSuperAdmin();

        $locales = config('ribbon.locales');

        $rules = ['ogImageUpload' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096']];
        $names = ['ogImageUpload' => __('admin.ui.default_share_image')];

        foreach ($locales as $locale) {
            $rules["descriptions.{$locale}"] = ['nullable', 'string', 'max:300'];
            $names["descriptions.{$locale}"] = __('admin.ui.default_meta_description').' ('.strtoupper($locale).')';
        }

        $this->validate($rules, [], $names);

        $descriptions = collect($locales)
            ->mapWithKeys(fn (string $locale) => [$locale => trim($this->descriptions[$locale] ?? '')])
            ->filter()
            ->all();

        $setting = Setting::current();
        $setting->update([
            'seo_descriptions' => $descriptions ?: null,
            'default_og_image_path' => $this->ogImageUpload
                ? $this->ogImageUpload->store('settings', 'public')
                : $this->existingOgImagePath,
        ]);

        $this->fillForm($setting);

        session()->flash('status', __('admin.seo.saved'));
    }

    public function render()
    {
        $setting = Setting::current();

        return view('livewire.admin.seo.show', [
            'fallbackDescription' => $setting->default_meta_description,
            'sitemapGeneratedAt' => $setting->sitemap_generated_at,
            'tools' => [
                ['label' => 'Google Analytics', 'key' => 'GOOGLE_ANALYTICS_ID', 'value' => config('ribbon.seo.google_analytics_id')],
                ['label' => 'Yandex Metrica', 'key' => 'YANDEX_METRICA_ID', 'value' => config('ribbon.seo.yandex_metrica_id')],
                ['label' => 'Google Search Console', 'key' => 'GOOGLE_SITE_VERIFICATION', 'value' => config('ribbon.seo.google_site_verification')],
                ['label' => 'Yandex Webmaster', 'key' => 'YANDEX_SITE_VERIFICATION', 'value' => config('ribbon.seo.yandex_site_verification')],
            ],
        ])->layout('layouts.admin', [
            'title' => 'SEO',
            'breadcrumb' => [['label' => 'SEO']],
        ]);
    }
}
