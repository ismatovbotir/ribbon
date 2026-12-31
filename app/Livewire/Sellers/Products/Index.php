<?php

namespace App\Livewire\Sellers\Products;

use App\Livewire\Concerns\AuthorizesSeller;
use App\Models\Category;
use App\Models\Product;
use App\Models\Seller;
use App\Services\SubscriptionService;
use App\Support\LabelRoll;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The seller's own products. Without a category it is "All products": one
 * list across categories with search and sorting, and no Create button. With
 * a category (the side menu links each one) it lists that category, with its
 * Create button: a product is always created from its category.
 *
 * Paid categories are "locked" for a lapsed seller: no Create button, and
 * Create refuses them via SubscriptionService::canListIn(). Existing products
 * there stay visible and editable (CLAUDE.md).
 *
 * Everything is scoped via Seller::products(), so another seller's catalog
 * is never reachable from here (see also Edit::mount()'s 404 guard).
 */
class Index extends Component
{
    use AuthorizesSeller;
    use WithPagination;

    private const SORTABLE = ['name', 'status', 'created_at'];

    /**
     * The category being listed, from the address (/seller/products/{slug});
     * empty or unknown = all products.
     */
    public ?int $open = null;

    public function mount(?string $category = null): void
    {
        if ($category !== null) {
            $found = Category::findBySlugOrId($category);
            abort_if($found === null, 404);

            $this->open = $found->id;

            return;
        }

        // Old links (?category=3) go to the category's own address.
        if (request()->routeIs('seller.products.index') && ($old = Category::find(request()->integer('category')))) {
            $this->redirect($old->sellerProductsUrl(), navigate: true);
        }
    }

    #[Url(as: 'q', history: true)]
    public string $search = '';

    #[Url(as: 'sort', history: true)]
    public string $sortField = 'created_at';

    #[Url(as: 'dir', history: true)]
    public string $sortDirection = 'desc';

    public function seller(): Seller
    {
        return Auth::user()->sellerOrFail();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function sortBy(string $field): void
    {
        if (! in_array($field, self::SORTABLE, true)) {
            return;
        }

        $this->sortDirection = $this->sortField === $field && $this->sortDirection === 'asc' ? 'desc' : 'asc';
        $this->sortField = $field;
        $this->resetPage();
    }

    public function render(SubscriptionService $subscriptions)
    {
        $seller = $this->seller();

        $counts = $this->countsByCategory($seller);

        // Active categories, plus any inactive one the seller still has
        // products in, so those products never become unreachable.
        $categories = Category::query()
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $counts->keys()))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $canList = $categories->mapWithKeys(fn (Category $c) => [$c->id => $subscriptions->canListIn($seller, $c)]);

        // Keeps the address in step with what is shown.
        $category = $this->open ? $categories->firstWhere('id', $this->open) : null;

        // Sort and search values come from the address: only known ones are used.
        $sortField = in_array($this->sortField, self::SORTABLE, true) ? $this->sortField : 'created_at';
        $sortDirection = $this->sortDirection === 'asc' ? 'asc' : 'desc';
        $search = trim($this->search);

        $products = $seller->products()
            ->when($category, fn ($query) => $query->where('category_id', $category->id))
            ->when($search !== '', fn ($query) => $query->where(fn ($q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('article', 'like', "%{$search}%")
                ->orWhere('erp_code', 'like', "%{$search}%")))
            ->with(['brand', 'category'])
            // Only the vitrin row is needed for the list column.
            ->with(['prices' => fn ($query) => $query->where('is_vitrin', true)])
            ->orderBy($sortField, $sortDirection)
            ->orderByDesc('id')
            ->paginate(20);

        $hiddenIds = Product::query()
            ->whereIn('id', $products->getCollection()->modelKeys())
            ->hiddenBySubscription()
            ->pluck('id')
            ->flip();

        return view('livewire.sellers.products.index', [
            'category' => $category,
            'sortField' => $sortField,
            'sortDirection' => $sortDirection,
            'counts' => $counts,
            // Labels added before the roll unit became automatic: the seller is told, with a link to each.
            // Ribbons and labels listed before the article was asked.
            'missingArticle' => Product::missingArticle($seller),
            'missingRoll' => LabelRoll::missing($seller),
            'canList' => $canList,
            'products' => $products,
            'hiddenIds' => $hiddenIds,
            'locale' => app()->getLocale(),
            'fallbackLocale' => config('ribbon.locales')[0],
        ])->layout('layouts.seller', [
            'title' => __('sellers.products.index.title'),
            'breadcrumb' => [
                ['label' => __('sellers.nav.products')],
            ],
        ]);
    }

    /**
     * Per-category totals for the section headers: all products, pending,
     * rejected, and approved-but-hidden-by-subscription. Two grouped queries.
     *
     * @return Collection<int, array{total: int, pending: int, rejected: int, hidden: int}>
     */
    private function countsByCategory(Seller $seller): Collection
    {
        $rows = $seller->products()
            ->toBase()
            ->selectRaw('category_id')
            ->selectRaw('count(*) as total')
            ->selectRaw("sum(case when status = 'pending' then 1 else 0 end) as pending")
            ->selectRaw("sum(case when status = 'rejected' then 1 else 0 end) as rejected")
            ->groupBy('category_id')
            ->get();

        $hidden = Product::query()
            ->where('seller_id', $seller->id)
            ->hiddenBySubscription()
            ->toBase()
            ->selectRaw('category_id, count(*) as hidden')
            ->groupBy('category_id')
            ->pluck('hidden', 'category_id');

        return $rows->mapWithKeys(fn ($row) => [(int) $row->category_id => [
            'total' => (int) $row->total,
            'pending' => (int) $row->pending,
            'rejected' => (int) $row->rejected,
            'hidden' => (int) ($hidden[$row->category_id] ?? 0),
        ]]);
    }
}
