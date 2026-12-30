<?php

namespace App\Livewire\Admin\Banners;

use App\Livewire\Concerns\AuthorizesAdmin;
use App\Livewire\Concerns\FillsLanguagesWithAi;
use App\Models\Article;
use App\Models\Banner;
use App\Models\Category;
use App\Models\ContentTask;
use App\Models\Product;
use App\Rules\SafeLinkUrl;
use App\Services\Content\ContentWriter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Single component for both Create and Edit — every field below uses the
 * exact same wire:model binding regardless of whether $banner is null, so
 * there is no @if/@else swap between differently-bound form blocks at the
 * same DOM position (the failure mode that previously corrupted data in the
 * seller-registration wizard by leaving a stale Alpine binding on a reused
 * node). Nothing here needs a distinct wire:key for that reason.
 */
class Form extends Component
{
    use AuthorizesAdmin;
    use FillsLanguagesWithAi;

    /** Translatable plain-text fields the "fill other languages" AI button may fill. */
    public const AI_TEXT_FIELDS = ['title', 'headline', 'subline', 'cta'];

    protected function adminAccess(): ?string
    {
        return 'content.manage';
    }

    use WithFileUploads;

    /**
     * Provisional storefront placement slots — no buyer storefront exists
     * yet to confirm real placements against, so this is a small closed set
     * describing plausible "where on the buyer storefront this banner could
     * eventually go" locations (home hero carousel, a secondary strip
     * further down the homepage, the top of a category listing). Revisit
     * once the storefront layout is actually built.
     *
     * @var array<string, string>
     */
    public const PLACEMENTS = [
        'home_hero' => 'Home — Hero',
        'home_secondary' => 'Home — Secondary strip',
        'category_top' => 'Category — Top banner',
    ];

    public ?Banner $banner = null;

    /** @var array<string, string> */
    public array $title = [];

    public $imageUpload = null;

    public ?string $existingImagePath = null;

    public $mobileImageUpload = null;

    public ?string $existingMobileImagePath = null;

    public ?string $linkUrl = null;

    public string $placement = '';

    // Optional category targeting — only meaningful for `category_top`
    // placements, but always shown as an optional field rather than
    // conditionally hidden (a generic/sitewide banner is also valid for
    // category_top when null). Bound to the category's `id` (int), or null
    // for "no specific category".
    public ?int $categoryId = null;

    public int $sortOrder = 0;

    public bool $isActive = true;

    // Bound to <input type="datetime-local">, so kept as the plain
    // "Y-m-d\TH:i" string the input produces/expects rather than a Carbon
    // instance on the component itself.
    public ?string $startsAt = null;

    public ?string $endsAt = null;

    // ---- Drawn banner: the site draws it from these texts, no picture ----

    /** 'image' (uploaded picture) or 'design' (drawn from text). */
    public string $look = 'image';

    /** @var array<string, string> */
    public array $headline = [];

    /** @var array<string, string> */
    public array $subline = [];

    /** @var array<string, string> */
    public array $cta = [];

    public string $theme = 'plain';

    // ---- AI (Super Admin only): writes the drawn banner's texts ----

    public string $aiNote = '';

    /** '', 'category', 'product' or 'article'. */
    public string $aiSubject = '';

    public ?int $aiCategoryId = null;

    public string $aiProductSearch = '';

    public ?string $aiProductId = null;

    public ?int $aiArticleId = null;

    #[Locked]
    public ?int $aiTaskId = null;

