<?php

namespace App\Livewire\Sellers\Products;

use App\Livewire\Concerns\AuthorizesSeller;
use App\Models\Brand;
use App\Models\CategoryParameter;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductParameterValue;
use App\Models\ProductPrice;
use App\Models\Seller;
use App\Rules\CoreWidthFitsRibbon;
use App\Support\LabelPicture;
use App\Support\LabelRoll;
use App\Support\ProductPicture;
use App\Support\RibbonPicture;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * The seller product edit screen: four logically distinct sections on one
 * page (Category & Details, Specifications, Pricing, Images), per
 * .claude/docs/design/05-form-patterns.md's "titled bordered sections" guidance.
 * The Pricing section follows .claude/docs/design/07-product-pricing-editor.md
 * closely.
 */
class Edit extends Component
{
    use AuthorizesSeller;
    use WithFileUploads;

    #[Locked]
    public Product $product;

    // ---- Category & Details ----
    public int $brandId = 1;

    /** The seller's own article; required for ribbons and labels, unique inside the company. */
    public ?string $article = null;

    public ?string $model = null;

    public ?string $description = null;

    /**
     * The only seller-editable piece of `name` — appended to the end of the
     * auto-composed name (see Product::composeLabel()). Everything else
     * about `name`/`slug` is derived, not typed directly.
     */
    public ?string $nameExtra = null;

    // ---- Integration: optional codes that link the product with the seller's own systems ----
    public ?string $erpCode = null;

    public ?string $accCode = null;

    public ?string $classCode = null;

    public ?string $packageCode = null;

    // ---- Specifications ----
    /** @var array<int, mixed> */
    public array $parameterValues = [];

    // ---- Pricing ----
    /**
     * Keyed by unit ('pcs'/'pack'/'box') for every currently-*enabled* row.
     * Edits here auto-persist on blur via the generic updated() hook below
     * — the design spec only calls for an explicit Save/Cancel pair on the
     * ghost-row "enable" flow, not on already-enabled rows.
     *
     * @var array<string, array{qty_in_pcs: int|null, price: string|null}>
     */
    public array $priceForm = [];

    /**
     * Holds in-progress values for a pack/box row being enabled but not yet
     * saved — kept separate from priceForm so Cancel can discard without
     * ever creating a product_prices row.
     *
     * @var array<string, array{qty_in_pcs: int|null, price: string|null}>
     */
    public array $newRowForm = [
        'roll' => ['qty_in_pcs' => null, 'price' => null],
        'pack' => ['qty_in_pcs' => null, 'price' => null],
        'box' => ['qty_in_pcs' => null, 'price' => null],
    ];

    /** @var array<string, bool> */
    public array $addingUnit = ['roll' => false, 'pack' => false, 'box' => false];

    public ?string $removingUnit = null;

    public bool $showRemoveConfirm = false;

    // ---- Images ----

    /**
     * Single-file staging control, mirroring
     * Sellers\Products\Create::$newImageUpload — but here each pick is
     * persisted immediately as a ProductImage row (see
     * updatedNewImageUpload()) rather than staged client-side, since this
     * screen is editing an already-existing product.
     */
    public $newImageUpload = null;

    /**
     * Route-model-bound by the product's ULID. Authorization is a 404 (not
     * a redirect) when the product isn't this seller's own — a redirect
     * would leak whether a given product id exists at all to someone
     * probing another seller's URLs.
     */
    /** Minimum order quantity in pcs. */
    public $moqPcs = 1;

    /** Unit of the minimum order: one of this product's own units. */
    public string $moqUnit = 'pcs';

    public function mount(Product $product): void
    {
        $seller = $this->authorizeSeller();

        abort_unless($product->seller_id === $seller->id, 404);

        $this->product = $product->load(['category.parameters.options', 'parameterValues.options', 'prices', 'images']);

        $this->brandId = $product->brand_id;
        $this->nameExtra = $product->name_extra;
        $this->erpCode = $product->erp_code;
        $this->article = $product->article;
        $this->model = $product->model;
        $this->description = $product->description;
        $this->accCode = $product->acc_code;
        $this->classCode = $product->class_code;
        $this->packageCode = $product->package_code;
        [$this->moqPcs, $this->moqUnit] = $product->moqInUnit();

        $this->fillParameterValuesForm();
        $this->fillPriceForm();
    }

