<?php

namespace Database\Seeders;

use App\Models\CategoryParameter;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * The PDA / mobile computer form (owner, 2027-01-01), laid out like the
 * scanner form: one section, select lists, three fields to a row.
 *  - every PDA sold here runs Android, so "Operating system" is switched
 *    off and the Android version is asked instead;
 *  - the device type: touch screen with a keypad, full touch, or gun-grip
 *    (the industrial kind with a pistol handle);
 *  - RAM and storage, each from a list;
 *  - the built-in scanner reads 2D or 2D AI. "1D" and "None" are removed,
 *    unless a product already listed uses one of them.
 * Fields added here are required; a PDA listed earlier is asked for them
 * when its specifications are next saved. Safe to run again.
 */
class PdaFormSeeder extends Seeder
{
    public const CATEGORY = 'PDA / mobile computers';

    /** group => fields, in form order */
    public const LAYOUT = [
        'main' => ['Form factor', 'Android version', 'Screen size', 'RAM', 'Storage', 'Scanner', 'RFID', ScannerFormSeeder::RUGGED],
    ];

    public const TYPES = [
        ['Touch screen + keypad', 'Экран + клавиатура', 'Ekran + klaviatura'],
        ['Full touch', 'Полносенсорный', "To'liq sensorli"],
        ['Gun-grip (industrial)', 'С рукояткой (промышленный)', 'Dastali (sanoat)'],
    ];

    public const ANDROID_VERSIONS = [8, 9, 10, 11, 12, 13, 14, 15, 16];

    public const RAM_GB = [2, 3, 4, 6, 8, 12, 16];

    public const STORAGE_GB = [16, 32, 64, 128, 256, 512];

    /** Scanner answers that are no longer offered. */
    public const OLD_SCANNERS = ['1D', 'None'];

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
        $list = ['is_required' => true, 'input_style' => CategoryParameter::INPUT_DROPDOWN];
        $same = fn (array $values, string $before = '', string $after = '') => array_map(fn ($value) => array_fill(0, 3, $before.$value.$after), $values);

        $fields()->where('name->en', 'Operating system')->update(['is_active' => false, 'group_code' => 'extra']);

        ScannerFormSeeder::field($categoryId, ['Form factor', 'Тип', 'Turi'], 'select_single', $list, self::TYPES);
        ScannerFormSeeder::field($categoryId, ['Android version', 'Версия Android', 'Android versiyasi'], 'select_single', $list, $same(self::ANDROID_VERSIONS, 'Android '));
        ScannerFormSeeder::field($categoryId, ['RAM', 'Оперативная память', 'Operativ xotira'], 'select_single', $list, $same(self::RAM_GB, '', ' GB'));
        ScannerFormSeeder::field($categoryId, ['Storage', 'Встроенная память', 'Ichki xotira'], 'select_single', $list, $same(self::STORAGE_GB, '', ' GB'));
        ScannerFormSeeder::tickBox($categoryId, ScannerFormSeeder::RUGGED_NAME);

        static::scanner($fields()->where('name->en', 'Scanner')->value('id'));

        ScannerFormSeeder::layOut($categoryId, self::LAYOUT);
    }

    /** A list of 2D and 2D AI; an old answer goes only when no product has it. */
    private static function scanner(?int $parameterId): void
    {
        if (! $parameterId) {
            return;
        }

        DB::table('category_parameters')->where('id', $parameterId)->update(['input_style' => CategoryParameter::INPUT_DROPDOWN]);
        ScannerFormSeeder::option($parameterId, ['2D AI', '2D AI', '2D AI']);

        $old = DB::table('category_parameter_options')->where('category_parameter_id', $parameterId)->whereIn('value->en', self::OLD_SCANNERS)->pluck('id');

        foreach ($old as $optionId) {
            if (! DB::table('product_parameter_value_options')->where('category_parameter_option_id', $optionId)->exists()) {
                DB::table('category_parameter_options')->where('id', $optionId)->delete();
            }
        }
    }
}