    public function mount(?Banner $banner = null): void
    {
        $this->authorizeAdmin('content.manage');

        $this->banner = $banner;

        if ($this->banner) {
            $this->title = $this->fillLocales($this->banner->title);
            $this->existingImagePath = $this->banner->image_path;
            $this->existingMobileImagePath = $this->banner->mobile_image_path;
            $this->linkUrl = $this->banner->link_url;
            $this->placement = $this->banner->placement;
            $this->categoryId = $this->banner->category_id;
            $this->sortOrder = $this->banner->sort_order;
            $this->isActive = $this->banner->is_active;
            $this->startsAt = $this->banner->starts_at?->format('Y-m-d\TH:i');
            $this->endsAt = $this->banner->ends_at?->format('Y-m-d\TH:i');

            foreach (['headline', 'subline', 'cta'] as $field) {
                $this->{$field} = $this->fillLocales((array) ($this->banner->design[$field] ?? []));
            }
            $this->theme = $this->banner->designTheme();
            $this->look = $this->banner->isDesigned() ? 'design' : 'image';

            return;
        }

        $this->title = $this->headline = $this->subline = $this->cta = array_fill_keys(config('ribbon.locales'), '');
        $this->placement = array_key_first(self::PLACEMENTS);
        $this->sortOrder = (int) (Banner::max('sort_order') ?? -1) + 1;
        $this->isActive = true;
    }

    /**
     * @param  array<string, string>  $values
     * @return array<string, string>
     */
    protected function fillLocales(array $values): array
    {
        return collect(config('ribbon.locales'))
            ->mapWithKeys(fn (string $locale) => [$locale => $values[$locale] ?? ''])
            ->all();
    }

    #[Computed]
    public function incompleteLocales(): array
    {
        return collect(config('ribbon.locales'))
            ->filter(fn (string $locale) => blank($this->title[$locale] ?? null))
            ->values()
            ->all();
    }

    /**
     * Active categories for the optional targeting select — only
     * meaningfully relevant when `placement === 'category_top'`, but
     * offered regardless of placement (see the categoryId property's
     * docblock).
     */
    #[Computed]
    public function categories(): Collection
    {
        return Category::where('is_active', true)->orderBy('sort_order')->get();
    }

    /** Products for the AI subject picker: what buyers can see, by name. */
    #[Computed]
    public function aiProducts(): Collection
    {
        $search = trim($this->aiProductSearch);

        if (mb_strlen($search) < 2 || ! Gate::allows('super-admin')) {
            return collect();
        }

        return Product::query()->visibleOnStorefront()->where('name', 'like', "%{$search}%")->with('category')->orderBy('name')->limit(8)->get();
    }

    #[Computed]
    public function aiArticles(): Collection
    {
        return Article::whereNotNull('published_at')->where('published_at', '<=', now())->latest('published_at')->limit(50)->get();
    }

    #[Computed]
    public function aiTask(): ?ContentTask
    {
        return $this->aiTaskId ? ContentTask::where('kind', 'banner')->where('user_id', Auth::id())->find($this->aiTaskId) : null;
    }

    /**
     * Public facts about the chosen subject, and the storefront address the
     * banner should lead to. Nothing private: names, the category's
     * parameter values and an article's own summary.
     *
     * @return array{0: array<string, mixed>|null, 1: string|null}
     */
    private function aiSubjectMaterial(): array
    {
        $locale = config('ribbon.locales')[0];

        if ($this->aiSubject === 'category' && ($category = Category::where('is_active', true)->find($this->aiCategoryId))) {
            return [
                ['kind' => 'category', 'name' => $category->name, 'products_on_site' => Product::query()->visibleOnStorefront()->where('category_id', $category->id)->count()],
                '/catalog/'.($category->slug[$locale] ?? ''),
            ];
        }

        if ($this->aiSubject === 'product' && ($product = Product::query()->visibleOnStorefront()->with(['category', 'brand', 'parameterValues.categoryParameter', 'parameterValues.options.categoryParameterOption'])->find($this->aiProductId))) {
            $specs = [];

            foreach ($product->parameterValues as $value) {
                $text = $value->value_number !== null
                    ? ($value->value_number + 0).' '.$value->categoryParameter?->unit
                    : ($value->value_text ?: $value->options->map(fn ($option) => $option->categoryParameterOption?->value['en'])->filter()->implode(', '));

                if (filled($text) && $value->categoryParameter) {
                    $specs[$value->categoryParameter->name['en'] ?? ''] = trim((string) $text);
                }
            }

            return [
                ['kind' => 'product', 'name' => $product->name, 'category' => $product->category?->name, 'brand' => $product->brand?->name, 'specifications' => $specs],
                '/products/'.($product->slug[$locale] ?? ''),
            ];
        }

        if ($this->aiSubject === 'article' && ($article = $this->aiArticles->firstWhere('id', $this->aiArticleId))) {
            return [
                ['kind' => 'article', 'title' => $article->title, 'summary' => $article->excerpt],
                parse_url($article->publicUrl($locale), PHP_URL_PATH),
            ];
        }

        return [null, null];
    }