    public function seller(): Seller
    {
        return Auth::user()->sellerOrFail();
    }

    protected function fillParameterValuesForm(): void
    {
        $this->parameterValues = [];

        foreach ($this->product->category->parameters as $parameter) {
            $existing = $this->product->parameterValues->firstWhere('category_parameter_id', $parameter->id);

            $this->parameterValues[$parameter->id] = match (true) {
                ! $existing => $parameter->type === 'select_multiple' ? [] : null,
                $parameter->type === 'text' => $existing->value_text,
                // decimal:2/3 casts return numeric strings like "40.000" —
                // +$x strips trailing zeros/decimal noise for a clean
                // number-input display.
                $parameter->type === 'number' => $existing->value_number === null ? null : (string) ($existing->value_number + 0),
                $parameter->type === 'select_single' => optional($existing->options->first())->category_parameter_option_id,
                $parameter->type === 'select_multiple' => $existing->options->pluck('category_parameter_option_id')->all(),
                default => null,
            };
        }
    }

    protected function fillPriceForm(): void
    {
        $this->priceForm = [];

        foreach ($this->product->prices as $price) {
            $this->priceForm[$price->unit] = [
                'qty_in_pcs' => $price->qty_in_pcs,
                'price' => (string) $price->price,
            ];
        }
    }

    // ------------------------------------------------------------------
    // Category & Details
    // ------------------------------------------------------------------

    #[Computed]
    public function brands()
    {
        return Brand::forCategory($this->product->category_id, $this->product->brand_id, $this->seller()->ownBrandIdFor($this->product->category));
    }

    /**
     * Live preview of the auto-composed `name`, recomputed on every render
     * from the in-progress brand/category-parameter/extra form state — see
     * Product::composeLabel() for the exact composition rule.
     */
    /**
     * Checked as soon as the seller leaves the field: an article already on
     * one of the company's products is refused at once, naming that product.
     */
    public function updatedArticle(): void
    {
        $this->authorizeOwnProduct($this->product);
        $this->resetErrorBag('article');

        $taken = filled($this->article)
            ? Product::where('seller_id', $this->product->seller_id)->where('article', trim($this->article))->whereKeyNot($this->product->id)->first(['id', 'name'])
            : null;

        if ($taken) {
            $this->addError('article', __('sellers.products.article.taken', ['name' => $taken->name]));

            return;
        }

        $this->validateOnly('article', ['article' => Product::articleRules($this->product->category, $this->product->seller_id, $this->product->id)], attributes: ['article' => __('sellers.products.article.label')]);
    }

    /** A label's roll unit is made by the system: its quantity can't be typed and it can't be removed. */
    #[Computed]
    public function rollLocked(): bool
    {
        return LabelRoll::qtyOf($this->product) !== null;
    }

    /** The drawing of a ribbon or label, from the form as it stands. Null for a product with photos. */
    #[Computed]
    public function picturePreview(): RibbonPicture|LabelPicture|null
    {
        return $this->images->isEmpty() ? ProductPicture::preview($this->product->category, $this->parameterValues) : null;
    }

    /** The model as it is stored: trimmed, and only where the category asks for one. */
    private function modelName(): ?string
    {
        return $this->product->category->asksModel() ? (trim((string) $this->model) ?: null) : null;
    }

    #[Computed]
    public function previewName(): string
    {
        return Product::composeLabel(
            Brand::find($this->brandId),
            $this->product->category->parameters,
            $this->parameterValues,
            $this->nameExtra,
            config('ribbon.locales')[0],
            $this->modelName(),
        );
    }

