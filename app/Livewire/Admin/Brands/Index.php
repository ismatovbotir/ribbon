<?php

namespace App\Livewire\Admin\Brands;

use App\Livewire\Concerns\AuthorizesAdmin;
use App\Models\Brand;
use App\Models\Category;
use App\Models\ContentTask;
use App\Services\Content\ContentWriter;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

/**
 * The brand list; adding and editing happen in one modal on it, including the
 * public page fields. Everything needs `catalog.manage`; the AI draft also
 * needs `content.manage`, like the article writer. A draft only fills the
 * modal: nothing is stored until Save.
 */
class Index extends Component
{
    use AuthorizesAdmin;

    protected function adminAccess(): ?string
    {
        return 'catalog.manage';
    }

    use WithFileUploads, WithPagination;

    #[Url(history: true)]
    public string $search = '';

    #[Url(history: true)]
    public string $sortField = 'name';

    #[Url(history: true)]
    public string $sortDirection = 'asc';

    // ---- Add / edit modal ----

    public bool $showForm = false;

    /** Null while a new brand is being added. */
    #[Locked]
    public ?int $editingBrandId = null;

    public string $name = '';

    /** Categories the brand is offered in (none = offered nowhere). */
    public array $categoryIds = [];

    /** Off: not offered for new products, no public page. */
    public bool $isActive = true;

    /**
     * Staged logo: jpg/png only, max 1MB. Stored under the shared `logos/`
     * folder on the `public` disk (also used by Seller.logo_path; store()
     * makes collision-proof hashed names).
     */
    public $logoUpload = null;

    #[Locked]
    public ?string $existingLogoPath = null;

    public string $website = '';

    /** @var array<string, string> */
    public array $description = [];

    #[Locked]
    public ?int $aiTaskId = null;

    /** The AI draft is in the fields and not saved yet. */
    #[Locked]
    public bool $aiFilled = false;

    // ---- Delete confirmation modal ----

    public bool $showDeleteConfirm = false;

    #[Locked]
    public ?int $deletingBrandId = null;

    /**
     * Columns a staff member is allowed to sort this table by.
     */
    protected array $sortable = ['name', 'created_at'];

    public function sortBy(string $field): void
    {
        $this->authorizeAdmin('catalog.manage');

        if (! in_array($field, $this->sortable, true)) {
            return;
        }

        if ($this->sortField === $field) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortField = $field;
            $this->sortDirection = 'asc';
        }

        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->authorizeAdmin('catalog.manage');

