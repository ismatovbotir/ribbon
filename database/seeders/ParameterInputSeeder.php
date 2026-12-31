<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\CategoryParameter;
use App\Models\CategoryParameterOption;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * How each category parameter is asked and what a new product starts with,
 * as the owner decided on 2026-12-30 (one parameter at a time). Starting
 * values only: afterwards they are edited in the admin, so this is applied
 * once by a migration and by CatalogSeeder on a fresh database. Categories,
 * parameters and options are found by their English names; whatever is
 * missing is skipped.
 *
 * Per parameter: 'input' buttons|dropdown|checkbox, 'default' option name(s) or a
 * number, 'min', 'max', 'required', 'active', 'placeholder', 'swatches', 'show_when'.
 */
class ParameterInputSeeder extends Seeder
{
    private const FITS_EXAMPLE = ['uz' => 'Masalan: Zebra ZT411, ZT421', 'ru' => 'Например: Zebra ZT411, ZT421', 'en' => 'e.g. Zebra ZT411, ZT421'];

    public function run(): void
    {
        static::apply();
    }

    /** @return array<string, array<string, array<string, mixed>>> */
    private static function settings(): array
    {
        $printer = [
            'Resolution' => ['input' => 'buttons'],
            'Max print width' => ['required' => false, 'min' => 10],
            'Ribbon: max width' => ['required' => false, 'min' => 10],
            'Ribbon: max length' => ['required' => false],
            'Printhead type' => ['input' => 'dropdown', 'default' => 'Flat head'],
            'Interfaces' => ['default' => ['USB']],
            'Cutter' => ['input' => 'dropdown', 'default' => 'Optional (sold separately)'],
            'Peeler' => ['input' => 'dropdown', 'default' => 'Optional (sold separately)'],
            'Rewinder' => ['input' => 'dropdown', 'default' => 'Optional (sold separately)'],
            'RFID' => ['input' => 'checkbox', 'default' => 'No'],
        ];

        return [
            'Thermal transfer ribbons' => [
                'Type' => ['input' => 'dropdown'],
                'Ink side' => ['input' => 'dropdown', 'default' => 'OUT'],
                'Core' => ['input' => 'dropdown', 'default' => '1"'],
                'Notch' => ['input' => 'checkbox', 'default' => 'No notch'],
                'TTO' => ['input' => 'checkbox', 'default' => 'No'],
                'Colour' => ['input' => 'dropdown', 'default' => 'Black', 'swatches' => [
                    'Black' => '#1D1F22', 'White' => '#F6F6F2', 'Red' => '#C62828', 'Blue' => '#1F4FA3',
                    'Green' => '#2E7D32', 'Yellow' => '#E9C21B', 'Silver' => '#B9BDC3', 'Gold' => '#C9A227',
                ]],
                'Printhead type' => ['input' => 'dropdown', 'default' => 'Flat head'],
                'Application / industry' => ['active' => false],
            ],
            'TT labels' => [
                'Gap' => ['default' => 3],
                'Black mark' => ['input' => 'checkbox', 'default' => 'No black mark'],
                'Core' => ['input' => 'dropdown'],
                'Material' => ['input' => 'dropdown'],
                'Adhesive' => ['input' => 'dropdown', 'default' => 'Permanent'],
                'Liner colour' => ['input' => 'dropdown', 'default' => 'White', 'swatches' => [
                    'White' => '#FFFFFF', 'Yellow' => '#F2D64B', 'Blue' => '#7FA8D9',
                ]],
                'Labels across' => ['input' => 'buttons', 'default' => '1'],
                'Gap between labels in a row' => ['default' => 0, 'min' => 0, 'max' => 5],
                'Roll outer diameter' => ['active' => false],
                'Print' => ['active' => false],
            ],
            'Desktop TT printers' => $printer,
            'Industrial TT printers' => $printer,
            'Printheads & spare parts' => [
                'Part type' => ['input' => 'dropdown'],
                'Fits printer models' => ['placeholder' => self::FITS_EXAMPLE],
                'Resolution' => ['input' => 'buttons'],
                'Original / compatible' => ['input' => 'buttons'],
            ],
            'Barcode scanners' => [
                'Form factor' => ['input' => 'buttons'],
                'Symbologies' => ['input' => 'buttons', 'default' => '2D'],
                'Interfaces' => ['default' => ['USB']],
            ],
            'PDA / mobile computers' => [
                'Operating system' => ['input' => 'buttons', 'default' => 'Android'],
                'Scanner' => ['input' => 'buttons', 'default' => '2D'],
            ],
            'Accessories' => [
                'Accessory type' => ['input' => 'dropdown'],
                'Fits' => ['input' => 'buttons', 'default' => 'Universal'],
                'Fits printer models' => ['placeholder' => self::FITS_EXAMPLE, 'show_when' => ['Fits', 'Specific printer models']],
                'Max media width' => ['min' => 10],
                'Max roll OD' => ['min' => 10],
                'Operation' => ['input' => 'buttons'],
            ],
            'Label design & printing software' => [
                'Edition' => ['input' => 'dropdown'],
                'License type' => ['input' => 'buttons'],
                'Deployment' => ['default' => ['Windows desktop']],
                'Interface language' => ['default' => ['Russian', 'English']],
                'Delivery' => ['input' => 'buttons', 'default' => 'Electronic licence key'],
                'Support / maintenance included' => ['input' => 'buttons'],
            ],
        ];
    }

