<?php

return [

    'super_admin' => [
        'email' => env('SUPER_ADMIN_EMAIL'),
        'password' => env('SUPER_ADMIN_PASSWORD'),
    ],

    // Locales required for admin-authored translatable content (categories,
    // category parameters, banners, CMS pages). Seller-entered free text
    // (e.g. a product's brand/model field) is a single plain string, not
    // translated. First locale is the default/fallback.
    'locales' => ['uz', 'ru', 'en'],

    // One-time free period for paid categories, counted in whole calendar
    // months from the 1st: of the current month when the seller's first
    // paid-category product is approved on or before `cutoff_day`, of the
    // next month otherwise (the days until then are free as well).
    'free_period' => ['months' => 6, 'cutoff_day' => 5],

    // Options (and their order) for the seller-facing "preferred language"
    // select (owner registration + employee management) — this is a
    // per-user `users.locale` account preference, distinct from the
    // storefront's session-based locale switcher, and deliberately ordered
    // uz/en/ru rather than matching 'locales' above. Single source of truth
    // so the registration form and the employee-management form can't drift
    // out of sync with each other.
    'user_locales' => ['uz', 'en', 'ru'],

    // Reverse proxies whose X-Forwarded-For header may be trusted, so
    // request()->ip() is the real visitor (rate limits on login, /request,
    // "Show phone", selection; lead dedupe). Empty = trust nobody, which is
    // correct when visitors connect straight to the web server. Production is
    // shared hosting (webname.uz): leave empty unless every visitor shows the
    // same IP, then set the host's proxy IP(s), comma-separated. Never "*" on
    // a server reachable directly — clients could then forge their IP.
    'trusted_proxies' => env('TRUSTED_PROXIES'),

    // One-click demo logins on /login (Auth\Login::devLogin). Works only when
    // APP_ENV=local AND this is true, so one wrong APP_ENV on the shared
    // host can't open a passwordless login. Never set it on production.
    'dev_login' => (bool) env('DEV_LOGIN', false),

    // Claude Desktop MCP (routes/ai.php, local/SSH only): the Super Admin
    // user every MCP action is done as. Empty = every MCP tool refuses.
    'mcp_admin_email' => env('MCP_ADMIN_EMAIL'),

    // SEO / analytics tools, printed in <head> by layouts/storefront.
    // Empty = that tag is not rendered.
    'seo' => [
        'google_analytics_id' => env('GOOGLE_ANALYTICS_ID'),
        'yandex_metrica_id' => env('YANDEX_METRICA_ID'),
        // Only the token from the meta tag's content="...", not the whole tag.
        'google_site_verification' => env('GOOGLE_SITE_VERIFICATION'),
        'yandex_site_verification' => env('YANDEX_SITE_VERIFICATION'),
    ],

    // AI assistant on the consultant chat (spec .claude/docs/bot/ai-assistant.md).
    // The rule bot is always the fallback; these only bound the API usage.
    'ai' => [
        'model' => env('AI_MODEL', 'claude-haiku-5-5'),
        'daily_requests' => (int) env('AI_DAILY_REQUESTS', 2000),
        'session_turns' => 20,
        'timeout_seconds' => 8,
    ],

    // Claude as a writing assistant in the admin panel (Services\Content\ContentWriter),
    // run from cron. If you change the model, change its prices too: the
    // monthly limit is counted with them.
    'content_ai' => [
        'model' => env('CONTENT_AI_MODEL', 'claude-haiku-5-5'),
        'usd_per_million_input' => 0.10,
        'usd_per_million_output' => 0.50,
        'max_tokens' => 32000,
        'timeout_seconds' => 300,
    ],
];
