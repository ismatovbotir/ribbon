<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A seller Owner's request to have the company's VAT status re-checked,
 * and the Super Admin's answer. Open while `answered_at` is empty.
 */
#[Fillable(['seller_id', 'requested_by', 'status_before', 'decision', 'reason', 'answered_by', 'answered_at'])]
class SellerVatRequest extends Model
{
    public const PAYER = 'payer';

    public const NOT_PAYER = 'not_payer';

    public const DECLINED = 'declined';

    public const DECISIONS = [self::PAYER, self::NOT_PAYER, self::DECLINED];

    public const REASON_MAX = 500;

    protected function casts(): array
    {
        return ['status_before' => 'boolean', 'answered_at' => 'datetime'];
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(Seller::class);
    }

    public function answeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'answered_by');
    }

    public function isOpen(): bool
    {
        return $this->answered_at === null;
    }
}