    /**
     * Recompose `name`/`slug` from the current in-memory form state
     * (brandId + parameterValues + nameExtra), excluding this product's own
     * id from the slug's collision check. Shared by saveDetails() and
     * saveSpecifications() since the composed name depends on both
     * sections' data — see composeNameAndSlug()'s doc comment.
     *
     * @return array{name: string, slug: array<string, string>}
     */
    protected function composeNameAndSlug(): array
    {
        return Product::composeNameAndSlug(
            Brand::find($this->brandId),
            $this->product->category->parameters,
            $this->parameterValues,
            $this->nameExtra,
            $this->product->id,
            $this->modelName(),
        );
    }

    /** The brand offered for this product: the category's brands, the company's own, and the one it has. */
    protected function brandRule(): array
    {
        return ['required', Rule::in(Brand::forCategory($this->product->category_id, $this->product->brand_id, $this->seller()->ownBrandIdFor($this->product->category))->modelKeys())];
    }

    /** The minimum order, on the Pricing tab. */
    public function saveMoq(): void
    {
        $this->authorizeOwnProduct($this->product);

        $this->validate([
            'moqPcs' => ['required', 'integer', 'min:1', 'max:1000000'],
            'moqUnit' => ['required', Rule::in($this->product->prices()->pluck('unit')->push('pcs')->all())],
        ]);

        $this->product->setMoq((int) $this->moqPcs, $this->moqUnit);

        // Stays live; back on the Super Admin's "not seen" list.
        $this->product->changedBySeller();

        session()->flash('status', __('sellers.products.edit.details_saved'));
    }

    /** The Name tab: the words the seller adds to the generated name. */
    public function saveDetails(): void
    {
        $this->authorizeOwnProduct($this->product);

        $this->validate(['nameExtra' => ['nullable', 'string', 'max:255']]);

        // The brand is saved with the specifications; the name is composed from what is stored.
        $this->brandId = $this->product->brand_id;

        $composed = $this->composeNameAndSlug();

        $this->product->update([
            'name_extra' => $this->nameExtra,
            'name' => $composed['name'],
            // Deliberate departure from Category's slug (frozen after
            // creation): this product's auto-derived name/slug are kept
            // accurate as specs change, so slug is recomputed here too, not
            // just at creation time.
            'slug' => $composed['slug'],
        ]);

        // Stays live; back on the Super Admin's "not seen" list.
        $this->product->changedBySeller();

        session()->flash('status', __('sellers.products.edit.details_saved'));
    }

    // ------------------------------------------------------------------
    // Integration
    // ------------------------------------------------------------------

    /** All four codes are optional; an emptied field is saved as null. */
    public function saveIntegration(): void
    {
        $this->authorizeOwnProduct($this->product);

        foreach (['erpCode', 'accCode', 'classCode', 'packageCode'] as $field) {
            $value = trim((string) $this->{$field});
            $this->{$field} = $value === '' ? null : $value;
        }

        $this->validate([
            'erpCode' => [
                'nullable', 'string', 'max:64',
                // Unique inside this company; other sellers may use the same code.
                Rule::unique('products', 'erp_code')->where('seller_id', $this->product->seller_id)->ignore($this->product->id),
            ],
            'accCode' => ['nullable', 'string', 'max:64'],
            'classCode' => ['nullable', 'string', 'size:17'],
            'packageCode' => ['nullable', 'string', 'size:9'],
        ], attributes: [
            'erpCode' => __('sellers.products.integration.erp_code'),
            'accCode' => __('sellers.products.integration.acc_code'),
            'classCode' => __('sellers.products.integration.class_code'),
            'packageCode' => __('sellers.products.integration.package_code'),
        ]);

        $this->product->update([
            'erp_code' => $this->erpCode,
            'acc_code' => $this->accCode,
            'class_code' => $this->classCode,
            'package_code' => $this->packageCode,
        ]);

        session()->flash('status', __('sellers.products.integration.saved'));
    }

