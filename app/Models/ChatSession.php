<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A registered consultant chat (website or Telegram). Buyer PII (name,
 * surname, phone, Telegram chat id, transcript): Super Admin only, and never
 * part of anything sent to the AI.
 */
#[Fillable([
    'uuid', 'channel', 'first_name', 'surname', 'phone', 'locale', 'telegram_chat_id', 'state',
    'page', 'utm', 'referrer', 'messages_count', 'ai_turns', 'last_message_at', 'profile', 'pending', 'greeted_at',
])]
class ChatSession extends Model
{
    public const CHANNELS = ['web', 'telegram'];

    public const STATES = ['awaiting_name', 'awaiting_phone', 'active'];

    public const PROFILE_KEYS = ['business_type', 'labels', 'printer', 'purpose', 'volume', 'environment', 'equipment', 'other'];

    private const PROFILE_VALUE_MAX = 120;

    private const PROFILE_OTHER_MAX = 80;

    protected static function booted(): void
    {
        static::creating(function (ChatSession $session) {
            $session->uuid ??= (string) Str::uuid();
        });
    }

    protected function casts(): array
    {
        return [
            'utm' => 'array',
            'messages_count' => 'integer',
            'ai_turns' => 'integer',
            'last_message_at' => 'datetime',
            'profile' => 'array',
            'pending' => 'array',
            'greeted_at' => 'datetime',
        ];
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class)->orderBy('id');
    }

    public function isActive(): bool
    {
        return $this->state === 'active';
    }

    /** "First Surname", as stored on a lead / hand-off message. */
    public function fullName(): string
    {
        return trim($this->first_name.' '.$this->surname);
    }

    /**
     * Append one transcript line (text only) and bump the counters.
     *
     * @param  'user'|'bot'|'ai'|'staff'  $from
     */
    public function appendTurn(string $from, string $text, ?string $matchedBy = null): ChatMessage
    {
        $message = $this->messages()->create([
            'from' => $from,
            'text' => mb_substr($text, 0, 4000),
            'matched_by' => $matchedBy !== null ? mb_substr($matchedBy, 0, 60) : null,
            'created_at' => now(),
        ]);

        $this->forceFill(['last_message_at' => now()])->save();
        $this->increment('messages_count');

        return $message;
    }

    /**
     * Merge what the buyer told the assistant into the stored profile: only
     * known keys, non-empty strings, each cut to 120 chars. Persists when the
     * session exists (a throwaway test-chat session stays in memory).
     *
     * @param  array<string, mixed>  $profile
     */
    public function mergeProfile(array $profile): void
    {
        $merged = (array) ($this->profile ?? []);

        foreach (self::PROFILE_KEYS as $key) {
            $value = $profile[$key] ?? null;

            if (! is_string($value)) {
                continue;
            }

            // One short plain line: no control characters or newlines.
            $value = trim(preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $value) ?? '');

            if ($value !== '') {
                $merged[$key] = mb_substr($value, 0, $key === 'other' ? self::PROFILE_OTHER_MAX : self::PROFILE_VALUE_MAX);
            }
        }

        if ($merged === (array) ($this->profile ?? [])) {
            return;
        }

        $this->profile = $merged;

        if ($this->exists) {
            $this->save();
        }
    }

    /** One line: "Business: Pharmacy; Labels: Paper". Empty when nothing is known. */
    public function profileSummary(string $locale): string
    {
        $parts = [];

        foreach (self::PROFILE_KEYS as $key) {
            $value = $this->profile[$key] ?? null;

            if (is_string($value) && $value !== '') {
                $parts[] = __('storefront.bot.profile_'.$key, [], $locale).': '.$value;
            }
        }

        return implode('; ', $parts);
    }
}
