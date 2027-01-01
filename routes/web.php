<?php

use App\Exceptions\AdminAccessDeniedException;
use App\Exceptions\SellerAccessDeniedException;
use App\Http\Controllers\TelegramWebhookController;
use App\Livewire\Admin\Analytics\Show as AdminAnalyticsShow;
use App\Livewire\Admin\Articles\Form as AdminArticlesForm;
use App\Livewire\Admin\Articles\Index as AdminArticlesIndex;
use App\Livewire\Admin\Assistant\Index;
use App\Livewire\Admin\Banners\Form as AdminBannersForm;
use App\Livewire\Admin\Banners\Index as AdminBannersIndex;
use App\Livewire\Admin\Bot\Form as AdminBotForm;
use App\Livewire\Admin\Bot\Guide as AdminBotGuide;
use App\Livewire\Admin\Bot\Index as AdminBotIndex;
use App\Livewire\Admin\Bot\TestChat as AdminBotTestChat;
use App\Livewire\Admin\Bot\Unanswered as AdminBotUnanswered;
use App\Livewire\Admin\Brands\Index as AdminBrandsIndex;
use App\Livewire\Admin\Categories\Index as CategoriesIndex;
use App\Livewire\Admin\Categories\Show as CategoriesShow;
use App\Livewire\Admin\ChatSessions\Index as AdminChatSessionsIndex;
use App\Livewire\Admin\ChatSessions\Show as AdminChatSessionsShow;
use App\Livewire\Admin\Compatibility\Show as AdminCompatibilityShow;
use App\Livewire\Admin\ContactMessages\Index as AdminContactMessagesIndex;
use App\Livewire\Admin\Geography\Cities\Index as AdminGeographyCitiesIndex;
use App\Livewire\Admin\Geography\Countries\Index as AdminGeographyCountriesIndex;
use App\Livewire\Admin\Geography\Regions\Index as AdminGeographyRegionsIndex;
use App\Livewire\Admin\Offers\Index as AdminOffersIndex;
use App\Livewire\Admin\Offers\Show as AdminOffersShow;
use App\Livewire\Admin\Pages\Form as AdminPagesForm;
use App\Livewire\Admin\Pages\Index as AdminPagesIndex;
use App\Livewire\Admin\Products\Index as AdminProductsIndex;
use App\Livewire\Admin\Products\Show as AdminProductsShow;
use App\Livewire\Admin\Sellers\Index as AdminSellersIndex;
use App\Livewire\Admin\Sellers\Show as AdminSellersShow;
use App\Livewire\Admin\Seo\Show as AdminSeoShow;
use App\Livewire\Admin\Settings\Show as AdminSettingsShow;
use App\Livewire\Admin\Telegram\Show as AdminTelegramShow;
use App\Livewire\Admin\Writer\Index as AdminWriterIndex;
use App\Livewire\Auth\Login;
use App\Livewire\Sellers\Analytics\Show as SellerAnalyticsShow;
use App\Livewire\Sellers\Company\Index as SellerCompanyIndex;
use App\Livewire\Sellers\Dashboard as SellerDashboard;
use App\Livewire\Sellers\Employees\Index as SellerEmployeesIndex;
use App\Livewire\Sellers\Products\Create as SellerProductsCreate;
use App\Livewire\Sellers\Products\Edit as SellerProductsEdit;
use App\Livewire\Sellers\Products\Index as SellerProductsIndex;
use App\Livewire\Sellers\Profile\Index as SellerProfileIndex;
use App\Livewire\Sellers\Register as SellerRegister;
use App\Livewire\Sellers\Requests\Index as SellerRequestsIndex;
use App\Livewire\Sellers\TelegramBot;
use App\Livewire\Storefront\Articles\Index as StorefrontArticlesIndex;
use App\Livewire\Storefront\Articles\Show as StorefrontArticlesShow;
use App\Livewire\Storefront\Brands\Index as StorefrontBrandsIndex;
use App\Livewire\Storefront\Brands\Show as StorefrontBrandsShow;
use App\Livewire\Storefront\Catalog\Show as StorefrontCatalogShow;
use App\Livewire\Storefront\Contact as StorefrontContact;
use App\Livewire\Storefront\Home as StorefrontHome;
use App\Livewire\Storefront\News\Index as StorefrontNewsIndex;
use App\Livewire\Storefront\News\Show as StorefrontNewsShow;
use App\Livewire\Storefront\OfferRequest\Show as StorefrontOfferRequestShow;
use App\Livewire\Storefront\Pages\Show as StorefrontPagesShow;
use App\Livewire\Storefront\Products\Show as StorefrontProductsShow;
use App\Livewire\Storefront\Search as StorefrontSearch;
use App\Livewire\Storefront\Sellers\Index as StorefrontSellersIndex;
use App\Livewire\Storefront\Sellers\Show;
use App\Models\User;
use App\Services\LlmsTxtService;
use App\Support\AiBots;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;

