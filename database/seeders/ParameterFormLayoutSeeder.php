<?php

namespace Database\Seeders;

use App\Models\CategoryParameter;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The order and grouping of fields in the seller's product form, per
 * category: what the product is first, then its size, the roll, and what it
 * fits. Categories and fields are found by English name; an unknown one is
 * skipped. Running it again puts the listed fields back in this layout.
 */
class ParameterFormLayoutSeeder extends Seeder
{
    /** category => group => fields, in form order */
    public const LAYOUT = [
        'Thermal transfer ribbons' => [
            'main' => ['Type', 'Colour', 'TTO'],
            'size' => ['Width', 'Length'],
            'roll' => ['Ink side', 'Core', 'Core width', 'Notch'],
            'compat' => ['Printhead type', 'Application / industry'],
        ],
        'TT labels' => [
            'main' => ['Material', 'Label colour', 'Adhesive', 'Liner colour', 'Print', 'RFID'],
            'size' => ['Width', 'Height', 'Gap', 'Labels across', 'Gap between labels in a row', 'Black mark', 'Shape'],
            'roll' => ['Labels per roll', 'Core', 'Roll outer diameter'],
            'compat' => ['Recommended ribbon type'],
        ],
        'Textile labels' => [
            'main' => ['Material', 'Colour', 'Edge', 'Printable sides', 'Wash resistance', 'RFID'],
            'size' => ['Width', 'Length', 'Weight'],
            'roll' => ['Core'],
            'compat' => ['Recommended ribbon type'],
        ],
        'Label printers' => [
            'main' => ['Class', 'Printhead type', 'Resolution', 'Max print width', 'Print speed'],
            'media' => ['Ribbon: max width', 'Ribbon: max length', 'Ribbon: core', 'Ribbon: ink side', 'Max media roll OD', 'Media core'],
            'connect' => ['Interfaces', 'Printer language / emulation'],
            'options' => ['Cutter', 'Peeler', 'Rewinder', 'RFID'],
        ],
        'Printheads & spare parts' => [
            'main' => ['Part type', 'Original / compatible', 'Resolution'],
            'compat' => ['Fits printer models'],
        ],
        'Barcode scanners' => [
            'main' => ['Form factor', 'Symbologies', 'RFID'],
            'connect' => ['Interfaces'],
        ],
        'PDA / mobile computers' => [
            'main' => ['Operating system', 'Screen size', 'Scanner', 'RFID'],
        ],
        'Accessories' => [
            'main' => ['Accessory type', 'Operation'],
            'size' => ['Max media width', 'Max roll OD'],
            'compat' => ['Fits', 'Fits printer models'],
        ],
        'Label design & printing software' => [
            'main' => ['Edition', 'Features', 'Interface language'],
            'license' => ['License type', 'Deployment', 'Printers licensed', 'Users / seats', 'Delivery', 'Support / maintenance included'],
        ],
    ];

    public function run(): void
    {
        static::apply();
    }

    public static function apply(): void
    {
        if (! Schema::hasColumn('category_parameters', 'group_code')) {
            return;
        }

        foreach (self::LAYOUT as $categoryName => $groups) {
            $categoryId = DB::table('categories')->where('name->en', $categoryName)->value('id');

            if (! $categoryId) {
                continue;
            }

            $position = 0;

            foreach ($groups as $group => $fields) {
                foreach ($fields as $field) {
                    DB::table('category_parameters')->where('category_id', $categoryId)->where('name->en', $field)
                        ->update(['group_code' => $group, 'form_order' => ++$position]);
                }
            }
        }

        static::labelsAcrossAsNumber();

        // Which ribbon suits a label comes from the compatibility table (label
        // material by ribbon type), so sellers are not asked for it again.
        DB::table('category_parameters')
            ->whereIn('category_id', DB::table('categories')->whereIn('name->en', ['TT labels', 'Textile labels'])->select('id'))
            ->where('name->en', 'Recommended ribbon type')
            ->update(['is_active' => false]);
    }

    /**
     * "Labels across" was a choice of 1 to 4; it becomes a typed number.
     * Products keep their answer: the chosen option's digit is stored as the
     * number.
     */
    private static function labelsAcrossAsNumber(): void
    {
        $parameters = DB::table('category_parameters')->where('code', CategoryParameter::CODE_LABEL_ACROSS)->where('type', 'select_single')->get();

        foreach ($parameters as $parameter) {
            DB::transaction(function () use ($parameter) {
                $digits = DB::table('category_parameter_options')->where('category_parameter_id', $parameter->id)->get()
                    ->mapWithKeys(fn ($option) => [$option->id => (int) (json_decode($option->value, true)['en'] ?? 0)]);

                foreach (DB::table('product_parameter_values')->where('category_parameter_id', $parameter->id)->get() as $value) {
                    $optionId = DB::table('product_parameter_value_options')->where('product_parameter_value_id', $value->id)->value('category_parameter_option_id');
                    $number = $digits[$optionId] ?? 0;

                    DB::table('product_parameter_value_options')->where('product_parameter_value_id', $value->id)->delete();

                    $number > 0
                        ? DB::table('product_parameter_values')->where('id', $value->id)->update(['value_number' => $number])
                        : DB::table('product_parameter_values')->where('id', $value->id)->delete();
                }

                DB::table('category_parameter_options')->where('category_parameter_id', $parameter->id)->delete();
                DB::table('category_parameters')->where('id', $parameter->id)->update([
                    'type' => 'number', 'input_style' => null, 'unit' => null, 'min_value' => 1, 'max_value' => 10,
                ]);
            });
        }
    }
}
