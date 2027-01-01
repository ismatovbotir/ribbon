<?php

namespace Database\Seeders;

use App\Models\CategoryParameter;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * The barcode scanner form (owner, 2026-12-31), laid out like the printer
 * form:
 *  - type and code types are chosen from a list. The types are Handheld,
 *    Presentation, Wearable and Industrial (the former "Fixed-mount", whose
 *    scanners keep their answer under the new name); the code types gain
 *    "2D AI";
 *  - interfaces gain "LAN (Ethernet)"; "Wireless (radio)" is named by its
 *    band, "2.4 GHz radio", and keeps its answers;
 *  - a "Rugged" tick box, not ticked to start with. Mobile computers (PDA)
 *    get the same tick box;
 *  - five fields in one section: type, code types, interfaces, RFID, rugged.
 * Everything new is optional, so scanners already listed stay valid.
 * Safe to run again.
 */
class ScannerFormSeeder extends Seeder
{
    public const CATEGORY = 'Barcode scanners';

    public const CONNECTION = 'Connection';

    /** Fields an earlier version of this form added and the owner dropped the same day. */
    public const DROPPED = [
        self::CONNECTION, 'Wireless range', 'Battery', 'Charging base included',
        'Reads from screens', 'Reads marking codes (DataMatrix)', 'Reads DPM codes',
        'Protection class', 'Drop resistance',
    ];

    public const RUGGED_NAME = [self::RUGGED, 'Защищённый', 'Mustahkam (himoyalangan)'];

    private const YES_NO = [['Yes', 'Да', 'Ha'], ['No', 'Нет', "Yo'q"]];

    /** group => fields, in form order */
    public const LAYOUT = [
        'main' => ['Form factor', 'Symbologies', 'Interfaces', 'RFID', self::RUGGED],
    ];

    public const RUGGED = 'Rugged';

    /** Mobile computers get the same "Rugged" tick box, at the end of their main fields. */
    public const PDA_CATEGORY = 'PDA / mobile computers';

    public const PDA_LAYOUT = PdaFormSeeder::LAYOUT;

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

        $fields()->where('type', 'select_single')->whereIn('name->en', ['Form factor', 'Symbologies'])
            ->update(['input_style' => CategoryParameter::INPUT_DROPDOWN]);

        static::types($fields()->where('name->en', 'Form factor')->value('id'));
        static::option($fields()->where('name->en', 'Symbologies')->value('id'), ['2D AI', '2D AI', '2D AI']);
        static::interfaces($fields()->where('name->en', 'Interfaces')->value('id'));

        // Fields asked for a few hours and dropped: switched off where they exist, their answers kept.
        $fields()->whereIn('name->en', self::DROPPED)->update(['is_active' => false, 'show_when_option_id' => null, 'group_code' => 'extra']);

        static::tickBox($categoryId, self::RUGGED_NAME);

        static::layOut($categoryId, self::LAYOUT);