// Public, unauthenticated — Telegram itself is the only caller (verified
// via secret header, not Laravel auth). See TelegramWebhookController and
// its CSRF exemption in bootstrap/app.php.
Route::post('/telegram/webhook', TelegramWebhookController::class)->name('telegram.webhook');

// Public, unauthenticated — search engines only. The file itself is a
// plain public/sitemap.xml written by SitemapGeneratorService::
// generateAndStore() (via `sitemap:generate` or the admin SEO page button),
// not rendered per-request, so this route just serves whatever was last
// generated straight off disk. 404s with a helpful message rather than an
// empty/broken sitemap if nothing has been generated yet.
Route::get('/sitemap.xml', function () {
    $path = public_path('sitemap.xml');

    if (! File::exists($path)) {
        abort(404, 'Sitemap has not been generated yet — run `php artisan sitemap:generate` or use the admin SEO page.');
    }

    return response(File::get($path), 200, ['Content-Type' => 'application/xml']);
})->name('sitemap.xml');

// robots.txt and llms.txt are built per request (there is no file in public/),
// so the sitemap address follows APP_URL and llms.txt always lists what is
// live now. Both name the AI crawlers as welcome: see App\Support\AiBots.
Route::get('/robots.txt', fn () => response(AiBots::robotsTxt(), 200, ['Content-Type' => 'text/plain; charset=UTF-8']))->name('robots.txt');
Route::get('/llms.txt', fn (LlmsTxtService $llms) => response($llms->render(), 200, ['Content-Type' => 'text/markdown; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600']))->name('llms.txt');

// Buyer storefront — public, unauthenticated (buyers never register/log in,
// see CLAUDE.md), no auth middleware. `{categorySlug}` is a plain string,
// not Laravel's implicit route-model-binding: Category.slug is a JSON
// column keyed by locale, so it can't bind against a single unique column —
// Storefront\Catalog\Show::mount() resolves it manually. Deliberately named
// `categorySlug`, not `category`, so it doesn't collide with the
// component's own `public Category $category` property — Livewire's
// full-page-component implicit route binding matches route parameter names
// against public property names/types, and would otherwise try to bind
// this raw string against the Category model itself and 404/error before
// mount() ever runs. See .claude/docs/design/09 (layout shell) and 11 (catalog
// filters).
Route::get('/', StorefrontHome::class)->name('storefront.home');

Route::prefix('catalog')->name('storefront.catalog.')->group(function () {
    Route::get('/{categorySlug}', StorefrontCatalogShow::class)->name('show');
});

// Product detail — same JSON-per-locale-slug + Livewire route-model-binding
// gotcha as catalog's {categorySlug} above, resolved manually in
// Storefront\Products\Show::mount() (parameter named `productSlug`, not
// `product`, so it doesn't collide with that component's own `public
// Product $product` property). Path matches the literal `/products/{slug}`
// example doc 10 (product card) and doc 12 (this page) both use.
Route::prefix('products')->name('storefront.products.')->group(function () {
    Route::get('/{productSlug}', StorefrontProductsShow::class)->name('show');
});

