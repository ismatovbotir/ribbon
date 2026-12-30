<?php

use App\Support\UzbekRibbonTerm;
use Database\Seeders\ParameterInputSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Data only. (1) Loads the owner's 2026-12-30 decisions on how each category
 * parameter is asked and its default value. (2) Uzbek texts say "ribbon"
 * instead of "lenta": catalog names, articles, pages and bot replies. Page
 * addresses (slugs) and the bot's search keywords stay as they are, so no
 * link breaks and buyers who type "lenta" are still understood.
 */
return new class extends Migration
{
    private const UZBEK_TEXTS = [
        'categories' => ['name', 'description', 'meta_title', 'meta_description'],
        'category_parameters' => ['name'],
        'category_parameter_options' => ['value'],
        'articles' => ['title', 'excerpt', 'short_answer', 'faq', 'body'],
        'pages' => ['title', 'lead', 'body', 'meta_description'],
        'bot_answers' => ['reply', 'buttons'],
        'banners' => ['title'],
    ];

    public function up(): void
    {
        ParameterInputSeeder::apply();

        foreach (self::UZBEK_TEXTS as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            $columns = array_values(array_filter($columns, fn (string $column) => Schema::hasColumn($table, $column)));

            foreach (DB::table($table)->get(['id', ...$columns]) as $row) {
                $changes = [];

                foreach ($columns as $column) {
                    $decoded = is_string($row->{$column}) ? json_decode($row->{$column}, true) : null;

                    if (! is_array($decoded)) {
                        continue;
                    }

                    $fixed = UzbekRibbonTerm::fixTranslations($decoded);

                    if ($fixed !== $decoded) {
                        $changes[$column] = json_encode($fixed, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    }
                }

                if ($changes) {
                    DB::table($table)->where('id', $row->id)->update($changes);
                }
            }
        }
    }

    public function down(): void
    {
        // Data correction: nothing to restore.
    }
};