        if ($pdaId = DB::table('categories')->where('name->en', self::PDA_CATEGORY)->value('id')) {
            static::tickBox($pdaId, self::RUGGED_NAME);
            static::layOut($pdaId, self::PDA_LAYOUT);
        }
    }

    /** @param  array<string, list<string>>  $layout  group => fields, in form order */
    public static function layOut(int $categoryId, array $layout): void
    {
        $position = 0;

        foreach ($layout as $group => $names) {
            foreach ($names as $name) {
                DB::table('category_parameters')->where('category_id', $categoryId)->where('name->en', $name)
                    ->update(['group_code' => $group, 'form_order' => ++$position]);
            }
        }
    }

    /** The scanner types, in the order of the list. */
    public const TYPES = [
        ['Handheld', 'Ручной', "Qo'lda"],
        ['Presentation', 'Настольный', 'Stol usti'],
        ['Wearable', 'Носимый', 'Taqiladigan'],
        ['Industrial', 'Промышленный', 'Sanoat'],
    ];

    /** "Fixed-mount" is renamed "Industrial", "Wearable" is added, and the list is put in order. */
    private static function types(?int $parameterId): void
    {
        if (! $parameterId) {
            return;
        }

        $options = fn () => DB::table('category_parameter_options')->where('category_parameter_id', $parameterId);

        if (! $options()->where('value->en', 'Industrial')->exists()) {
            $options()->where('value->en', 'Fixed-mount')->update(['value' => json_encode(['uz' => 'Sanoat', 'ru' => 'Промышленный', 'en' => 'Industrial'], JSON_UNESCAPED_UNICODE)]);
        }

        foreach (self::TYPES as $index => $type) {
            static::option($parameterId, $type);
            $options()->where('value->en', $type[0])->update(['sort_order' => $index]);
        }
    }

    /** The scanner interfaces, in the order of the list. */
    public const INTERFACES = [
        ['USB', 'USB', 'USB'],
        ['RS-232', 'RS-232', 'RS-232'],
        ['LAN (Ethernet)', 'LAN (Ethernet)', 'LAN (Ethernet)'],
        ['Bluetooth', 'Bluetooth', 'Bluetooth'],
        ['2.4 GHz radio', 'Радио 2,4 ГГц', '2,4 GGs radio'],
    ];

    /** "Wireless (radio)" is named by its band, "2.4 GHz radio"; LAN is added; the list is put in order. */
    private static function interfaces(?int $parameterId): void
    {
        if (! $parameterId) {
            return;
        }

        $options = fn () => DB::table('category_parameter_options')->where('category_parameter_id', $parameterId);

        if (! $options()->where('value->en', '2.4 GHz radio')->exists()) {
            $options()->where('value->en', 'Wireless (radio)')->update(['value' => json_encode(['uz' => '2,4 GGs radio', 'ru' => 'Радио 2,4 ГГц', 'en' => '2.4 GHz radio'], JSON_UNESCAPED_UNICODE)]);
        }

        foreach (self::INTERFACES as $index => $interface) {
            static::option($parameterId, $interface);
            $options()->where('value->en', $interface[0])->update(['sort_order' => $index]);
        }
    }

    /**
     * Adds a field once, found by its English name, and returns its id.
     *
     * @param  array{0: string, 1: string, 2: string}  $name  en, ru, uz
     * @param  array<string, mixed>  $settings
     * @param  list<array{0: string, 1: string, 2: string}>  $options
     */
    public static function field(int $categoryId, array $name, string $type, array $settings = [], array $options = [], ?int $default = null): int
    {
        $existing = DB::table('category_parameters')->where('category_id', $categoryId)->where('name->en', $name[0])->value('id');

        if ($existing) {
            return (int) $existing;
        }

        $parameterId = DB::table('category_parameters')->insertGetId($settings + [
            'category_id' => $categoryId,
            'name' => json_encode(['uz' => $name[2], 'ru' => $name[1], 'en' => $name[0]], JSON_UNESCAPED_UNICODE),
            'type' => $type,
            'is_required' => false,
            'is_filterable' => true,
            'sort_order' => ((int) DB::table('category_parameters')->where('category_id', $categoryId)->max('sort_order')) + 1,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($options as $index => $value) {
            static::option($parameterId, $value, $index === $default);
        }

        return $parameterId;
    }

    /**
     * One tick box: yes or no, not ticked to start with.
     *
     * @param  array{0: string, 1: string, 2: string}  $name
     * @param  array<string, mixed>  $settings
     */
    public static function tickBox(int $categoryId, array $name, array $settings = []): void
    {
        static::field($categoryId, $name, 'select_single', $settings + ['input_style' => CategoryParameter::INPUT_CHECKBOX], self::YES_NO, default: 1);
    }

    /**
     * Adds an answer to a field once.
     *
     * @param  array{0: string, 1: string, 2: string}  $value  en, ru, uz
     */
    public static function option(?int $parameterId, array $value, bool $isDefault = false): void
    {
        if (! $parameterId || DB::table('category_parameter_options')->where('category_parameter_id', $parameterId)->where('value->en', $value[0])->exists()) {
            return;
        }

        DB::table('category_parameter_options')->insert([
            'category_parameter_id' => $parameterId,
            'value' => json_encode(['uz' => $value[2], 'ru' => $value[1], 'en' => $value[0]], JSON_UNESCAPED_UNICODE),
            'sort_order' => ((int) DB::table('category_parameter_options')->where('category_parameter_id', $parameterId)->max('sort_order')) + 1,
            'is_default' => $isDefault,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
