<?php

namespace App\Support;

use App\Models\Category;
use App\Models\CategoryParameter;
use App\Models\Product;
use App\Models\Seller;
use Illuminate\Database\Eloquent\Collection;

/**
 * The roll unit of a TT label (owner, 2026-12-31). A label always has two
 * units, pcs and roll, and the roll's quantity is not typed: it is the
 * "Labels per roll" answer (which counts rows) times the labels in a row.
 * The roll's price, left empty, is the pcs price times that quantity.
 *
 * Applies to any category that has the "Labels per roll" field; other
 * categories keep their freely added units.
 */
class LabelRoll
{
    /**
     * Pieces in one roll, from a form's values (keyed by parameter id). Null
     * when the category has no such field or it is not filled in yet.
     *
     * @param  array<int, mixed>  $values
     */
    public static function qty(?Category $category, array $values): ?int
    {
        $perRoll = $category?->parameters->firstWhere('code', CategoryParameter::CODE_LABEL_PER_ROLL);

        if (! $perRoll || ! is_numeric($values[$perRoll->id] ?? null) || (int) $values[$perRoll->id] < 1) {
            return null;
        }

        $across = $category->parameters->firstWhere('code', CategoryParameter::CODE_LABEL_ACROSS);
        $columns = $across && is_numeric($values[$across->id] ?? null) ? max(1, (int) $values[$across->id]) : 1;

        return (int) $values[$perRoll->id] * $columns;
    }

    /** Whether the category's products always carry a roll unit. */
    public static function appliesTo(?Category $category): bool
    {
        return (bool) $category?->parameters->contains('code', CategoryParameter::CODE_LABEL_PER_ROLL);
    }

    /** Pieces in one roll of a saved product. */
    public static function qtyOf(Product $product): ?int
    {
        $values = $product->parameterValues()->whereNotNull('value_number')->pluck('value_number', 'category_parameter_id')->all();

        return self::qty($product->category, $values);
    }

    /**
     * Gives the product its roll unit, or brings the roll's quantity in line
     * with the specifications. A roll price the seller typed is kept; one that
     * was simply pcs price × quantity follows the new quantity.
     */
    public static function sync(Product $product): void
    {
        $qty = self::qtyOf($product);

        if ($qty === null) {
            return;
        }

        $pcsPrice = (float) $product->prices()->where('unit', 'pcs')->value('price');
        $roll = $product->prices()->where('unit', 'roll')->first();

        if (! $roll) {
            $product->prices()->create(['unit' => 'roll', 'qty_in_pcs' => $qty, 'price' => round($pcsPrice * $qty, 2), 'is_vitrin' => false]);
        } elseif ((int) $roll->qty_in_pcs !== $qty) {
            $wasCalculated = abs((float) $roll->price - $pcsPrice * (int) $roll->qty_in_pcs) < 0.01;
            [$moqQuantity, $moqUnit] = $product->moqInUnit();

            $roll->update(['qty_in_pcs' => $qty] + ($wasCalculated ? ['price' => round($pcsPrice * $qty, 2)] : []));

            // A minimum order given in rolls stays that many rolls.
            if ($moqUnit === 'roll') {
                $product->setMoq($moqQuantity, 'roll');
            }
        }

        $product->unsetRelation('prices');
    }

    /**
     * The seller's labels that have no roll unit yet (added before it became
     * automatic), so the seller can be told and sent to each one.
     *
     * @return Collection<int, Product>
     */
    public static function missing(Seller $seller): Collection
    {
        return $seller->products()
            ->whereIn('category_id', CategoryParameter::where('code', CategoryParameter::CODE_LABEL_PER_ROLL)->where('is_active', true)->select('category_id'))
            ->whereDoesntHave('prices', fn ($query) => $query->where('unit', 'roll'))
            ->orderBy('name')
            ->limit(50)
            ->get(['id', 'name', 'category_id', 'seller_id']);
    }
}
