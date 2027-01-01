<?php

namespace Database\Seeders;

use App\Models\CategoryParameter;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * The label printer form (owner, 2026-12-31):
 *  - class and resolution are chosen from a list instead of buttons;
 *  - a required "Print method", one answer from a list: thermal transfer
 *    (such a printer prints without a ribbon too) or direct thermal.
 *    Printers already listed are thermal transfer;
 *  - the ribbon fields and the printhead type show only for a printer that
 *    takes a ribbon, and the printhead type sits with them.
 *  - "Resolution" is "Tiniqlik" in Uzbek;
 *  - the ribbon's ink side (IN / OUT) is no longer asked: the field is
 *    switched off, the answers already given are kept.
 * Safe to run again.
 */
class PrinterFormSeeder extends Seeder
{
    public const CATEGORY = 'Label printers';

    public const PRINT_METHOD = 'Print method';

    public const THERMAL_TRANSFER = 'Thermal transfer';

    public const INK_SIDE = 'Ribbon: ink side';

    /** Asked only when the printer takes a ribbon. */
    public const RIBBON_FIELDS = ['Printhead type', 'Ribbon: max width', 'Ribbon: max length', 'Ribbon: core'];

    /** group => fields, in form order */
    public const LAYOUT = [
        'main' => ['Class', self::PRINT_METHOD, 'Resolution', 'Max print width', 'Print speed'],
        'media' => ['Printhead type', 'Ribbon: max width', 'Ribbon: max length', 'Ribbon: core', 'Max media roll OD', 'Media core'],
        'connect' => ['Interfaces', 'Printer language / emulation'],
        'options' => ['Cutter', 'Peeler', 'Rewinder', 'RFID'],
    ];

    public function run(): void
    {
        static::apply();
    }

    public static function apply(): void
    {
        $categoryId = DB::table('categories')->where('name->en', self::CATEGORY)->value('id');

        if (! $categoryId) {
            return;
        }

        $fields = fn () => DB::table('category_parameters')->where('category_id', $categoryId);

        $fields()->where('type', 'select_single')->whereIn('name->en', ['Class', 'Resolution'])
            ->update(['input_style' => CategoryParameter::INPUT_DROPDOWN]);

        $thermalTransferId = static::printMethod($categoryId);

        $fields()->whereIn('name->en', self::RIBBON_FIELDS)->update(['show_when_option_id' => $thermalTransferId]);

        // Uzbek for "Resolution" is "Tiniqlik" (owner), on printers and printheads alike.
        foreach (DB::table('category_parameters')->where('name->en', 'Resolution')->where('name->uz', 'Rezolyutsiya')->get() as $resolution) {
            DB::table('category_parameters')->where('id', $resolution->id)->update([
                'name' => json_encode(['uz' => 'Tiniqlik'] + json_decode($resolution->name, true), JSON_UNESCAPED_UNICODE),
            ]);
        }

        $fields()->where('name->en', self::INK_SIDE)->update(['is_active' => false, 'group_code' => 'media']);

        $position = 0;

        foreach (self::LAYOUT as $group => $names) {
            foreach ($names as $name) {
                $fields()->where('name->en', $name)->update(['group_code' => $group, 'form_order' => ++$position]);
            }
        }
    }

    /**
     * The field was tick boxes for a few hours: it becomes one answer from a
     * list. A printer with both ticked takes a ribbon, so it stays thermal
     * transfer.
     */
    private static function askOnce(int $parameterId, int $thermalTransferId): void
    {
        if (DB::table('category_parameters')->where('id', $parameterId)->value('type') !== 'select_multiple') {
            return;
        }

        $both = DB::table('product_parameter_value_options')->where('category_parameter_option_id', $thermalTransferId)->select('product_parameter_value_id');

        DB::table('product_parameter_value_options')
            ->whereIn('product_parameter_value_id', DB::table('product_parameter_values')->where('category_parameter_id', $parameterId)->select('id'))
            ->whereIn('product_parameter_value_id', $both)
            ->where('category_parameter_option_id', '!=', $thermalTransferId)
            ->delete();

        DB::table('category_parameters')->where('id', $parameterId)
            ->update(['type' => 'select_single', 'input_style' => CategoryParameter::INPUT_DROPDOWN]);
    }

    /** Adds the "Print method" field once and returns its "Thermal transfer" option. */
    private static function printMethod(int $categoryId): int
    {
        $parameterId = DB::table('category_parameters')->where('category_id', $categoryId)->where('name->en', self::PRINT_METHOD)->value('id');

        if (! $parameterId) {
            $parameterId = DB::table('category_parameters')->insertGetId([
                'category_id' => $categoryId,
                'name' => json_encode(['uz' => 'Chop etish usuli', 'ru' => 'Способ печати', 'en' => self::PRINT_METHOD], JSON_UNESCAPED_UNICODE),
                'type' => 'select_single',
                'input_style' => CategoryParameter::INPUT_DROPDOWN,
                'is_required' => true,
                'is_filterable' => true,
                'sort_order' => ((int) DB::table('category_parameters')->where('category_id', $categoryId)->max('sort_order')) + 1,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $options = [
                ['uz' => 'Termotransfer', 'ru' => 'Термотрансферная', 'en' => self::THERMAL_TRANSFER],
                ['uz' => "To'g'ridan-to'g'ri termal", 'ru' => 'Прямая термопечать', 'en' => 'Direct thermal'],
            ];

            foreach ($options as $index => $value) {
                DB::table('category_parameter_options')->insert([
                    'category_parameter_id' => $parameterId,
                    'value' => json_encode($value, JSON_UNESCAPED_UNICODE),
                    'sort_order' => $index,
                    'is_default' => $index === 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        $thermalTransferId = (int) DB::table('category_parameter_options')->where('category_parameter_id', $parameterId)
            ->where('value->en', self::THERMAL_TRANSFER)->value('id');

        static::askOnce($parameterId, $thermalTransferId);

        // Every printer listed before the field existed takes a ribbon.
        $answered = DB::table('product_parameter_values')->where('category_parameter_id', $parameterId)->select('product_id');

        foreach (DB::table('products')->where('category_id', $categoryId)->whereNotIn('id', $answered)->pluck('id') as $productId) {
            $valueId = DB::table('product_parameter_values')->insertGetId([
                'product_id' => $productId, 'category_parameter_id' => $parameterId, 'created_at' => now(), 'updated_at' => now(),
            ]);

            DB::table('product_parameter_value_options')->insert([
                'product_parameter_value_id' => $valueId, 'category_parameter_option_id' => $thermalTransferId, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $thermalTransferId;
    }
}