    public static function apply(): void
    {
        foreach (static::settings() as $categoryName => $parameters) {
            $category = Category::where('name->en', $categoryName)->first();

            if (! $category) {
                continue;
            }

            static::rfidToYesNo($category);

            foreach ($parameters as $parameterName => $setting) {
                $parameter = CategoryParameter::where('category_id', $category->id)->where('name->en', $parameterName)->first();

                if ($parameter) {
                    static::applyTo($category, $parameter, $setting);
                }
            }
        }
    }

    /** @param  array<string, mixed>  $setting */
    private static function applyTo(Category $category, CategoryParameter $parameter, array $setting): void
    {
        if ($parameter->type === 'select_single' && isset($setting['input'])) {
            $parameter->input_style = $setting['input'];
        }

        if ($parameter->type === 'number') {
            $parameter->default_number = is_numeric($setting['default'] ?? null) ? $setting['default'] : $parameter->default_number;
            $parameter->min_value = $setting['min'] ?? $parameter->min_value;
            $parameter->max_value = $setting['max'] ?? $parameter->max_value;
        }

        if ($parameter->type === 'text' && isset($setting['placeholder'])) {
            $parameter->placeholder = $setting['placeholder'];
        }

        $parameter->is_required = $setting['required'] ?? $parameter->is_required;
        $parameter->is_active = $setting['active'] ?? $parameter->is_active;

        if (isset($setting['show_when'])) {
            [$otherName, $optionName] = $setting['show_when'];

            $parameter->show_when_option_id = CategoryParameterOption::where('value->en', $optionName)
                ->whereIn('category_parameter_id', CategoryParameter::where('category_id', $category->id)->where('name->en', $otherName)->select('id'))
                ->value('id');
        }

        $parameter->save();

        if (in_array($parameter->type, ['select_single', 'select_multiple'], true) && array_key_exists('default', $setting)) {
            $defaults = array_map('strval', (array) $setting['default']);

            foreach ($parameter->options()->get() as $option) {
                $option->update(['is_default' => in_array((string) ($option->value['en'] ?? ''), $defaults, true)]);
            }
        }

        foreach ($setting['swatches'] ?? [] as $optionName => $colour) {
            $parameter->options()->where('value->en', $optionName)->update(['swatch' => $colour]);
        }
    }

    /**
     * RFID becomes a Yes / No question: "Built-in" is Yes, "Optional" and
     * "Not available" are No. Products keep their answer under the new name.
     */
    private static function rfidToYesNo(Category $category): void
    {
        $parameter = CategoryParameter::where('category_id', $category->id)->where('name->en', 'RFID')->first();
        $options = $parameter?->options()->get()->keyBy(fn (CategoryParameterOption $option) => $option->value['en'] ?? '');

        if (! $parameter || ! $options->has('Built-in') || ! $options->has('Not available')) {
            return;
        }

        $options['Built-in']->update(['value' => ['uz' => 'Ha', 'ru' => 'Да', 'en' => 'Yes'], 'sort_order' => 0]);
        $options['Not available']->update(['value' => ['uz' => "Yo'q", 'ru' => 'Нет', 'en' => 'No'], 'sort_order' => 1]);

        if ($optional = $options->get('Optional')) {
            $no = $options['Not available']->id;

            // A product has one RFID answer, so moving "Optional" to "No" can't collide.
            DB::table('product_parameter_value_options')->where('category_parameter_option_id', $optional->id)->update(['category_parameter_option_id' => $no]);
            $optional->delete();
        }
    }
}
