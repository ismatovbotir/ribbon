<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One transcript line of a ChatSession (text only). Contains buyer PII: Super Admin only. */
#[Fillable(['chat_session_id', 'from', 'text', 'matched_by', 'created_at'])]
class ChatMessage extends Model
{
    public const UPDATED_AT = null;

    public const FROMS = ['user', 'bot', 'ai', 'staff'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(ChatSession::class, 'chat_session_id');
    }
}
