<?php

namespace App\Models;

use App\Jobs\NotifySellerOfDecision;
use App\Jobs\NotifySellerOfVatAnswer;
use App\Jobs\NotifyTelegramOfNewSeller;
use App\Jobs\NotifyTelegramOfVatRequest;
use Illuminate\Database\Eloquent\Attributes\Boot;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

#[Fillable(['name', 'director', 'address', 'map_url', 'country_id', 'region_id', 'city_id', 'vat_number', 'phone', 'logo_path', 'is_vat_payer', 'vat_reg_code', 'district_code', 'branches', 'payment_methods', 'warranty_info', 'status', 'approved_by', 'approved_at', 'rejected_reason', 'subscription_paid_until'])]
class Seller extends Model
{
    public const PAYMENT_METHODS = ['transfer', 'cash', 'card', 'installments'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'approved_at' => 'datetime',
            'is_vat_payer' => 'boolean',
            'about_moderated_at' => 'datetime',
            'branches' => 'array',
            'payment_methods' => 'array',
            'subscription_paid_until' => 'date:Y-m-d',
            'free_period_eligible' => 'boolean',
            'free_period_starts_on' => 'date:Y-m-d',
        ];
    }

    /**
     * Every Seller row is created `pending` by construction (see
     * register()) — notify staff on Telegram unconditionally whenever a new
     * one shows up, no extra status check needed. Sent after the
     * registration transaction commits, so the owner account is already
     * attached (and a rolled-back sign-up sends nothing).
     */
    #[Boot]
    protected static function bootSeller(): void
    {
        // Every company gets an address for its public page.
        // The company's logo is its own brand's logo.
        static::saved(function (Seller $seller) {
            if ($seller->wasChanged('logo_path')) {
                Brand::where('seller_id', $seller->id)->update(['logo_path' => $seller->logo_path]);
            }
        });

        static::saving(function (Seller $seller) {
            if (blank($seller->slug) && filled($seller->name)) {
                $seller->slug = static::uniqueSlug($seller->name, $seller->id);
            }
        });

        static::created(function (Seller $seller) {
            DB::afterCommit(fn () => NotifyTelegramOfNewSeller::dispatch($seller));
        });
    }

    /** Words that are other pages under /sellers. */
    private const RESERVED_SLUGS = ['register'];

    public const ABOUT_MAX = 1500;

    /** Columns a buyer may sort the public list by, each with its first direction. */
    public const DIRECTORY_SORTS = ['name' => 'asc', 'region' => 'asc', 'products' => 'desc'];

    public static function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'company';
        $slug = $base;

        for ($n = 2; in_array($slug, self::RESERVED_SLUGS, true) || static::where('slug', $slug)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists(); $n++) {
            $slug = "{$base}-{$n}";
        }

        return $slug;
    }

    /**
     * Companies buyers may browse: approved and with at least one product on
     * the storefront right now. The one rule for the public sellers list, the
     * sitemap, llms.txt and any later front end.
     */
    public function scopeListedOnStorefront(Builder $query): Builder
    {
        return $query
            ->where($query->qualifyColumn('status'), 'approved')
            ->whereNotNull($query->qualifyColumn('slug'))
            ->whereHas('products', fn (Builder $products) => $products->visibleOnStorefront());
    }

    /** Adds `visible_products_count`: what buyers can see of this company now. */
    public function scopeWithVisibleProductsCount(Builder $query): Builder
    {
        return $query->withCount(['products as visible_products_count' => fn (Builder $products) => $products->visibleOnStorefront()]);
    }

    /**
     * The list in the order a buyer asked for (DIRECTORY_SORTS); anything
     * else gives the default inStorefrontOrder(), which also breaks ties.
     */
    public function scopeSortedForDirectory(Builder $query, string $sort, string $direction): Builder
    {
        if (! isset(self::DIRECTORY_SORTS[$sort]) || ! in_array($direction, ['asc', 'desc'], true)) {
            return $query->inStorefrontOrder();
        }

        if ($sort === 'name') {
            $query->orderByRaw('lower('.$query->getGrammar()->wrap($query->qualifyColumn('name')).') '.$direction);
        } elseif ($sort === 'region') {
            // By region, then city. Every company has a region (the column is required).
            $query->orderBy(self::localizedName(Region::query()->whereColumn('regions.id', 'sellers.region_id')), $direction)
                ->orderBy(self::localizedName(City::query()->whereColumn('cities.id', 'sellers.city_id')), $direction);
        } else {
            $query->orderBy('visible_products_count', $direction);
        }

        return $query->inStorefrontOrder();
    }

    /** Selects a place's name in the current language, or in the default one where it is missing. */
    private static function localizedName(Builder $place): Builder
    {
        $grammar = $place->getQuery()->getGrammar();
        $locales = config('ribbon.locales');
        $locale = in_array(app()->getLocale(), $locales, true) ? app()->getLocale() : $locales[0];

        return $place->selectRaw('coalesce('.$grammar->wrap('name->'.$locale).', '.$grammar->wrap('name->'.$locales[0]).')');
    }

    /**
     * The public list order: most visible products first, ties by the
     * earliest approval. Never paid or set by hand. Adds `visible_products_count`.
     */
    public function scopeInStorefrontOrder(Builder $query): Builder
    {
        return $query
            ->withVisibleProductsCount()
            ->orderByDesc('visible_products_count')
            ->orderBy($query->qualifyColumn('approved_at'))
            ->orderBy($query->qualifyColumn('id'));
    }

    /** The public page, shown only while the company is approved. */
    public function publicUrl(): ?string
    {
        return $this->status === 'approved' && filled($this->slug)
            ? route('storefront.sellers.show', ['sellerSlug' => $this->slug])
            : null;
    }

    /**
     * The seller's "about the company" text: plain text that waits for
     * staff. The approved text stays public while a new one is waiting.
     * An empty text removes it at once (nothing to moderate).
     */
    /** Longest own brand name. */
    public const BRAND_NAME_MAX = 60;

    /**
     * The brand this company sells under in categories that allow a seller's
     * own brand (Category::allows_seller_brand): the brand name it entered,
     * or the company name when it entered none. Kept as a brand row owned by
     * the company, created on first use and renamed with it. Null when the
     * name is already another brand's (a company cannot take "Zebra").
     */
    public function ownBrand(): ?Brand
    {
        $name = trim((string) ($this->brand_name ?: $this->name));
        $brand = Brand::where('seller_id', $this->id)->first();

        if ($name === '' || Brand::where('name', $name)->where(fn ($q) => $q->whereNull('seller_id')->orWhere('seller_id', '!=', $this->id))->exists()) {
            return $brand;
        }

        // The company's logo is its brand's logo.
        if (! $brand) {
            return Brand::create(['name' => $name, 'seller_id' => $this->id, 'logo_path' => $this->logo_path]);
        }

        if ($brand->name !== $name || $brand->logo_path !== $this->logo_path) {
            $brand->update(['name' => $name, 'logo_path' => $this->logo_path]);
        }

        return $brand;
    }

    /** The own brand's id for a category, or null when that category has no seller brands. */
    public function ownBrandIdFor(?Category $category): ?int
    {
        return $category?->allows_seller_brand ? $this->ownBrand()?->id : null;
    }

    public function submitAbout(string $text): void
    {
        $text = trim($text);

        if ($text === '') {
            $this->forceFill(['about' => null, 'about_pending' => null, 'about_rejected_reason' => null])->save();

            return;
        }

        if ($text === $this->about) {
            $this->forceFill(['about_pending' => null, 'about_rejected_reason' => null])->save();

            return;
        }

        $this->forceFill(['about_pending' => $text, 'about_rejected_reason' => null])->save();
    }

    public function approveAbout(User $admin): void
    {
        if ($this->about_pending === null) {
            return;
        }

        $this->forceFill([
            'about' => $this->about_pending,
            'about_pending' => null,
            'about_rejected_reason' => null,
            'about_moderated_by' => $admin->id,
            'about_moderated_at' => now(),
        ])->save();
    }

    public function rejectAbout(User $admin, string $reason): void
    {
        if ($this->about_pending === null) {
            return;
        }

        $this->forceFill([
            'about_pending' => null,
            'about_rejected_reason' => $reason,
            'about_moderated_by' => $admin->id,
            'about_moderated_at' => now(),
        ])->save();
    }

    /**
     * The staff user who approved this seller.
     */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * The country this seller's service territory is in.
     */
    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    /**
     * The region this seller's service territory is in.
     */
    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    /**
     * The city this seller's service territory is in.
     */
    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    /**
     * The products listed by this seller.
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /**
     * Manual subscription payments / free grants, newest first.
     */
    public function subscriptionPayments(): HasMany
    {
        return $this->hasMany(SellerSubscriptionPayment::class)->latest('id');
    }

    /**
     * Audit trail of paid_until changes, newest first.
     */
    public function subscriptionAudits(): HasMany
    {
        return $this->hasMany(SellerSubscriptionAudit::class)->latest('id');
    }

    /**
     * The users belonging to this seller company, with their role (Owner/
     * Employee) within it carried on the seller_user pivot row.
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'seller_user')
            ->withPivot('role_id')
            ->withTimestamps();
    }

    /** The company's Owner (one per company). */
    public function owner(): ?User
    {
        $ownerRoleId = Role::where('type', 'seller')->where('slug', 'owner')->value('id');

        return $this->users()->wherePivot('role_id', $ownerRoleId)->first();
    }

    public function vatRequests(): HasMany
    {
        return $this->hasMany(SellerVatRequest::class);
    }

    /** The Owner's VAT re-check request that the Super Admin has not answered yet. */
    public function openVatRequest(): ?SellerVatRequest
    {
        return $this->vatRequests()->whereNull('answered_at')->latest('id')->first();
    }

    /** The last answered request the Owner sent himself. */
    public function lastVatAnswer(): ?SellerVatRequest
    {
        return $this->vatRequests()->whereNotNull('answered_at')->whereNotNull('requested_by')->latest('id')->first();
    }

    /**
     * The Owner asks the Super Admin to re-check the VAT status. Only one
     * request can be open: a second one is refused (null) until the first
     * is answered. The Super Admin is told on Telegram.
     */
    public function requestVatCheck(User $owner): ?SellerVatRequest
    {
        $request = DB::transaction(function () use ($owner) {
            static::whereKey($this->id)->lockForUpdate()->first();

            if ($this->openVatRequest()) {
                return null;
            }

            return $this->vatRequests()->create(['requested_by' => $owner->id, 'status_before' => $this->is_vat_payer]);
        });

        if ($request) {
            NotifyTelegramOfVatRequest::dispatchSync($this);
        }

        return $request;
    }

    /**
     * The Super Admin sets the VAT status (payer / not_payer) or declines
     * the open request. Any answer closes the open request, so the Owner
     * may ask again; with no open request the change is still recorded.
     * A decline needs an open request. The Owner is told on Telegram.
     */
    public function answerVat(User $admin, string $decision, ?string $reason = null): ?SellerVatRequest
    {
        abort_unless(in_array($decision, SellerVatRequest::DECISIONS, true), 422);

        $answer = DB::transaction(function () use ($admin, $decision, $reason) {
            static::whereKey($this->id)->lockForUpdate()->first();

            $request = $this->openVatRequest();

            if (! $request && $decision === SellerVatRequest::DECLINED) {
                return null;
            }

            $request ??= $this->vatRequests()->make(['status_before' => $this->fresh()->is_vat_payer]);
            $request->fill(['decision' => $decision, 'reason' => filled($reason) ? trim($reason) : null, 'answered_by' => $admin->id, 'answered_at' => now()])->save();

            if ($decision !== SellerVatRequest::DECLINED) {
                $this->forceFill(['is_vat_payer' => $decision === SellerVatRequest::PAYER])->save();
            }

            return $request;
        });

        if ($answer?->requested_by) {
            NotifySellerOfVatAnswer::dispatchSync($answer);
        }

        return $answer;
    }

    /**
     * Who gets this company's Telegram messages: the Owner, once their
     * number is matched with the bot. Employees are not matched as sellers;
     * in the bot they are ordinary clients.
     *
     * @return Collection<int, User>
     */
    public function telegramRecipients(): Collection
    {
        $ownerRoleId = Role::where('type', 'seller')->where('slug', 'owner')->value('id');

        return $this->users()->wherePivot('role_id', $ownerRoleId)->whereHas('telegramLink')->with('telegramLink')->get();
    }

    /**
     * Create a `pending` company for a signed-up user and make them its
     * Owner. $data: name, address, country_id/region_id/city_id, vat_number,
     * phone and optionally director, map_url, is_vat_payer and logo_path. A user has at most one company, so a
     * double submit returns the one that already exists.
     */
    public static function apply(User $owner, array $data): self
    {
        return DB::transaction(function () use ($owner, $data) {
            User::whereKey($owner->id)->lockForUpdate()->firstOrFail();

            if ($existing = $owner->sellers()->first()) {
                return $existing;
            }

            $seller = static::create($data);

            $ownerRole = Role::where('type', 'seller')->where('slug', 'owner')->first();

            $seller->users()->attach($owner->id, ['role_id' => $ownerRole->id]);

            return $seller;
        });
    }

    /**
     * Create the Owner's account and their company in one go (seeders,
     * tests). The password is plain text; User's `hashed` cast hashes it.
     */
    public static function register(array $sellerData, array $ownerData): self
    {
        return DB::transaction(fn () => static::apply(User::create($ownerData), $sellerData));
    }

    /**
     * Send a corrected application for review, after a rejection or while it
     * is still waiting (wrong INN). The old rejection reason
     * is kept so staff can see what was wrong; approve() clears it.
     */
    public function resubmit(array $data): void
    {
        DB::transaction(function () use ($data) {
            $current = static::whereKey($this->id)->lockForUpdate()->firstOrFail();

            abort_unless(in_array($current->status, ['pending', 'rejected'], true), 403);

            $oldInn = $current->vat_number === $data['vat_number'] ? null : $current->vat_number;

            $this->fill($data);
            $this->status = 'pending';
            $this->save();

            DB::afterCommit(fn () => NotifyTelegramOfNewSeller::dispatch($this, $oldInn));
        });
    }

    /** Other companies registered with the same INN, for the approval check. */
    public function sameTaxNumber()
    {
        return static::where('vat_number', $this->vat_number)->whereKeyNot($this->id)->get(['id', 'name', 'status']);
    }

    /**
     * Add an Employee to this seller company: creates the User (same
     * password-hashing behavior as register() — plain-text expected, the
     * model's `password` => `hashed` cast hashes it on save) and attaches
     * them via the seller_user pivot under the seeded `employee` role.
     * Mirrors register()'s User::create() + attach() pattern exactly, just
     * without the paired Seller-creation step (the seller already exists
     * here — only Owner-authorized code paths should call this, see
     * User::isOwnerOf()).
     */
    public function addEmployee(array $userData): User
    {
        return DB::transaction(function () use ($userData) {
            $employee = User::create($userData);

            $employeeRole = Role::where('type', 'seller')->where('slug', 'employee')->first();

            $this->users()->attach($employee->id, ['role_id' => $employeeRole->id]);

            return $employee;
        });
    }

    /**
     * Approve this seller, recording which admin acted and when.
     */
    public function approve(User $admin): void
    {
        $this->status = 'approved';
        $this->approved_by = $admin->id;
        $this->approved_at = now();
        $this->rejected_reason = null;
        $this->save();

        $this->notifyDecision();
    }

    /**
     * Reject this application: the company record is deleted, because the
     * applicant may not be the company's owner and the INN has to be free
     * for the real one. What stays is a SellerRejection line (company,
     * applicant, reason, who refused it); the applicant keeps their account,
     * sees the reason on the company page and gets it on Telegram.
     *
     * A company that already has products or buyer requests is not deleted:
     * it only becomes `rejected`, as before.
     */
    public function reject(User $admin, string $reason): void
    {
        DB::transaction(function () use ($admin, $reason) {
            SellerRejection::create([
                'vat_number' => $this->vat_number,
                'company_name' => $this->name,
                'user_id' => $this->owner()?->id,
                'rejected_by' => $admin->id,
                'reason' => $reason,
                'created_at' => now(),
            ]);

            $this->status = 'rejected';
            $this->approved_by = $admin->id;
            $this->approved_at = now();
            $this->rejected_reason = $reason;

            if ($this->products()->exists() || DB::table('offer_request_items')->where('seller_id', $this->id)->exists()) {
                $this->save();
                $this->notifyDecision();

                return;
            }

            // The company is about to go, so the message is stored for sending now.
            if (Setting::current()->effectiveTelegramBotToken()) {
                foreach ($this->telegramRecipients() as $user) {
                    $text = __('sellers.telegram.decision_rejected', ['company' => e($this->name), 'reason' => e($reason)], $user->locale);
                    TelegramOutboxMessage::add($user->telegramLink->chat_id, $text."\n".e(route('login')));
                }
            }

            $logo = $this->logo_path;
            $this->delete();

            if ($logo) {
                DB::afterCommit(fn () => Storage::disk('public')->delete($logo));
            }
        });
    }

    private function notifyDecision(): void
    {
        DB::afterCommit(fn () => NotifySellerOfDecision::dispatch($this));
    }

    /**
     * Block an already-approved (active) seller, recording which admin acted
     * and when. Distinct from reject(): rejection is an initial-review
     * decision (status pending -> rejected); suspension is a punitive action
     * against a seller that was already approved and active. Reuses the
     * `rejected_reason` column to store the block reason rather than adding
     * a parallel `suspended_reason` column for what is conceptually the same
     * "why is this seller not active" note.
     */
    public function suspend(User $admin, string $reason): void
    {
        $this->status = 'suspended';
        $this->approved_by = $admin->id;
        $this->approved_at = now();
        $this->rejected_reason = $reason;
        $this->save();
    }
}