    // ------------------------------------------------------------------
    // Specifications
    // ------------------------------------------------------------------

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function parameterRules(): array
    {
        $rules = [];

        foreach ($this->product->category->parameters as $parameter) {
            $key = "parameterValues.{$parameter->id}";

            // Depends on another answer that isn't given: hidden in the form, never stored.
            if (! $parameter->appliesTo($this->product->category->parameters, $this->parameterValues)) {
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
                $rules[$key][] = CoreWidthFitsRibbon::for($this->product->category->parameters, $this->parameterValues);
            }

            if ($parameter->type === 'select_multiple') {
                $rules["{$key}.*"] = [
                    Rule::exists('category_parameter_options', 'id')->where('category_parameter_id', $parameter->id),
                ];
            }
        }

        return $rules;
    }

    public function saveSpecifications(): void
    {
        $this->authorizeOwnProduct($this->product);

        $this->validate([
            'brandId' => $this->brandRule(),
            'article' => Product::articleRules($this->product->category, $this->product->seller_id, $this->product->id),
            'model' => [...Product::modelRules($this->product->category), function (string $attribute, mixed $value, \Closure $fail) {
                // The same brand, model and specifications twice is one product listed twice.
                // Where the model is optional, two products without one are not compared.
                $twin = $this->modelName() || $this->product->category->requires_model
                    ? Product::duplicateOf($this->product->category, $this->product->seller_id, $this->previewName(), $this->product->id)
                    : null;

                if ($twin) {
                    $fail(__('sellers.products.model.duplicate', ['name' => $twin->name]));
                }
            }],
            'description' => Product::descriptionRules(),
            ...$this->parameterRules(),
        ], attributes: ['article' => __('sellers.products.article.label'), 'model' => __('sellers.products.model.label')]);

        // An empty core width is the ribbon's own width.
        $this->parameterValues = Product::withCoreWidth($this->product->category->parameters, $this->parameterValues);

        DB::transaction(function () {
            $this->product->update(['brand_id' => $this->brandId, 'article' => trim((string) $this->article) ?: null, 'model' => $this->modelName(), 'description' => Product::cleanDescription($this->product->category, $this->description)]);

            foreach ($this->product->category->parameters as $parameter) {
                $this->persistParameterValue($parameter);
            }
        });

        $this->product->unsetRelation('parameterValues');
        $this->product->load('parameterValues.options');

        // The composed name/slug fold in parameter display values too, so
        // a specifications change must re-derive them here — same
        // deliberate not-frozen-after-creation departure noted in
        // saveDetails().
        $composed = $this->composeNameAndSlug();

        $this->product->update([
            'name' => $composed['name'],
            'slug' => $composed['slug'],
        ]);

        // A label's roll follows "Labels per roll" and the labels in a row.
        LabelRoll::sync($this->product);
        $this->fillPriceForm();
        unset($this->rollLocked);

        // Stays live; back on the Super Admin's "not seen" list.
        $this->product->changedBySeller();

        session()->flash('status', __('sellers.products.edit.specifications_saved'));
    }

    /**
     * Update-in-place by the (product_id, category_parameter_id) unique
     * key — firstOrNew() guarantees this never duplicates an existing row,
     * it only ever updates it or creates the first one.
     */
    protected function persistParameterValue(CategoryParameter $parameter): void
    {
        $raw = $this->parameterValues[$parameter->id] ?? null;
        $isBlank = $raw === null || $raw === '' || (is_array($raw) && $raw === []);

        if ($isBlank) {
            ProductParameterValue::where('product_id', $this->product->id)
                ->where('category_parameter_id', $parameter->id)
                ->delete();

            return;
        }

        $value = ProductParameterValue::firstOrNew([
            'product_id' => $this->product->id,
            'category_parameter_id' => $parameter->id,
        ]);

        $value->value_text = $parameter->type === 'text' ? $raw : null;
        $value->value_number = $parameter->type === 'number' ? $raw : null;
        $value->save();

        if (in_array($parameter->type, ['select_single', 'select_multiple'], true)) {
            $value->options()->delete();

            $optionIds = $parameter->type === 'select_single' ? [$raw] : $raw;

            foreach ($optionIds as $optionId) {
                $value->options()->create(['category_parameter_option_id' => $optionId]);
            }
        }
    }

    // ------------------------------------------------------------------
    // Pricing — .claude/docs/design/07-product-pricing-editor.md
    // ------------------------------------------------------------------

