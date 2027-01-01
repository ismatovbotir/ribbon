<?php

namespace App\Jobs;

use App\Models\Product;
use App\Models\Setting;
use App\Models\TelegramOutboxMessage;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Log;

/**
 * Tells the Super Admin (only) on Telegram that a seller added a product.
 * It is already live: the message is there so he can look at it and tick
 * "I saw it" in the admin panel, or block it.
 *
 * Sent by cron, see TelegramOutboxMessage.
 */
class NotifyTelegramOfNewProduct
{
    use Dispatchable;

    public function __construct(public Product $product) {}

    public function handle(): void
    {
        $botToken = Setting::current()->effectiveTelegramBotToken();
        $chatId = config('services.telegram.super_admin_chat_id');

        if (! $botToken || ! $chatId) {
            Log::warning('No Telegram bot token (Settings or TELEGRAM_BOT_TOKEN) / TELEGRAM_SUPER_ADMIN_CHAT_ID is set — skipping new product Telegram notification.');

            return;
        }

        $product = $this->product->loadMissing(['seller', 'category', 'brand']);
        $category = $product->category?->name;
        $category = is_array($category) ? ($category['ru'] ?? $category[config('ribbon.locales')[0]] ?? reset($category)) : $category;
        $price = $product->prices()->where('is_vitrin', true)->first() ?? $product->prices()->where('unit', 'pcs')->first();
        $url = route('admin.products.show', $product);

        // Seller-entered text is escaped: a "<" or "&" in a name would make Telegram reject the whole message.
        $e = fn (?string $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $lines = [
            '<b>New product</b> (already live)',
            'Product: '.$e($product->name),
            'Category: '.$e($category),
            'Seller: '.$e($product->seller?->name),
        ];

        if ($product->article) {
            $lines[] = 'Article: <code>'.$e($product->article).'</code>';
        }

        if ($price) {
            $lines[] = 'Price: '.number_format((float) $price->price, 0, '.', ' ').' UZS / '.$e($price->unit);
        }

        // Telegram only accepts https link buttons; elsewhere (local) the link goes in the text.
        $https = str_starts_with($url, 'https://');

        if (! $https) {
            $lines[] = $e($url);
        }

        TelegramOutboxMessage::add(
            $chatId,
            implode("\n", $lines),
            $https ? ['inline_keyboard' => [[['text' => 'Open and check', 'url' => $url]]]] : null,
        );
    }
}
