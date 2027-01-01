<?php

namespace App\Livewire\Sellers\Products;

use App\Livewire\Concerns\AuthorizesSeller;
use App\Models\Brand;
use App\Models\Category;
use App\Models\CategoryParameter;
use App\Models\Product;
use App\Models\ProductParameterValue;
use App\Models\Seller;
use App\Rules\CoreWidthFitsRibbon;
use App\Services\SubscriptionService;
use App\Support\LabelPicture;
use App\Support\LabelRoll;
use App\Support\ProductPicture;
use App\Support\RibbonPicture;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

class Create extends Component
{
    use AuthorizesSeller;
    use WithFileUploads;

    /** Steps of the form: what the product is (brand and specifications), prices, photos, then the name and address the system made. */
    public const STEPS = 4;

    /** Units a seller may add besides the mandatory pcs. */
    /** @return list<string> pack and box, plus roll where the category sells in rolls */
    private function extraUnits(): array
    {
        $units = $this->selectedCategory?->extraUnits() ?? ['pack', 'box'];

        // A label's roll is made by the system (see rollQty()): the seller can't add a second one.
        return array_values(array_diff($units, LabelRoll::appliesTo($this->selectedCategory) ? ['roll'] : []));
    }

    /**
     * A label's roll unit: the pieces one roll holds, from the specifications
     * step. The row is shown on the price step and can't be removed; null for
     * categories without it.
     */
    /**
     * Checked as soon as the seller leaves the field: an article already on
     * one of the company's products is refused at once, naming that product.
     */
    public function updatedArticle(): void
    {
        $this->authorizeSeller();
        $this->resetErrorBag('article');

        $taken = filled($this->article)
            ? Product::where('seller_id', $this->seller()->id)->where('article', trim($this->article))->first(['id', 'name'])
            : null;

        if ($taken) {
            $this->addError('article', __('sellers.products.article.taken', ['name' => $taken->name]));

            return;
        }

        $this->validateOnly('article', ['article' => Product::articleRules($this->selectedCategory, $this->seller()->id)], attributes: ['article' => __('sellers.products.article.label'), 'model' => __('sellers.products.model.label')]);
    }

    /** Units the seller may add by hand on the price step. */
    #[Computed]
    public function addableUnits(): array
    {
        return $this->extraUnits();
    }

    #[Computed]
    public function rollQty(): ?int
    {
        return LabelRoll::qty($this->selectedCategory, $this->parameterValues);
    }

    /**
     * The step on screen. Only decides what is shown: save() validates every
     * step itself, so a client that changes this number gains nothing.
     */
    public int $step = 1;

    public ?int $categoryId = null;

    /**
     * True when the form was opened from a category's own Add button
     * (?category=ID). The picker is hidden and the form shows only that
     * category's fields. Locked, so the client can't unfix it. The server
     * still validates categoryId on save either way.
     */
    #[Locked]
    public bool $categoryFixed = false;

    public int $brandId = 1;

    /** The seller's own article; required for ribbons and labels, unique inside the company. */
    public ?string $article = null;

    /** The device's model name; required where the category asks for one. */
    public ?string $model = null;

    /** Free-text description, where the category asks for one. */
    public ?string $description = null;

    /**
     * The only seller-editable piece of `name` — appended to the end of the
     * auto-composed name (see Product::composeLabel()). Everything else
     * about `name`/`slug` is derived, not typed directly.
     */
    public ?string $nameExtra = null;

    /** Required pcs price in UZS. Pack and box prices are added on the edit page. */
    public ?string $pcsPrice = null;

    /** Price of a label's roll; empty means pcs price × pieces in the roll. */
    public ?string $rollPrice = null;

    /**
     * Extra units added on the price step, one row each: pack and/or box,
     * with the pcs it holds and its price (empty price = pcs price × quantity).
     *
     * @var array<int, array{unit: string, qty: mixed, price: mixed}>
     */
    public array $unitRows = [];

    /** Minimum order quantity in pcs. */
    public $moqPcs = 1;

    /** Unit of the minimum order: pcs, or the box added on the price step. */
    public string $moqUnit = 'pcs';

    /**
     * Keyed by category_parameter_id. text/number values are scalars,
     * select_single is a single option id, select_multiple is an array of
     * option ids.
     *
     * @var array<int, mixed>
     */
    public array $parameterValues = [];

    // ---- Images (up to 4, attached at creation time — see save()) ----

