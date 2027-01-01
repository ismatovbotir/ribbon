<?php

namespace Database\Seeders;

use App\Models\CategoryParameter;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The accessories form (owner, 2027-01-01): brand, model, type,
 * description and photos, nothing else.
 *  - the model is asked but may stay empty (a cable has none);
 *  - the seller may describe the product in free text;
 *  - the type stays a required list;
 *  - the five other fields are switched off, their answers kept.
 * Safe to run again.
 */
class AccessoryFormSeeder extends Seeder
{
    public const CATEGORY = 'Accessories';

    public const TYPE = 'Accessory type';

    /** Types added after the first list; "Other" stays last. */
    public const ADDED_TYPES = [
        ['Battery', 'Аккумулятор', 'Batareya'],
        ['Thermal printhead', 'Термоголовка', 'Termogolovka'],
        ['Cutter', 'Отрезчик', 'Kesgich'],
        ['Peeler', 'Отделитель', 'Ajratgich'],
    ];

    /** group => fields, in form order */
    public const LAYOUT = ['main' => [self::TYPE]];

    public const DROPPED = ['Operation', 'Max media width', 'Max roll OD', 'Fits', 'Fits printer models'];

    public function run(): void
    {
        static::apply();
    }

    public static function apply(): void
    {
        $categoryId = DB::table('categories')->where('name->en', self::CATEGORY)->value('id');

        if (! $categoryId || ! Schema::hasColumn('categories', 'asks_description')) {
            return;
        }

        DB::table('categories')->where('id', $categoryId)->update(['asks_model' => true, 'asks_description' => true]);

        $fields = fn () => DB::table('category_parameters')->where('category_id', $categoryId);

        $fields()->where('name->en', self::TYPE)->update(['input_style' => CategoryParameter::INPUT_DROPDOWN, 'is_required' => true, 'code' => CategoryParameter::CODE_ACCESSORY_TYPE]);

        // Battery, thermal printhead, cutter and peeler join the types (owner, 2027-01-01); "Other" stays last.
        $typeId = $fields()->where('name->en', self::TYPE)->value('id');

        foreach (self::ADDED_TYPES as $type) {
            ScannerFormSeeder::option($typeId, $type);
        }
        $last = (int) DB::table('category_parameter_options')->where('category_parameter_id', $typeId)->max('sort_order');
        DB::table('category_parameter_options')->where('category_parameter_id', $typeId)->where('value->en', 'Other')->update(['sort_order' => $last + 1]);

        foreach (self::DROPPED as $order => $name) {
            $fields()->where('name->en', $name)->update([
                'is_active' => false, 'show_when_option_id' => null, 'group_code' => 'extra', 'form_order' => $order + 1,
            ]);
        }

        ScannerFormSeeder::layOut($categoryId, self::LAYOUT);
    }
}