    /**
     * @return array<string, ProductPrice>
     */
    #[Computed]
    public function pricesByUnit(): array
    {
        return $this->product->prices()->get()->keyBy('unit')->all();
    }

    #[Computed]
    public function vitrinPrice(): ?ProductPrice
    {
        return $this->product->prices()->where('is_vitrin', true)->first();
    }

    /**
     * Generic Livewire lifecycle hook, fires after any property syncs from
     * the browser. Used to auto-persist an already-enabled row's qty/price
     * on blur without a separate explicit Save button — per the design
     * spec, only the ghost-row "enable" flow gets an explicit Save/Cancel
     * pair (so an abandoned attempt never creates a stray price: 0 row).
     */
    public function updated($name, $value): void
    {
        $this->authorizeOwnProduct($this->product);

        if (preg_match('/^priceForm\.(pcs|roll|pack|box)\.(qty_in_pcs|price)$/', (string) $name, $matches)) {
            $this->savePriceField($matches[1], $matches[2]);
        }
    }

    protected function savePriceField(string $unit, string $field): void
    {
        $row = $this->product->prices()->where('unit', $unit)->first();

        if (! $row) {
            return;
        }

        // A label's roll holds what the specifications say: its quantity is not typed.
        if ($unit === 'roll' && $field === 'qty_in_pcs' && $this->rollLocked) {
            $this->priceForm['roll']['qty_in_pcs'] = $row->qty_in_pcs;

            return;
        }

        $key = "priceForm.{$unit}.{$field}";

        $this->validate([
            $key => $field === 'price' ? ['required', 'numeric', 'min:0.01'] : ['required', 'integer', 'min:1'],
        ]);

        // The minimum order keeps its count when the size of its unit changes.
        [$moqQuantity, $moqUnit] = $this->product->moqInUnit();

        $row->{$field} = $this->priceForm[$unit][$field];
        $row->save();

        if ($field === 'qty_in_pcs' && $moqUnit === $unit) {
            $this->product->setMoq($moqQuantity, $unit);
        }

        // Stays live; back on the Super Admin's "not seen" list.
        $this->product->changedBySeller();
        $this->product->unsetRelation('prices');
    }

    public function setVitrin(string $unit): void
    {
        $this->authorizeOwnProduct($this->product);

        $row = $this->product->prices()->where('unit', $unit)->first();

        // Defensive no-op — the UI already hides/disables this action for
        // a 0.00 price or an already-vitrin row.
        if (! $row || (float) $row->price <= 0) {
            return;
        }

        $row->makeVitrin();
        $this->product->unsetRelation('prices');
    }

    public function startEnable(string $unit): void
    {
        $this->authorizeOwnProduct($this->product);

        if (! in_array($unit, $this->product->category->extraUnits(), true)) {
            return;
        }

        // A label's roll needs no typing: the system makes it from the specifications.
        if ($unit === 'roll' && $this->rollLocked) {
            LabelRoll::sync($this->product);
            $this->fillPriceForm();

            return;
        }

        $this->addingUnit[$unit] = true;
        $this->newRowForm[$unit] = ['qty_in_pcs' => null, 'price' => null];
        $this->resetErrorBag();
    }

    /**
     * Collapses back to the ghost row without ever creating a price
     * record — see .claude/docs/design/07's explicit "Cancel must not create a
     * stray row" requirement.
     */
    public function cancelEnable(string $unit): void
    {
        $this->authorizeOwnProduct($this->product);

        $this->addingUnit[$unit] = false;
        $this->newRowForm[$unit] = ['qty_in_pcs' => null, 'price' => null];
        $this->resetErrorBag();
    }