    /** Asks AI for the drawn banner's texts. Super Admin only; the answer arrives within a minute or two. */
    public function askAi(ContentWriter $writer): void
    {
        $this->authorizeSuperAdmin();

        $this->validate([
            'aiNote' => ['nullable', 'string', 'max:1000'],
            'aiSubject' => ['nullable', Rule::in(['', 'category', 'product', 'article'])],
        ], attributes: ['aiNote' => __('admin.banner_ai.note')]);

        [$subject, $link] = $this->aiSubjectMaterial();

        if (trim($this->aiNote) === '' && $subject === null) {
            $this->addError('aiNote', __('admin.banner_ai.need_input'));

            return;
        }

        try {
            $this->aiTaskId = $writer->queue('banner', Auth::user(), ['target' => 'banner', 'note' => trim($this->aiNote), 'subject' => $subject, 'link' => $link])->id;
        } catch (ValidationException $e) {
            $this->addError('aiNote', $e->validator->errors()->first());
        }
    }

    /**
     * Called while the page waits: when the texts are ready they fill the
     * form. Nothing is saved, and the banner is left switched off so it is
     * looked at before it goes live.
     */
    public function checkAi(): void
    {
        $this->authorizeSuperAdmin();

        $task = $this->aiTask;

        if (! $task || $task->status !== 'ready') {
            return;
        }

        $locales = config('ribbon.locales');

        foreach (['headline', 'subline', 'cta'] as $field) {
            $this->{$field} = $this->fillLocales(array_map(strval(...), (array) ($task->result[$field] ?? [])));
        }

        $this->theme = in_array($task->result['theme'] ?? null, Banner::THEMES, true) ? $task->result['theme'] : 'plain';
        $this->look = 'design';
        $this->isActive = false;

        // The banner's name in the admin list and for screen readers: the headline, unless one was typed.
        foreach ($locales as $locale) {
            if (blank($this->title[$locale] ?? null)) {
                $this->title[$locale] = $this->headline[$locale];
            }
        }

        if (blank($this->linkUrl) && filled($task->input['link'] ?? null)) {
            $this->linkUrl = $task->input['link'];
        }

        $this->aiTaskId = null;
        unset($this->aiTask);
        session()->flash('ai_status', __('admin.banner_ai.filled'));
    }

    public function removeImage(): void
    {
        $this->authorizeAdmin('content.manage');

        $this->imageUpload = null;
        $this->existingImagePath = null;
    }

    public function removeMobileImage(): void
    {
        $this->authorizeAdmin('content.manage');

        $this->mobileImageUpload = null;
        $this->existingMobileImagePath = null;
    }

