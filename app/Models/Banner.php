<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

#[Fillable(['title', 'image_path', 'mobile_image_path', 'link_url', 'placement', 'category_id', 'sort_order', 'is_active', 'starts_at', 'ends_at', 'created_by', 'design'])]
class Banner extends Model
{
    /**
     * Themes of a banner the site draws itself. Each is a fixed motif drawn
     * in the banner's corner; nothing is generated or uploaded.
     */
    public const THEMES = ['plain', 'new_arrival', 'holiday', 'new_year', 'navruz'];

    /** Longest texts of a drawn banner, in characters. */
    public const DESIGN_LIMITS = ['headline' => 60, 'subline' => 110, 'cta' => 24];

    /** Drawn by the site from text (no uploaded picture). */
    public function isDesigned(): bool
    {
        // The headline is kept per language: one filled language is enough.
        return collect((array) ($this->design['headline'] ?? []))->contains(fn ($text) => filled($text));
    }

    /** One text of the design ('headline', 'subline', 'cta') in a language, with the default language as fallback. */
    public function designText(string $field, string $locale): string
    {
        $values = (array) ($this->design[$field] ?? []);

        return (string) ($values[$locale] ?? $values[config('ribbon.locales')[0]] ?? '');
    }

    public function designTheme(): string
    {
        $theme = (string) ($this->design['theme'] ?? 'plain');

        return in_array($theme, self::THEMES, true) ? $theme : 'plain';
    }

    protected static function booted(): void
    {
        static::deleted(function (Banner $banner) {
            Storage::disk('public')->delete(array_filter([$banner->image_path, $banner->mobile_image_path]));
        });
    }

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
            'title' => 'array',
            // Headline, subline and button text per language plus a theme: see designText().
            'design' => 'array',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    /**
     * The admin user who created this banner.
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * The category this banner is targeted to, if any. Null means
     * generic/sitewide (valid for every placement, and also a valid
     * "show on every category page" fallback for `category_top`).
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * Whether the banner should actually be shown right now. `is_active`
     * alone doesn't capture the scheduling window — this is the single
     * source of truth for combining it with `starts_at`/`ends_at`, so
     * admin UI and storefront code call this rather than re-deriving the
     * same date logic ad hoc. When both dates are null, the banner simply
     * follows `is_active`.
     */
    public function isCurrentlyLive(): bool
    {
        if (! $this->is_active) {
            return false;
        }

        if ($this->starts_at !== null && $this->starts_at->isFuture()) {
            return false;
        }

        if ($this->ends_at !== null && $this->ends_at->isPast()) {
            return false;
        }

        return true;
    }
}
