<?php

namespace App\Models;

use App\Models\Concerns\FlushesNavMenu;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['category_id', 'code', 'name', 'type', 'unit', 'is_required', 'is_filterable', 'sort_order', 'group_code', 'form_order', 'input_style', 'default_number', 'min_value', 'max_value', 'placeholder', 'is_active', 'show_when_option_id'])]
class CategoryParameter extends Model
{
    /** The accessory's type: matched to device categories by the Super Admin (AccessoryMatchService). */
    public const CODE_ACCESSORY_TYPE = 'accessory_type';

    public const CODE_RIBBON_WIDTH = 'ribbon_width';

    public const CODE_RIBBON_CORE_WIDTH = 'ribbon_core_width';

    public const INPUT_BUTTONS = 'buttons';

    /** One tick box for a yes/no choice: ticked is the first answer ("Yes"), empty the second. Needs exactly two answers. */
    public const INPUT_CHECKBOX = 'checkbox';

    public const INPUT_DROPDOWN = 'dropdown';

    /** A text field asked with a colour picker; the answer is a colour code, #RRGGBB. */
    public const INPUT_COLOUR = 'color';

    public const COLOUR_PATTERN = '/^#[0-9A-Fa-f]{6}$/';

    /** Whether the field is one tick box: a single choice set to "tick box" with exactly two answers. */
    public function isTickBox(): bool
    {
        return $this->type === 'select_single' && $this->input_style === self::INPUT_CHECKBOX && $this->options->count() === 2;
    }

    /** Whether the answer is a colour code picked with a colour picker. */
    public function isColour(): bool
    {
        return $this->type === 'text' && $this->input_style === self::INPUT_COLOUR;
    }

    /** The "Centre" option of the ribbon position field, by its English name. */
    public function centreOptionId(): ?int
    {
        return $this->options->first(fn ($option) => mb_strtolower((string) ($option->value['en'] ?? '')) === 'centre')?->id;
    }

    /**
     * The value a new product starts with (seller's creation steps only):
     * the default option id, the list of default option ids, the default
     * number, or nothing.
     */
    public function defaultFormValue(): mixed
    {
        return match ($this->type) {
            'select_single' => $this->options->firstWhere('is_default', true)?->id,
            'select_multiple' => $this->options->where('is_default', true)->pluck('id')->map(fn ($id) => (string) $id)->values()->all(),
            'number' => $this->default_number !== null ? (string) ($this->default_number + 0) : null,
            // A colour picker starts on white.
            default => $this->isColour() ? '#FFFFFF' : null,
        };
    }

    /**
     * False when the parameter depends on another answer that isn't given:
     * it is then hidden in the form and its value is not stored.
     *
     * @param  iterable<CategoryParameter>  $siblings
     * @param  array<int, mixed>  $values  the form's parameterValues
     */
    public function appliesTo(iterable $siblings, array $values): bool
    {
        if (! $this->show_when_option_id) {
            return true;
        }

        foreach ($siblings as $sibling) {
            if ($sibling->options->contains('id', $this->show_when_option_id)) {
                return in_array((string) $this->show_when_option_id, array_map('strval', (array) ($values[$sibling->id] ?? [])), true);
            }
        }

        return true;
    }

    public const CODE_RIBBON_LENGTH = 'ribbon_length';

    public const CODE_RIBBON_INK_SIDE = 'ribbon_ink_side';

    public const CODE_RIBBON_CORE = 'ribbon_core';

    public const CODE_RIBBON_NOTCH = 'ribbon_notch';

    public const CODE_RIBBON_COLOUR = 'ribbon_colour';

    /** Where the ribbon sits on a wider core: left, centre or right. Drawn and filterable, never in the title. */
    public const CODE_RIBBON_POSITION = 'ribbon_position';

    /** Fields the generated title leaves out. */
    public const TITLE_HIDDEN_CODES = [self::CODE_RIBBON_POSITION];