        $this->resetPage();
    }

    // ------------------------------------------------------------------
    // Add / edit
    // ------------------------------------------------------------------

    public function openCreate(): void
    {
        $this->authorizeAdmin('catalog.manage');

        $this->resetForm();
        $this->showForm = true;
    }

    public function startEdit(int $brandId): void
    {
        $this->authorizeAdmin('catalog.manage');

        $brand = Brand::findOrFail($brandId);

        $this->resetForm();
        $this->editingBrandId = $brand->id;
        $this->name = $brand->name;
        // A company's own brand is ticked for every category, always.
        $this->categoryIds = ($brand->seller_id ? Category::query() : $brand->categories())->pluck('categories.id')->map(fn ($id) => (string) $id)->all();
        $this->existingLogoPath = $brand->logo_path;
        $this->isActive = (bool) $brand->is_active;
        $this->website = (string) $brand->website;

        foreach (config('ribbon.locales') as $locale) {
            $this->description[$locale] = $brand->description[$locale] ?? '';
        }

        // Reopened while AI is still writing: keep waiting for that draft.
        $this->aiTaskId = ContentTask::where('kind', 'brand')
            ->where('user_id', Auth::id())
            ->where('input->brand_id', $brand->id)
            ->whereIn('status', ['queued', 'running'])
            ->latest('id')
            ->value('id');

        $this->showForm = true;
    }

    public function closeForm(): void
    {
        $this->authorizeAdmin('catalog.manage');

        $this->resetForm();
    }

    /** Drops a staged upload and the stored logo; applied on Save. */
    public function removeLogo(): void
    {
        $this->authorizeAdmin('catalog.manage');

        $this->logoUpload = null;
        $this->existingLogoPath = null;
    }

    public function saveBrand(): void
    {
        $this->authorizeAdmin('catalog.manage');

        if (! $this->showForm) {
            return;
        }

        $brand = $this->editingBrandId ? Brand::findOrFail($this->editingBrandId) : new Brand;

        // A company's own brand: its name and logo come from the company and it is ticked for
        // every category, so only the Super Admin changes one thing, whether it is active.
        if ($brand->seller_id) {
            $this->authorizeSuperAdmin();
            $brand->update(['is_active' => $this->isActive]);
            $this->resetForm();
            session()->flash('status', __('admin.brand_page.saved'));

            return;
        }

        // A company's own brand and "No Brand" never get a public page.
        $hasPageFields = $brand->exists ? $brand->canHavePage() : true;

        if ($hasPageFields) {
            $this->cleanPageFields();
        }

        $this->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('brands', 'name')->ignore($brand->id)],
            'logoUpload' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:1024'],
            'categoryIds' => ['array'],
            'categoryIds.*' => ['integer', 'exists:categories,id'],
        ] + ($hasPageFields ? Brand::pageRules() : []), attributes: $this->pageAttributeNames());

        $brand->fill([
            'name' => $this->name,
            'logo_path' => $this->logoUpload ? $this->logoUpload->store('logos', 'public') : $this->existingLogoPath,
            // "No Brand" is always on.
            'is_active' => $this->name === Brand::NO_BRAND ? true : $this->isActive,
        ]);

        if ($hasPageFields) {
            $brand->fill(['website' => $this->website ?: null, 'description' => $this->description]);
        }

        $created = ! $brand->exists;
        $brand->save();

        // "No Brand" fits every category, always.
        $brand->categories()->sync(match (true) {
            $brand->name === Brand::NO_BRAND => [],
            (bool) $brand->seller_id => Category::query()->pluck('id')->all(),
            default => $this->categoryIds,
        });

        $this->resetForm();

        if ($created) {
            $this->resetPage();
        }

        session()->flash('status', __($created ? 'admin.ui.brand_created' : 'admin.brand_page.saved'));
    }

    private function resetForm(): void
    {
        $this->reset('showForm', 'editingBrandId', 'name', 'categoryIds', 'isActive', 'logoUpload', 'existingLogoPath', 'website', 'aiTaskId', 'aiFilled');
        $this->description = array_fill_keys(config('ribbon.locales'), '');
        $this->resetErrorBag();
        $this->resetValidation();
    }

    /** Validated as it will be stored: without tags and stray blank lines. */
    private function cleanPageFields(): void
    {
        $this->website = trim($this->website);
        $this->description = array_map(
            fn ($text) => Brand::cleanText(is_string($text) ? $text : ''),
            array_replace(array_fill_keys(config('ribbon.locales'), ''), array_intersect_key($this->description, array_flip(config('ribbon.locales')))),
        );
    }

    /** @return array<string, string> */
    private function pageAttributeNames(): array
    {
        $names = ['website' => __('admin.brand_page.website')];

        foreach (config('ribbon.locales') as $locale) {
            $names["description.{$locale}"] = __('admin.brand_page.description').' ('.strtoupper($locale).')';
        }

        return $names;
    }

    // ------------------------------------------------------------------
    // AI draft
    // ------------------------------------------------------------------

    private function authorizeAi(): void
    {
        $this->authorizeAdmin('catalog.manage');
        $this->authorizeAdmin('content.manage');
    }

    private function aiTask(): ?ContentTask
    {
        return $this->aiTaskId ? ContentTask::find($this->aiTaskId) : null;
    }

    /** Queues the draft; `content:write` (cron) calls the API. */
    public function askAi(ContentWriter $writer): void
    {
        $this->authorizeAi();
        $this->resetErrorBag(['ai', 'name', 'website']);

        if (! $this->showForm || $this->aiTask()?->isWaiting()) {
            return;
        }

        if ($this->editingBrandId && ! Brand::findOrFail($this->editingBrandId)->canHavePage()) {
            abort(404);
        }

        $this->name = trim($this->name);
        $this->website = trim($this->website);
        $this->validate(
            ['name' => ['required', 'string', 'max:120'], 'website' => Brand::pageRules()['website']],
            attributes: ['name' => __('admin.ui.name')] + $this->pageAttributeNames(),
        );

        // Only the brand's name, website and category names leave the site.
        $categories = Category::whereKey(array_filter($this->categoryIds, 'is_numeric'))->orderBy('sort_order')->get()
            ->map(fn (Category $category) => $category->name['en'] ?? $category->name[config('ribbon.locales')[0]] ?? '')
            ->filter()->values()->all();

        try {
            $this->aiTaskId = $writer->queue('brand', Auth::user(), [
                'target' => 'brand',
                'brand_id' => $this->editingBrandId,
                'name' => $this->name,
                'website' => $this->website,
                'categories' => $categories,
            ])->id;
            $this->aiFilled = false;
        } catch (ValidationException $e) {
            $this->addError('ai', $e->validator->errors()->first());
        }
    }

    /** Polled while the modal waits: a ready draft fills the fields, unsaved. */
    public function checkAi(): void
    {
        $this->authorizeAi();

        $task = $this->aiTask();

        if ($task?->status !== 'ready') {
            return;
        }

        foreach (config('ribbon.locales') as $locale) {
            $this->description[$locale] = (string) ($task->result['description'][$locale] ?? '');
        }

        $this->aiTaskId = null;
        $this->aiFilled = true;
        $this->resetErrorBag();
    }

    // ------------------------------------------------------------------
    // Delete
    // ------------------------------------------------------------------

    public function confirmDeleteBrand(int $brandId): void
    {
        $this->authorizeAdmin('catalog.manage');

        $this->deletingBrandId = $brandId;
        $this->showDeleteConfirm = true;
    }

    public function cancelDelete(): void
    {
        $this->authorizeAdmin('catalog.manage');

        $this->showDeleteConfirm = false;
        $this->deletingBrandId = null;
    }

    #[Computed]
    public function deletingBrand(): ?Brand
    {
        if (! $this->deletingBrandId) {
            return null;
        }

        return Brand::find($this->deletingBrandId);
    }

    #[Computed]
    public function deleteAffectedProductCount(): int
    {
        return $this->deletingBrand?->products()->count() ?? 0;
    }

    public function deleteBrand(): void
    {
        $this->authorizeAdmin('catalog.manage');

        $brand = $this->deletingBrand;

        // "No Brand" is never offered a Delete action in the UI, but guard
        // here too in case of a stale/tampered request — the model itself
        // also throws (see Brand::bootBrand), this just avoids a 500.
        if (! $brand || $brand->name === 'No Brand') {
            $this->cancelDelete();

            return;
        }

        // Products FK's to brands with a plain constrained() (RESTRICT, no
        // cascade) — block in the UI with a clear message rather than
        // letting the delete attempt throw a raw QueryException.
        if ($this->deleteAffectedProductCount > 0) {
            return;
        }

        $brand->delete();

        $this->showDeleteConfirm = false;
        $this->deletingBrandId = null;

        session()->flash('status', __('admin.ui.brand_deleted'));
    }

    public function render(ContentWriter $writer)
    {
        $sortField = in_array($this->sortField, $this->sortable, true) ? $this->sortField : 'name';

        $brands = Brand::query()
            ->withCount('products')
            ->with('categories:id,name')
            ->when($this->search !== '', function ($query) {
                $query->where('name', 'like', "%{$this->search}%");
            })
            ->orderBy($sortField, $this->sortDirection)
            ->paginate(25);

        $editing = $this->showForm && $this->editingBrandId ? Brand::find($this->editingBrandId) : null;
        $filled = array_filter($this->description, fn ($text) => filled($text));
        $canUseAi = Gate::allows('admin-permission', 'content.manage');

        return view('livewire.admin.brands.index', [
            'brands' => $brands,
            'categories' => Category::orderBy('sort_order')->get(['id', 'name']),
            'editing' => $editing,
            'incomplete' => $filled === [] ? [] : array_values(array_diff(config('ribbon.locales'), array_keys($filled))),
            'canUseAi' => $canUseAi,
            'aiBlocked' => $this->showForm && $canUseAi ? $writer->blockedBy() : null,
            'aiTask' => $this->showForm ? $this->aiTask() : null,
        ])->layout('layouts.admin', [
            'title' => __('admin.ui.brands'),
            'breadcrumb' => [
                ['label' => __('admin.ui.brands')],
            ],
        ]);
    }
}