    /**
     * Single-file staging control — one file is added at a time via
     * updatedNewImageUpload(), appended into $stagedImages with a stable
     * key, then cleared. This (rather than a single `multiple` file input
     * bound directly to an array) is what lets the seller build up a set
     * of images incrementally with individual remove, since a plain
     * multi-select file input's selection is replaced (not merged) each
     * time the OS file picker is reopened.
     */
    public $newImageUpload = null;

    /**
     * @var array<int, array{key: string, file: mixed}>
     */
    public array $stagedImages = [];

    public function seller(): Seller
    {
        return Auth::user()->sellerOrFail();
    }

    /** The company's own brand, in categories that allow one. */
    private function ownBrandId(): ?int
    {
        return $this->categoryId ? $this->seller()->ownBrandIdFor(Category::find($this->categoryId)) : null;
    }

    public function mount(SubscriptionService $subscriptions, ?string $category = null): void
    {
        // "No Brand" is selected until the seller picks one.
        $this->brandId = Brand::noBrandId();

        // The category comes from the address: /seller/category/{uuid}/create.
        if ($category === null) {
            return;
        }

        $category = Category::findByUuid($category);
        abort_if($category === null || ! $category->is_active, 404);

        if (! $subscriptions->canListIn($this->seller(), $category)) {
            // Fall back to the picker with an explanation, not a dead end.
            $this->addError('categoryId', __('sellers.products.create.category_requires_subscription'));

            return;
        }

        $this->categoryId = $category->id;
        $this->categoryFixed = true;
        $this->updatedCategoryId();
    }

    /**
     * Category ids this seller can't add to right now (paid category, lapsed
     * subscription). Shown disabled in the picker.
     *
     * @return array<int, int>
     */
    #[Computed]
    public function lockedCategoryIds(): array
    {
        $seller = $this->seller();
        $subscriptions = app(SubscriptionService::class);

        return $this->categories
            ->reject(fn (Category $category) => $subscriptions->canListIn($seller, $category))
            ->pluck('id')
            ->all();
    }

    #[Computed]
    public function categories()
    {
        return Category::where('is_active', true)->orderBy('sort_order')->get();
    }

    #[Computed]
    public function brands()
    {
        return Brand::forCategory($this->categoryId ?: null, null, $this->ownBrandId());
    }

    #[Computed]
    public function selectedCategory(): ?Category
    {
        if (! $this->categoryId) {
            return null;
        }

        return Category::with(['parameters.options'])->find($this->categoryId);
    }

    /**
     * Live preview of the auto-composed `name`, recomputed on every render
     * from the in-progress brand/category-parameter/extra form state — see
     * Product::composeLabel() for the exact composition rule. Not persisted
     * directly; save() recomposes name+slug once more at submit time.
     */
    /** The drawing of a ribbon or label, from what is filled in so far. */
    #[Computed]
    public function picturePreview(): RibbonPicture|LabelPicture|null
    {
        return ProductPicture::preview($this->selectedCategory, $this->parameterValues);
    }

    /** The model as it is stored: trimmed, and only where the category asks for one. */
    private function modelName(): ?string
    {
        return $this->selectedCategory?->asksModel() ? (trim((string) $this->model) ?: null) : null;
    }

