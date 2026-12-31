<?php

namespace Database\Seeders;

use App\Models\CategoryParameter;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * The colour of a textile label is picked with a colour picker and stored
 * as its code, #RRGGBB (owner, 2026-12-31); before, it was one of a few
 * named colours. Each product keeps its colour: the code of the name it had.
 * A product whose colour was "Other" has none until the seller picks one.
 * Safe to run again.
 */
class TextileColourPickerSeeder extends Seeder
{
    public function run(): void
    {
        static::apply();
    }

    public static function apply(): void
    {
        $parameters = DB::table('category_parameters')->where('code', CategoryParameter::CODE_TEXTILE_COLOUR)->where('type', 'select_single')->get();

        foreach ($parameters as $parameter) {
            DB::transaction(function () use ($parameter) {
                $codes = DB::table('category_parameter_options')->where('category_parameter_id', $parameter->id)->get()
                    ->mapWithKeys(fn ($option) => [$option->id => preg_match(CategoryParameter::COLOUR_PATTERN, (string) $option->swatch) ? strtoupper($option->swatch) : null]);

                foreach (DB::table('product_parameter_values')->where('category_parameter_id', $parameter->id)->get() as $value) {
                    $optionId = DB::table('product_parameter_value_options')->where('product_parameter_value_id', $value->id)->value('category_parameter_option_id');
                    $code = $codes[$optionId] ?? null;

                    DB::table('product_parameter_value_options')->where('product_parameter_value_id', $value->id)->delete();

                    $code
                        ? DB::table('product_parameter_values')->where('id', $value->id)->update(['value_text' => $code])
                        : DB::table('product_parameter_values')->where('id', $value->id)->delete();
                }

                DB::table('category_parameter_options')->where('category_parameter_id', $parameter->id)->delete();
                // A colour code can't be a catalog filter.
                DB::table('category_parameters')->where('id', $parameter->id)->update([
                    'type' => 'text', 'input_style' => CategoryParameter::INPUT_COLOUR, 'is_filterable' => false,
                ]);
            });
        }
    }
}