// Educational content (history, ribbon types, use cases, technical
// explainers) — admin-authored via Admin\Articles, public/unauthenticated
// like the rest of the storefront. /create-style ordering isn't a concern
// here (no {articleSlug} could ever literally be the word "articles").
Route::prefix('articles')->name('storefront.articles.')->group(function () {
    Route::get('/', StorefrontArticlesIndex::class)->name('index');
    Route::get('/{articleSlug}', StorefrontArticlesShow::class)->name('show');
});

// News — the `type = news` articles as their own indexable section (spec
// 19 section 5). Same slug handling as /articles: Articles\Show 301s a news
// slug here and News\Show 301s an article slug to /articles; the retired
// `/articles?type=news` 301s to /news in Articles\Index::mount().
Route::prefix('news')->name('storefront.news.')->group(function () {
    Route::get('/', StorefrontNewsIndex::class)->name('index');
    Route::get('/{articleSlug}', StorefrontNewsShow::class)->name('show');
});

// CMS pages (spec 19 section 9.4). System pages sit at fixed, guessable
// paths so footer links and Google never depend on an editable slug; they
// share one component and the `pageKey` route default picks the Page row.
// Unpublished => 404. /contact is its own component (it hosts a form).
// Custom admin-authored pages use /p/{pageSlug} (per-locale JSON slug
// resolved manually in mount(), like categorySlug; named `pageSlug`, not
// `page`, to avoid the implicit-binding clash with `public Page $page`).
// Fixed routes are registered before the /p/ catch-all; none can collide
// with /catalog, /products, /articles, /news, /search, /request, /sellers.
foreach (['about', 'for-sellers', 'privacy', 'terms'] as $pageKey) {
    Route::get('/'.$pageKey, StorefrontPagesShow::class)
        ->defaults('pageKey', $pageKey)
        ->name('storefront.pages.'.$pageKey);
}

Route::get('/contact', StorefrontContact::class)->name('storefront.contact');
Route::get('/p/{pageSlug}', StorefrontPagesShow::class)->name('storefront.pages.show');

// Global cross-category search — `q` matches the header search form's
// `name="q"` input (layouts/storefront.blade.php) and Storefront\Home's
// SearchAction JSON-LD (`/search?q={search_term_string}`) exactly, so both
// existing integration points work unchanged. See .claude/docs/design/11's
// cross-category-views scope cut (category-only filter, no per-parameter
// faceted sidebar) and Storefront\Search for the matching implementation.
Route::get('/search', StorefrontSearch::class)->name('storefront.search');

// The buyer's running Commercial Offer request selection — review the
// items added via Storefront\Products\Show::addToRequest() (see
// OfferSelectionService), then submit contact details. Public,
// unauthenticated like the rest of the storefront: the session itself is
// the buyer's "cart", not an account.
Route::get('/request', StorefrontOfferRequestShow::class)->name('storefront.offer-request.show');

// The public list of selling companies. A fixed path, so it cannot clash with
// /sellers/{sellerSlug} below.
Route::get('/sellers', StorefrontSellersIndex::class)->name('storefront.sellers.index');

// Brand pages: only brands with a filled description have one (Brand::hasPage()).
Route::get('/brands', StorefrontBrandsIndex::class)->name('storefront.brands.index');
Route::get('/brands/{brandSlug}', StorefrontBrandsShow::class)->name('storefront.brands.show');

// Public seller sign-up: creates the person's account, signs them in and
// sends them to /seller/company to enter their company.
Route::get('/sellers/register', SellerRegister::class)->name('sellers.register');

// A company's public page: who they are and what they offer. After
// /sellers/register, which is a reserved word for a slug (Seller::uniqueSlug).
Route::get('/sellers/{sellerSlug}', Show::class)->name('storefront.sellers.show');