    /** Refuses a second product with the same brand, model and specifications. */
    private function notADuplicate(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) {
            // Where the model is optional, two products without one are not compared.
            $twin = $this->modelName() || $this->selectedCategory?->requires_model
                ? Product::duplicateOf($this->selectedCategory, $this->seller()->id, $this->previewName())
                : null;

            if ($twin) {
                $fail(__('sellers.products.model.duplicate', ['name' => $twin->name]));
            }
        };
    }

    #[Computed]
    public function previewName(): string
    {
        return Product::composeLabel(
            Brand::find($this->brandId),
            $this->selectedCategory?->parameters ?? [],
            $this->parameterValues,
            $this->nameExtra,
            config('ribbon.locales')[0],
            $this->modelName(),
        );
    }

    /**
     * The product's page address in each language, made by the system from
     * the name (last step). Shown only: the seller can't type it, and save()
     * composes it again, so what is stored never comes from the client.
     *
     * @return array<string, string>
     */
    #[Computed]
    public function previewSlugs(): array
    {
        if (! $this->selectedCategory) {
            return [];
        }

        return Product::composeNameAndSlug(
            Brand::find($this->brandId),
            $this->selectedCategory->parameters,
            $this->parameterValues,
            $this->nameExtra,
            null,
            $this->modelName(),
        )['slug'];
    }

    /**
     * The previous category's parameter values are meaningless once the
     * category changes (different parameter ids entirely) — reset the form
     * rather than carrying stale keys forward.
     */
    /** A fixed form's category can't be swapped from the client. */
    public function updatingCategoryId(): void
    {
        if ($this->categoryFixed) {
            abort(403);
        }
    }

    /** Adds a row for the first unit not used yet (pack, then box). */
    public function addUnitRow(): void
    {
        $this->authorizeSeller();

        $free = array_values(array_diff($this->extraUnits(), array_column($this->unitRows, 'unit')));

        if ($free) {
            $this->unitRows[] = ['unit' => $free[0], 'qty' => null, 'price' => null];
        }
    }

    public function removeUnitRow(int $index): void
    {
        $this->authorizeSeller();

        $removed = $this->unitRows[$index]['unit'] ?? null;
        unset($this->unitRows[$index]);
        $this->unitRows = array_values($this->unitRows);
        $this->resetErrorBag();

        if ($removed !== null && $this->moqUnit === $removed) {
            $this->moqUnit = 'pcs';
        }
    }

    public function updatedCategoryId(): void
    {
        $this->authorizeSeller();

        $this->parameterValues = [];
        $this->resetErrorBag();

        // The brand list follows the category: a brand that isn't offered there falls back to "No brand".
        unset($this->brands);

        if (! $this->brands->contains('id', $this->brandId)) {
            $this->brandId = Brand::noBrandId();
        }

        // Ribbons and labels are sold under the company's own brand unless it picks another.
        if ($this->brandId === Brand::noBrandId() && ($own = $this->ownBrandId())) {
            $this->brandId = $own;
        }

        // A new product starts with the defaults the admin set per parameter
        // (new products only: the edit page never applies them).
        foreach ($this->selectedCategory?->parameters ?? [] as $parameter) {
            $this->parameterValues[$parameter->id] = $parameter->defaultFormValue()
                ?? ($parameter->type === 'select_multiple' ? [] : null);
        }
    }

    /**
     * Validates and stages a single freshly-picked image, then clears the
     * single-file control so the next pick starts fresh. Silently drops
     * the pick once 4 images are already staged — the UI also hides the
     * file input at that point (see create.blade.php), this is the
     * server-side backstop for a stale/tampered request, mirroring how
     * ProductImage::bootProductImage()'s hard cap is a last-resort
     * safety net, not the primary UX.
     */
    public function updatedNewImageUpload(): void
    {
        $this->authorizeSeller();

        // No photos in this form for a drawn category, whatever the client sends.
        if ($this->skipsPhotos()) {
            $this->reset('newImageUpload');

            return;
        }

        $this->validateOnly('newImageUpload', [
            'newImageUpload' => ['image', 'mimes:jpg,jpeg,png', 'max:1024'],
        ]);

        if (count($this->stagedImages) >= 4) {
            $this->newImageUpload = null;

            return;
        }

        $this->stagedImages[] = ['key' => (string) Str::uuid(), 'file' => $this->newImageUpload];
        $this->newImageUpload = null;
    }

    public function removeStagedImage(string $key): void
    {
        $this->authorizeSeller();

        $this->stagedImages = array_values(array_filter(
            $this->stagedImages,
            fn (array $image) => $image['key'] !== $key,
        ));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function parameterRules(Category $category): array
    {
        $rules = [];

        foreach ($category->parameters as $parameter) {
            $key = "parameterValues.{$parameter->id}";

            // Depends on another answer that isn't given: hidden in the form, never stored.
            if (! $parameter->appliesTo($category->parameters, $this->parameterValues)) {
                $this->parameterValues[$parameter->id] = $parameter->type === 'select_multiple' ? [] : null;
                $rules[$key] = ['nullable'];

                continue;
            }

            $requiredRule = $parameter->is_required ? 'required' : 'nullable';

            $rules[$key] = match ($parameter->type) {
                'text' => $parameter->isColour() ? [$requiredRule, 'string', 'regex:'.CategoryParameter::COLOUR_PATTERN] : [$requiredRule, 'string', 'max:255'],
                'number' => array_values(array_filter([$requiredRule, 'numeric', 'min:'.$parameter->minimum(), $parameter->max_value !== null ? 'max:'.($parameter->max_value + 0) : null])),
                'select_single' => [
                    $requiredRule,
                    Rule::exists('category_parameter_options', 'id')->where('category_parameter_id', $parameter->id),
                ],
                'select_multiple' => [$parameter->is_required ? 'required' : 'nullable', 'array'],
                default => ['nullable'],
            };

            if ($parameter->code === CategoryParameter::CODE_RIBBON_CORE_WIDTH) {
                $rules[$key][] = CoreWidthFitsRibbon::for($category->parameters, $this->parameterValues);
            }

            if ($parameter->type === 'select_multiple') {
                $rules["{$key}.*"] = [
                    Rule::exists('category_parameter_options', 'id')->where('category_parameter_id', $parameter->id),
                ];
            }
        }

        return $rules;
    }

    /**
     * Validation rules of one step. save() uses all of them together.
     *
     * @return array<string, mixed>
     */
    protected function stepRules(int $step): array
    {
        return match ($step) {
            1 => [
                'categoryId' => [
                    'required',
                    Rule::exists('categories', 'id')->where('is_active', true),
                    // Server-side lock: paid categories need an active (or grace)
                    // subscription, whatever the UI showed.
                    function (string $attribute, mixed $value, \Closure $fail) {
                        $category = Category::find($value);

                        if ($category && ! app(SubscriptionService::class)->canListIn($this->seller(), $category)) {
                            $fail(__('sellers.products.create.category_requires_subscription'));
                        }
                    },
                ],
                // Only a brand offered in the chosen category.
                'brandId' => ['required', Rule::in(Brand::forCategory($this->categoryId ?: null, null, $this->ownBrandId())->modelKeys())],
                'article' => Product::articleRules($this->selectedCategory, $this->seller()->id),
                'model' => [...Product::modelRules($this->selectedCategory), $this->notADuplicate()],
                'description' => Product::descriptionRules(),
                ...($this->selectedCategory ? $this->parameterRules($this->selectedCategory) : []),
            ],
            2 => [
                'pcsPrice' => ['required', 'numeric', 'min:0.01'],
                'rollPrice' => ['nullable', 'numeric', 'min:0.01'],
                'unitRows' => ['array', 'max:'.count($this->extraUnits())],
                'unitRows.*.unit' => ['required', Rule::in($this->extraUnits()), 'distinct'],
                'unitRows.*.qty' => ['required', 'integer', 'min:2', 'max:1000000'],
                'unitRows.*.price' => ['nullable', 'numeric', 'min:0.01'],
                'moqPcs' => ['required', 'integer', 'min:1', 'max:1000000'],
                'moqUnit' => ['required', Rule::in(['pcs', ...($this->rollQty ? ['roll'] : []), ...array_column($this->unitRows, 'unit')])],
            ],
            4 => ['nameExtra' => ['nullable', 'string', 'max:255']],
            default => [],
        };
    }

    /** Next: checks the step on screen, then shows the following one. */
    public function nextStep(): void
    {
        $this->authorizeSeller();
        $this->step = max(1, min(self::STEPS, $this->step));

        if ($rules = $this->stepRules($this->step)) {
            $this->validate($rules, attributes: ['article' => __('sellers.products.article.label'), 'model' => __('sellers.products.model.label')]);
        }

        $this->step = min(self::STEPS, $this->step + 1);

        if ($this->step === self::PHOTO_STEP && $this->skipsPhotos()) {
            $this->step++;
        }
    }

    /** The photo step. */
    public const PHOTO_STEP = 3;

    /**
     * Ribbons and labels are drawn from their parameters, so the form does
     * not ask for photos there. They can still be added on the product's
     * page afterwards.
     */
    #[Computed]
    public function skipsPhotos(): bool
    {
        return ProductPicture::drawsCategory($this->selectedCategory);
    }

    /** Back, or a click on a step already passed. Going forward is only through nextStep(). */
    public function goToStep(int $step): void
    {
        if ($step >= 1 && $step < $this->step) {
            $this->step = $step;
        }
    }

    /** The form's submit (Enter key included): Next on every step but the last, Create on the last one. */
    public function submit(): void
    {
        $this->step < self::STEPS ? $this->nextStep() : $this->save();
    }

    public function save(): void
    {
        $this->authorizeSeller();

        $category = $this->selectedCategory;

        // Every step is checked again; on a mistake the seller lands on the first step that has one.
        foreach (range(1, self::STEPS) as $step) {
            if (! ($rules = $this->stepRules($step))) {
                continue;
            }

            try {
                $this->validate($rules, attributes: ['article' => __('sellers.products.article.label'), 'model' => __('sellers.products.model.label')]);
            } catch (ValidationException $e) {
                $this->step = $step;

                throw $e;
            }
        }

        $seller = $this->seller();

        // An empty core width is the ribbon's own width.
        $this->parameterValues = Product::withCoreWidth($category->parameters, $this->parameterValues);

        $product = DB::transaction(function () use ($seller, $category) {
            $composed = Product::composeNameAndSlug(
                Brand::find($this->brandId),
                $category->parameters,
                $this->parameterValues,
                $this->nameExtra,
                null,
                $this->modelName(),
            );

            // The pcs price row is auto-created by Product::bootProduct() —
            // name/slug are precomputed above rather than left to that
            // hook's fallback auto-generation, since we have the full
            // brand+parameter+extra context here.
            $product = Product::create([
                'seller_id' => $seller->id,
                'category_id' => $category->id,
                'brand_id' => $this->brandId,
                'article' => trim((string) $this->article) ?: null,
                'model' => $this->modelName(),
                'description' => Product::cleanDescription($category, $this->description),
                'name' => $composed['name'],
                'name_extra' => $this->nameExtra,
                'slug' => $composed['slug'],
                'moq_pcs' => (int) $this->moqPcs * max(1, (int) ($this->moqUnit === 'roll' && $this->rollQty ? $this->rollQty : (collect($this->unitRows)->firstWhere('unit', $this->moqUnit)['qty'] ?? 1))),
                'moq_unit' => $this->moqUnit,
            ]);

            $product->prices()->where('unit', 'pcs')->firstOrFail()->update(['price' => $this->pcsPrice]);

            // The units the seller added on the price step. A price left
            // empty is the suggested one: pcs price × pcs in the unit.
            $unitRows = $this->unitRows;

            // A label's roll: its quantity comes from the specifications, never from the client.
            if ($this->rollQty) {
                $unitRows = [['unit' => 'roll', 'qty' => $this->rollQty, 'price' => $this->rollPrice], ...$unitRows];
            }

            foreach ($unitRows as $row) {
                $product->prices()->create([
                    'unit' => $row['unit'],
                    'qty_in_pcs' => (int) $row['qty'],
                    'price' => is_numeric($row['price'] ?? null) ? $row['price'] : round((float) $this->pcsPrice * (int) $row['qty'], 2),
                    'is_vitrin' => false,
                ]);
            }

            foreach ($category->parameters as $parameter) {
                $this->persistParameterValue($product, $parameter);
            }

            // Defensive re-slice to 4 even though updatedNewImageUpload()
            // already stops staging past that point — a stale/tampered
            // request shouldn't be able to exceed the model's hard cap
            // (ProductImage::bootProductImage()) either way.
            foreach (array_slice($this->stagedImages, 0, 4) as $index => $staged) {
                $product->images()->create([
                    'path' => $staged['file']->store('items', 'public'),
                    'sort_order' => $index,
                ]);
            }

            // Live at once, no staff approval; the Super Admin is told and checks it afterwards.
            $product->publish();

            return $product;
        });

        session()->flash('status', __('sellers.products.create.success'));

        $this->redirectRoute('seller.products.edit', $product, navigate: true);
    }

    protected function persistParameterValue(Product $product, CategoryParameter $parameter): void
    {
        $raw = $this->parameterValues[$parameter->id] ?? null;
        $isBlank = $raw === null || $raw === '' || (is_array($raw) && $raw === []);

        // Optional parameters left blank simply get no
        // ProductParameterValue row at all.
        if ($isBlank) {
            return;
        }

        $value = new ProductParameterValue([
            'product_id' => $product->id,
            'category_parameter_id' => $parameter->id,
        ]);

        // The model's own saving hook nulls out whichever of these doesn't
        // match the parameter's type regardless, but send the right one.
        if ($parameter->type === 'text') {
            $value->value_text = $raw;
        } elseif ($parameter->type === 'number') {
            $value->value_number = $raw;
        }

        $value->save();

        if ($parameter->type === 'select_single') {
            $value->options()->create(['category_parameter_option_id' => $raw]);
        } elseif ($parameter->type === 'select_multiple') {
            foreach ($raw as $optionId) {
                $value->options()->create(['category_parameter_option_id' => $optionId]);
            }
        }
    }

    public function render()
    {
        return view('livewire.sellers.products.create')
            ->layout('layouts.seller', [
                'title' => __('sellers.products.create.title'),
                'breadcrumb' => [
                    ['label' => __('sellers.nav.products'), 'url' => $this->selectedCategory?->sellerProductsUrl() ?? route('seller.products.index')],
                    ['label' => __('sellers.products.create.title')],
                ],
            ]);
    }
}