    /** What the automatic ribbon drawing reads, see App\Support\RibbonPicture. */
    public const RIBBON_PICTURE_CODES = [
        self::CODE_RIBBON_TYPE, self::CODE_RIBBON_WIDTH, self::CODE_RIBBON_LENGTH, self::CODE_RIBBON_INK_SIDE,
        self::CODE_RIBBON_CORE, self::CODE_RIBBON_CORE_WIDTH, self::CODE_RIBBON_NOTCH, self::CODE_RIBBON_COLOUR, self::CODE_RIBBON_POSITION,
    ];

    /** Ribbon Type (Wax / Wax-resin / Resin): rows of the compatibility matrix. */
    public const CODE_RIBBON_TYPE = 'ribbon_type';

    /** TT label Material: columns of the compatibility matrix. */
    public const CODE_LABEL_MATERIAL = 'label_material';

    /** TT label Width: must not exceed the ribbon width to be compatible. */
    public const CODE_LABEL_WIDTH = 'label_width';

    // The parameters a label's drawing is made from (see App\Support\LabelPicture).
    public const CODE_LABEL_HEIGHT = 'label_height';

    public const CODE_LABEL_PER_ROLL = 'label_per_roll';

    public const CODE_LABEL_GAP = 'label_gap';

    public const CODE_LABEL_BLACK_MARK = 'label_black_mark';

    public const CODE_LABEL_CORE = 'label_core';

    public const CODE_LABEL_LINER = 'label_liner';

    public const CODE_LABEL_ACROSS = 'label_across';

    public const CODE_LABEL_ROW_GAP = 'label_row_gap';

    public const CODE_TEXTILE_MATERIAL = 'textile_material';

    public const CODE_TEXTILE_WIDTH = 'textile_width';

    public const CODE_TEXTILE_LENGTH = 'textile_length';

    public const CODE_TEXTILE_CORE = 'textile_core';

    public const CODE_TEXTILE_COLOUR = 'textile_colour';

    public const CODE_LABEL_RFID = 'label_rfid';

    public const CODE_LABEL_SHAPE = 'label_shape';

    public const CODE_LABEL_COLOUR = 'label_color';

    public const CODE_TEXTILE_RFID = 'textile_rfid';

    /**
     * Titled groups of the seller's product form, in the order they are
     * shown. A field without a group goes under "extra". Names are in
     * lang sellers.products.groups.*.
     */
    public const GROUPS = ['main', 'size', 'roll', 'media', 'connect', 'options', 'license', 'compat', 'extra'];

    public const LABEL_PICTURE_CODES = [
        self::CODE_LABEL_WIDTH, self::CODE_LABEL_HEIGHT, self::CODE_LABEL_PER_ROLL, self::CODE_LABEL_GAP, self::CODE_LABEL_BLACK_MARK,
        self::CODE_LABEL_CORE, self::CODE_LABEL_MATERIAL, self::CODE_LABEL_LINER, self::CODE_LABEL_ACROSS, self::CODE_LABEL_ROW_GAP,
        self::CODE_TEXTILE_MATERIAL, self::CODE_TEXTILE_WIDTH, self::CODE_TEXTILE_LENGTH, self::CODE_TEXTILE_CORE, self::CODE_TEXTILE_COLOUR,
        self::CODE_LABEL_RFID, self::CODE_TEXTILE_RFID, self::CODE_LABEL_SHAPE, self::CODE_LABEL_COLOUR,
    ];

    use FlushesNavMenu;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            // JSON keyed by locale (config('ribbon.locales')); required in
            // all 3 locales, validated at the form-request layer.
            'name' => 'array',
            'is_required' => 'boolean',
            'is_active' => 'boolean',
            'placeholder' => 'array',
            'default_number' => 'float',
            'min_value' => 'float',
            'max_value' => 'float',
            'is_filterable' => 'boolean',
            'sort_order' => 'integer',
            'form_order' => 'integer',
        ];
    }

    /**
     * The smallest number a seller may enter: the admin's minimum, and never
     * below zero (no size, length or count is negative).
     */
    public function minimum(): float|int
    {
        return max(0, ($this->min_value ?? 0) + 0);
    }

    /**
     * The category this parameter belongs to.
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * The pick-list options for this parameter. Only meaningful when
     * `type` is select_single or select_multiple.
     */
    public function options(): HasMany
    {
        return $this->hasMany(CategoryParameterOption::class);
    }
}