// Unified login — session-based (`web` guard), same `User` model/table for
// both admin/CMS staff and sellers, so there's a single login route rather
// than one per actor type. Login::login() resolves which actor the
// authenticated user actually is (admin role vs. approved Seller link) and
// redirects accordingly — see App\Livewire\Auth\Login. Logout is likewise
// shared: it's actor-agnostic (just tears down the session), so both the
// admin and seller panels post to this one route.
Route::get('/login', Login::class)->name('login');

Route::post('/logout', function () {
    Auth::logout();

    request()->session()->invalidate();
    request()->session()->regenerateToken();

    return redirect()->route('login');
})->name('logout');

// Local development only: the floating role switcher (x-dev.role-switcher)
// posts here. Same guard as the dev quick login on /login: APP_ENV=local and
// DEV_LOGIN=true, and only the fixed list of demo accounts. An empty email
// means "anonymous buyer" (log out).
Route::post('/dev/switch', function () {
    abort_unless(Login::devLoginEnabled(), 404);

    $email = (string) request()->input('email', '');
    abort_unless($email === '' || array_key_exists($email, Login::DEV_ACCOUNTS), 404);

    Auth::logout();
    request()->session()->invalidate();
    request()->session()->regenerateToken();

    if ($email === '') {
        return redirect('/');
    }

    $user = User::where('email', $email)->first();

    if (! $user) {
        return redirect()->route('login')->withErrors(['email' => __('auth.login.dev_missing', ['email' => $email])]);
    }

    Auth::login($user);
    request()->session()->regenerate();

    try {
        $user->adminRoleOrFail();

        return redirect()->route('admin.categories.index');
    } catch (AdminAccessDeniedException) {
        // Not staff: a seller account.
    }

    try {
        $user->sellerOrFail();

        return redirect()->route('seller.dashboard');
    } catch (SellerAccessDeniedException) {
        return redirect()->route('seller.company');
    }
})->name('dev.switch');

// Seller dashboard — the real seller-panel shell (layouts.seller), gated
// behind `seller.auth` (see EnsureSellerIsAuthenticated).
Route::prefix('seller')->name('seller.')->group(function () {
    // The only page open before approval, so `auth` instead of `seller.auth`.
    Route::get('/company', SellerCompanyIndex::class)->middleware('auth')->name('company');

    Route::get('/dashboard', SellerDashboard::class)
        ->middleware('seller.auth')
        ->name('dashboard');

    // A seller's own product catalog — scoped to their own products only
    // (see Index::render()/Edit::mount()). /create is registered before
    // /{product}, same reasoning as admin/banners's /create vs /{banner}
    // ordering above: otherwise "create" would be swallowed by the
    // {product} route-model-binding parameter.
    Route::prefix('products')->name('products.')->middleware('seller.auth')->group(function () {
        // All of the seller's products, whatever the category.
        Route::get('/', SellerProductsIndex::class)->name('index');
        Route::get('/{product}', SellerProductsEdit::class)->whereUlid('product')->name('edit');
    });

    // One category of the seller's products, as the side menu links it, and
    // the new-product form of that category. The category is addressed by
    // its uuid (categories.uuid), never by slug or id.
    Route::prefix('category/{category}')->name('products.category')->middleware('seller.auth')->whereUuid('category')->group(function () {
        Route::get('/', SellerProductsIndex::class);
        Route::get('/create', SellerProductsCreate::class)->name('.create');
    });

    // Product performance stats (views, search appearances, traffic
    // source) — read-only, viewable by both Owner and Employee like
    // /seller/profile, not just the Owner.
    // Buyer requests: each seller sees only their own items of a request.
    Route::get('/requests', SellerRequestsIndex::class)
        ->middleware('seller.auth')
        ->name('requests');

    // What the Telegram bot gives a seller, and where the Owner connects it.
    Route::get('/telegram', TelegramBot::class)
        ->middleware('seller.auth')
        ->name('telegram');

    Route::get('/analytics', SellerAnalyticsShow::class)
        ->middleware('seller.auth')
        ->name('analytics');

    // Owner-only team management — Employees::mount() enforces the
    // authorization (403, not a redirect) on top of `seller.auth`'s
    // "logged in and linked to an approved seller" check.
    Route::get('/employees', SellerEmployeesIndex::class)
        ->middleware('seller.auth')
        ->name('employees');

    // Company profile (currently just the logo) — viewable by both Owner
    // and Employee (seeing the company's own logo isn't a privileged
    // action, unlike /employees above), but only Owner-editable; see
    // Sellers\Profile\Index's isOwner()/mutating-method guards.
    Route::get('/profile', SellerProfileIndex::class)
        ->middleware('seller.auth')
        ->name('profile');
});