    public function saveEnable(string $unit): void
    {
        $this->authorizeOwnProduct($this->product);

        if (! in_array($unit, $this->product->category->extraUnits(), true) || ($unit === 'roll' && $this->rollLocked)) {
            return;
        }

        // A price left empty is the suggested one shown in the field: pcs price × quantity.
        $pcsPrice = (float) $this->product->prices()->where('unit', 'pcs')->value('price');
        $quantity = $this->newRowForm[$unit]['qty_in_pcs'] ?? null;

        if (($this->newRowForm[$unit]['price'] ?? '') === '' || ($this->newRowForm[$unit]['price'] ?? null) === null) {
            if ($pcsPrice > 0 && is_numeric($quantity) && (int) $quantity > 0) {
                $this->newRowForm[$unit]['price'] = (string) round($pcsPrice * (int) $quantity, 2);
            }
        }

        $this->validate([
            "newRowForm.{$unit}.qty_in_pcs" => ['required', 'integer', 'min:1'],
            "newRowForm.{$unit}.price" => ['required', 'numeric', 'min:0.01'],
        ]);

        $row = $this->product->prices()->create([
            'unit' => $unit,
            'qty_in_pcs' => $this->newRowForm[$unit]['qty_in_pcs'],
            'price' => $this->newRowForm[$unit]['price'],
            'is_vitrin' => false,
        ]);

        $this->priceForm[$unit] = [
            'qty_in_pcs' => $row->qty_in_pcs,
            'price' => (string) $row->price,
        ];

        $this->addingUnit[$unit] = false;
        // Stays live; back on the Super Admin's "not seen" list.
        $this->product->changedBySeller();
        $this->product->unsetRelation('prices');
    }

    public function confirmRemove(string $unit): void
    {
        $this->authorizeOwnProduct($this->product);

        $row = $this->product->prices()->where('unit', $unit)->first();

        // pcs is never removable (hidden, not disabled, in the view — its
        // undeletability is structural, see .claude/docs/design/07). A vitrin row
        // is UI-guarded here too, even though the model now auto-reassigns
        // is_vitrin to pcs on delete as a belt-and-braces backstop.
        if (! $row || $unit === 'pcs' || $row->is_vitrin || ($unit === 'roll' && $this->rollLocked)) {
            return;
        }

        $this->removingUnit = $unit;
        $this->showRemoveConfirm = true;
    }

    public function cancelRemove(): void
    {
        $this->authorizeOwnProduct($this->product);

        $this->removingUnit = null;
        $this->showRemoveConfirm = false;
    }

    public function removeUnit(): void
    {
        $this->authorizeOwnProduct($this->product);

        if (! $this->removingUnit || ($this->removingUnit === 'roll' && $this->rollLocked)) {
            return;
        }

        $row = $this->product->prices()->where('unit', $this->removingUnit)->first();
        $row?->delete();

        // A minimum order stated in the removed unit stays the same amount, in pcs.
        if ($this->product->moq_unit === $this->removingUnit) {
            $this->product->update(['moq_unit' => 'pcs']);
            [$this->moqPcs, $this->moqUnit] = [$this->product->moqInPcs(), 'pcs'];
        }

        unset($this->priceForm[$this->removingUnit]);

        // Stays live; back on the Super Admin's "not seen" list.
        $this->product->changedBySeller();
        $this->product->unsetRelation('prices');
        $this->removingUnit = null;
        $this->showRemoveConfirm = false;
    }

    // ------------------------------------------------------------------
    // Images
    // ------------------------------------------------------------------

    /**
     * @return Collection<int, ProductImage>
     */
    #[Computed]
    public function images()
    {
        return $this->product->images()->get();
    }

    /** Whether buyers can open the product now (the shared storefront visibility scope). */
    #[Computed]
    public function onStorefront(): bool
    {
        return Product::query()->visibleOnStorefront()->whereKey($this->product->getKey())->exists();
    }

    /**
     * Ribbons and labels are drawn from their parameters, so their page has
     * no Images tab. A product that still has photos from before keeps the
     * tab, so the seller can remove them; nothing new can be added.
     */
    #[Computed]
    public function hidesImages(): bool
    {
        return ProductPicture::drawsCategory($this->product->category) && $this->images->isEmpty();
    }

    #[Computed]
    public function drawn(): bool
    {
        return ProductPicture::drawsCategory($this->product->category);
    }