    public function save(): void
    {
        $this->authorizeAdmin('content.manage');

        $locales = config('ribbon.locales');

        $designed = $this->look === 'design';

        $rules = [
            'look' => [Rule::in(['image', 'design'])],
            'theme' => [Rule::in(Banner::THEMES)],
            // A drawn banner has no picture; an uploaded one must have it.
            'imageUpload' => [$designed || $this->existingImagePath ? 'nullable' : 'required', 'image', 'max:4096'],
            'mobileImageUpload' => ['nullable', 'image', 'max:4096'],
            'linkUrl' => ['nullable', 'string', 'max:2048', new SafeLinkUrl],
            'placement' => ['required', Rule::in(array_keys(self::PLACEMENTS))],
            'categoryId' => ['nullable', 'integer', Rule::exists('categories', 'id')],
            'sortOrder' => ['required', 'integer', 'min:0'],
            'isActive' => ['boolean'],
            'startsAt' => ['nullable', 'date'],
            'endsAt' => ['nullable', 'date', 'after:startsAt'],
        ];

        foreach ($locales as $locale) {
            $rules["title.{$locale}"] = ['required', 'string', 'max:160'];

            if ($designed) {
                $rules["headline.{$locale}"] = ['required', 'string', 'max:'.Banner::DESIGN_LIMITS['headline']];
                $rules["subline.{$locale}"] = ['nullable', 'string', 'max:'.Banner::DESIGN_LIMITS['subline']];
                $rules["cta.{$locale}"] = ['nullable', 'string', 'max:'.Banner::DESIGN_LIMITS['cta']];
            }
        }

        // A drawn banner is named after its headline when no title was typed.
        if ($designed) {
            foreach ($locales as $locale) {
                if (blank($this->title[$locale] ?? null)) {
                    $this->title[$locale] = (string) ($this->headline[$locale] ?? '');
                }
            }
        }

        $this->validate($rules);

        // A banner needs *some* image once saved — either a freshly
        // uploaded one, or (on edit, when the admin didn't touch the image
        // field) the one it already had. If both are gone (existing image
        // was removed and nothing new was chosen) the `required`-when-empty
        // rule above already blocked the submit, so this is just wiring the
        // final value, not a second validation pass.
        $imagePath = $designed ? null : ($this->imageUpload
            ? $this->imageUpload->store('banners', 'public')
            : $this->existingImagePath);

        $mobileImagePath = $designed ? null : ($this->mobileImageUpload
            ? $this->mobileImageUpload->store('banners', 'public')
            : $this->existingMobileImagePath);

        $data = [
            'title' => $this->title,
            'image_path' => $imagePath,
            'mobile_image_path' => $mobileImagePath,
            'design' => $designed ? ['headline' => $this->headline, 'subline' => $this->subline, 'cta' => $this->cta, 'theme' => $this->theme] : null,
            'link_url' => $this->linkUrl,
            'placement' => $this->placement,
            'category_id' => $this->categoryId,
            'sort_order' => $this->sortOrder,
            'is_active' => $this->isActive,
            'starts_at' => $this->startsAt ? Carbon::parse($this->startsAt) : null,
            'ends_at' => $this->endsAt ? Carbon::parse($this->endsAt) : null,
        ];

        if ($this->banner) {
            $this->banner->update($data);
        } else {
            // created_by is nullable and there's no admin auth/session yet
            // to attribute this to (see layouts/admin.blade.php's "No admin
            // auth yet" note) — left null rather than fabricating a
            // placeholder admin, since nothing downstream requires it to be
            // non-null the way Seller::approve()/reject() do.
            Banner::create($data);
        }

        session()->flash('status', __('admin.ui.banner_saved'));

        $this->redirectRoute('admin.banners.index', navigate: true);
    }

    public function render()
    {
        return view('livewire.admin.banners.form', [
            'isSuper' => Gate::allows('super-admin'),
            'aiBlocked' => Gate::allows('super-admin') ? app(ContentWriter::class)->blockedBy() : null,
        ])->layout('layouts.admin', [
            'title' => $this->banner ? __('admin.ui.edit_banner') : __('admin.ui.new_banner'),
            'breadcrumb' => [
                ['label' => __('admin.ui.banners'), 'url' => route('admin.banners.index')],
                ['label' => $this->banner ? ($this->banner->title[app()->getLocale()] ?? __('admin.ui.edit')) : __('admin.ui.status_new')],
            ],
        ]);
    }
}
