<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One writing job for Claude; see App\Services\Content\ContentWriter. */
#[Fillable(['kind', 'user_id', 'article_id', 'page_id', 'input', 'result', 'status', 'error', 'input_tokens', 'output_tokens', 'cost_micros', 'started_at', 'published_at', 'published_by'])]
class ContentTask extends Model
{
    protected function casts(): array
    {
        return [
            'input' => 'array',
            'result' => 'array',
            'started_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isWaiting(): bool
    {
        return in_array($this->status, ['queued', 'running'], true);
    }
}