    /**
     * Validates and immediately persists a single freshly-picked image as
     * the next ProductImage row (sort_order = current max + 1), then
     * clears the single-file control so the next pick starts fresh. Drops
     * the pick once 4 images already exist — the UI also hides the file
     * input at that point (see edit.blade.php), this is the server-side
     * backstop for a stale/tampered request; the model's own hard cap
     * (ProductImage::bootProductImage()) is a last-resort safety net, not
     * the primary UX, per this task's instructions.
     */
    public function updatedNewImageUpload(): void
    {
        $this->authorizeOwnProduct($this->product);

        // No new photos for a drawn category (ribbons, labels), whatever the client sends.
        if (ProductPicture::drawsCategory($this->product->category)) {
            $this->reset('newImageUpload');

            return;
        }

        $this->validateOnly('newImageUpload', [
            'newImageUpload' => ['image', 'mimes:jpg,jpeg,png', 'max:1024'],
        ]);

        if ($this->product->images()->count() >= 4) {
            $this->newImageUpload = null;

            return;
        }

        $nextSortOrder = (int) ($this->product->images()->max('sort_order') ?? -1) + 1;

        $this->product->images()->create([
            'path' => $this->newImageUpload->store('items', 'public'),
            'sort_order' => $nextSortOrder,
        ]);

        $this->newImageUpload = null;
        // Stays live; back on the Super Admin's "not seen" list.
        $this->product->changedBySeller();
        $this->product->unsetRelation('images');
    }

    public function removeImage(int $imageId): void
    {
        $this->authorizeOwnProduct($this->product);

        $image = $this->product->images()->where('id', $imageId)->first();

        if (! $image) {
            return;
        }

        $image->delete();

        // Re-normalize sort_order to a clean, gapless 0..n-1 sequence so
        // the "lowest sort_order = primary" convention and the up/down
        // reorder buttons both keep behaving predictably after a removal
        // from the middle of the set.
        $this->renumberImages();

        // Stays live; back on the Super Admin's "not seen" list.
        $this->product->changedBySeller();
        $this->product->unsetRelation('images');
    }

    /**
     * Swaps this image's sort_order with its immediate predecessor —
     * moving it "up" (toward becoming the primary image at sort_order 0).
     * No-op if it's already first.
     */
    public function moveImageUp(int $imageId): void
    {
        $this->authorizeOwnProduct($this->product);

        $images = $this->product->images()->get();
        $index = $images->search(fn (ProductImage $image) => $image->id === $imageId);

        if ($index === false || $index === 0) {
            return;
        }

        $this->swapImageOrder($images[$index], $images[$index - 1]);
    }

    /**
     * Mirrors moveImageUp() one position the other direction. No-op if
     * it's already last.
     */
    public function moveImageDown(int $imageId): void
    {
        $this->authorizeOwnProduct($this->product);

        $images = $this->product->images()->get();
        $index = $images->search(fn (ProductImage $image) => $image->id === $imageId);

        if ($index === false || $index === $images->count() - 1) {
            return;
        }

        $this->swapImageOrder($images[$index], $images[$index + 1]);
    }

    protected function swapImageOrder(ProductImage $a, ProductImage $b): void
    {
        [$aOrder, $bOrder] = [$a->sort_order, $b->sort_order];

        $a->update(['sort_order' => $bOrder]);
        $b->update(['sort_order' => $aOrder]);

        $this->product->unsetRelation('images');
    }

    protected function renumberImages(): void
    {
        foreach ($this->product->images()->get() as $index => $image) {
            if ($image->sort_order !== $index) {
                $image->update(['sort_order' => $index]);
            }
        }
    }

    public function render()
    {
        $locale = app()->getLocale();
        $fallbackLocale = config('ribbon.locales')[0];
        $categoryName = $this->product->category->name[$locale] ?? $this->product->category->name[$fallbackLocale] ?? '';
        $title = $this->product->name ?: $categoryName;

        return view('livewire.sellers.products.edit')
            ->layout('layouts.seller', [
                'title' => $title,
                'breadcrumb' => [
                    ['label' => __('sellers.nav.products'), 'url' => $this->product->category->sellerProductsUrl()],
                    ['label' => $title],
                ],
            ]);
    }
}
