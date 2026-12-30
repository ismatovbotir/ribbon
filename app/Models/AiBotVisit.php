<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Support\Facades\DB;

/** One AI bot's reads of one page on one day; see App\Support\AiBots. Kept for 90 days. */
#[Fillable(['bot', 'path', 'day', 'hits', 'last_at'])]
class AiBotVisit extends Model
{
    use Prunable;

    public const KEEP_DAYS = 90;

    public $timestamps = false;

    protected function casts(): array
    {
        return ['day' => 'date', 'last_at' => 'datetime'];
    }

    public static function record(string $bot, string $path): void
    {
        static::upsert(
            [['bot' => $bot, 'path' => mb_substr($path, 0, 191), 'day' => now()->toDateString(), 'hits' => 1, 'last_at' => now()]],
            ['bot', 'path', 'day'],
            ['hits' => DB::raw('ai_bot_visits.hits + 1'), 'last_at' => now()],
        );
    }

    public function prunable(): Builder
    {
        return static::where('day', '<', now()->subDays(self::KEEP_DAYS)->toDateString());
    }
}