// Admin/CMS — Super Admin category/category-parameter management and
// seller-application review. Gated behind `admin.auth` (see
// EnsureAdminIsAuthenticated): logged in AND holds an admin role via
// `role_user`. RBAC beyond the binary "has an admin role" check (i.e.
// per-permission gating via `permissions`/`permission_role`) is still
// unbuilt — see CLAUDE.md, the non-Super-Admin role list is unconfirmed.
Route::prefix('admin')->name('admin.')->middleware('admin.auth')->group(function () {
    // Same landing page as after login.
    Route::redirect('/', '/admin/categories')->name('home');

    Route::prefix('categories')->name('categories.')->group(function () {
        Route::get('/', CategoriesIndex::class)->name('index');
        Route::get('/{category}', CategoriesShow::class)->name('show');
    });

    // Ribbon type × label material matrix behind the storefront's
    // "fits these labels / ribbons" blocks. Super Admin only (owner
    // decision 2026-11-13): sellers and Moderators can't change it.
    Route::get('/compatibility', AdminCompatibilityShow::class)->name('compatibility.show')->middleware('super_admin');

    Route::prefix('brands')->name('brands.')->group(function () {
        Route::get('/', AdminBrandsIndex::class)->name('index');
    });

    // Country -> Region -> City geography tree — genuinely nested (unlike
    // Categories' deliberate flatness), so this is a three-level drill-down
    // rather than a single list+manage-children screen. The URL nests
    // region under its country so /{country}/{region} reads as a full path
    // and the breadcrumb can be built from route params alone; each
    // component's mount() still verifies the parent/child pair is
    // consistent (see Admin\Geography\Cities\Index::mount()).
    Route::prefix('geography')->name('geography.')->group(function () {
        Route::get('/', AdminGeographyCountriesIndex::class)->name('countries.index');
        Route::get('/{country}', AdminGeographyRegionsIndex::class)->name('regions.index');
        Route::get('/{country}/{region}', AdminGeographyCitiesIndex::class)->name('cities.index');
    });

    Route::prefix('sellers')->name('sellers.')->group(function () {
        Route::get('/', AdminSellersIndex::class)->name('index');
        Route::get('/{seller}', AdminSellersShow::class)->name('show');
    });

    Route::prefix('products')->name('products.')->group(function () {
        Route::get('/', AdminProductsIndex::class)->name('index');
        Route::get('/{product}', AdminProductsShow::class)->name('show');
    });

    // Buyers' raw contact details (phone/company/email) live here — Super
    // Admin only, not any admin role, even though today Super Admin is the
    // only admin role that exists. See EnsureUserIsSuperAdmin.
    Route::prefix('offers')->name('offers.')->middleware('super_admin')->group(function () {
        Route::get('/', AdminOffersIndex::class)->name('index');
        Route::get('/{offerRequest}', AdminOffersShow::class)->name('show');
    });

    Route::prefix('banners')->name('banners.')->group(function () {
        Route::get('/', AdminBannersIndex::class)->name('index');
        // /create must be registered before /{banner}/edit so "create"
        // isn't swallowed by the {banner} route-model-binding parameter.
        Route::get('/create', AdminBannersForm::class)->name('create');
        Route::get('/{banner}/edit', AdminBannersForm::class)->name('edit');
    });

    Route::prefix('articles')->name('articles.')->group(function () {
        Route::get('/', AdminArticlesIndex::class)->name('index');
        // /create must be registered before /{article}/edit, same reasoning
        // as admin/banners above.
        Route::get('/create', AdminArticlesForm::class)->name('create');
        Route::get('/{article}/edit', AdminArticlesForm::class)->name('edit');
    });

    // Claude writing assistant. `content.manage` is re-checked in the component;
    // the switch, limit and posting to the channel are Super Admin only.
    Route::get('/writer', AdminWriterIndex::class)->name('writer.index');

    // Free chat with AI: Super Admin only (middleware here, re-checked in every action).
    Route::get('/assistant', Index::class)->middleware('super_admin')->name('assistant.index');

    // CMS pages. `pages.manage` gates the whole area inside each
    // component; legal-column pages (Privacy, Terms) are additionally
    // Super-Admin-only to edit (Page::isEditableBy()).
    Route::prefix('pages')->name('pages.')->group(function () {
        Route::get('/', AdminPagesIndex::class)->name('index');
        // /create before /{page}/edit, same reasoning as admin/banners.
        Route::get('/create', AdminPagesForm::class)->name('create');
        Route::get('/{page}/edit', AdminPagesForm::class)->name('edit');
    });

    // Rule-based chat bot training (no AI). `bot.manage` (Super Admin +
    // Moderator) is re-checked inside every component. Unanswered questions
    // are masked (phones/emails) before they are stored, so no buyer PII here.
    Route::prefix('bot')->name('bot.')->group(function () {
        Route::get('/', AdminBotIndex::class)->name('index');
        Route::get('/unanswered', AdminBotUnanswered::class)->name('unanswered');
        Route::get('/test', AdminBotTestChat::class)->name('test');
        Route::get('/guide', AdminBotGuide::class)->name('guide');
        // /create before /{answer}/edit, same reasoning as admin/banners.
        Route::get('/create', AdminBotForm::class)->name('create');
        Route::get('/{answer}/edit', AdminBotForm::class)->name('edit');
    });

    // Buyer /contact messages (phone + free text) are buyer PII — Super
    // Admin only, same reasoning as admin/offers.
    Route::get('/contact-messages', AdminContactMessagesIndex::class)
        ->name('contact-messages.index')
        ->middleware('super_admin');

    // Sitewide config (Telegram bot, contact info, subscriptions) and SEO
    // defaults (meta description, share image, sitemap) — Super Admin only, same reasoning as admin/offers.
    Route::get('/settings', AdminSettingsShow::class)->name('settings.show')->middleware('super_admin');
    Route::get('/seo', AdminSeoShow::class)->name('seo.show')->middleware('super_admin');

    // Telegram inbox — Super Admin only, same reasoning as admin/offers
    // (whoever can see buyer/contact conversations should be the same
    // staff role that can act on them).
    Route::get('/messages', AdminTelegramShow::class)->name('telegram.show')->middleware('super_admin');

    // Consultant chat sessions (registered visitor name + phone + transcript):
    // buyer PII, Super Admin only in the route and inside each component.
    Route::get('/chat-sessions', AdminChatSessionsIndex::class)->name('chat-sessions.index')->middleware('super_admin');
    Route::get('/chat-sessions/{session}', AdminChatSessionsShow::class)->name('chat-sessions.show')->middleware('super_admin');

    // Platform-wide analytics (traffic sources, top viewed products, top
    // searches) — distinct from Sellers\Analytics\Show, which is each
    // seller's own scoped-to-them dashboard. Super Admin only: this
    // aggregates across every seller's data.
    Route::get('/analytics', AdminAnalyticsShow::class)->name('analytics.show')->middleware('super_admin');
});
