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
    'page', 'utm', 'referrer', 'messages_count', 'ai_turns', 'last_message_at',
])]
class ChatSession extends Model
{
    public const CHANNELS = ['web', 'telegram'];

    public const STATES = ['awaiting_name', 'awaiting_phone', 'active'];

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
}
