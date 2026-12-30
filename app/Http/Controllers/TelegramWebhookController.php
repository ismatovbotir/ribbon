<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Models\TelegramContact;
use App\Models\TelegramMessage;
use App\Services\Bot\TelegramBotChat;
use App\Services\SellerTelegramService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Single-action controller receiving Telegram's webhook POSTs — this is
 * the only real HTTP controller in the app (everything else is Livewire),
 * since it has to speak Telegram's plain-JSON Update format rather than
 * render a component. Registered CSRF-exempt in bootstrap/app.php;
 * authenticity is instead verified via the secret Telegram echoes back in
 * X-Telegram-Bot-Api-Secret-Token (see Setting::telegram_webhook_secret,
 * set together with the webhook URL in Admin\Settings\Show::
 * connectTelegramBot()).
 *
 * Text messages and inline-button presses are handled (bot buttons via
 * App\Services\Bot\TelegramBotChat, seller outcome buttons via
 * SellerTelegramService). Media (photo, document, voice, ...) in a buyer's
 * private chat gets a "text only" reply, lands in the Admin inbox as a
 * "[photo] caption" line and is forwarded to the bot admin's chat. Anything
 * else (media elsewhere, edited_message, ...) is silently ignored (still a
 * 200, since Telegram will keep retrying a non-2xx response).
 */
class TelegramWebhookController extends Controller
{
    public function __invoke(Request $request, SellerTelegramService $sellerTelegram, TelegramBotChat $botChat): JsonResponse
    {
        $setting = Setting::current();
        $expectedSecret = $setting->telegram_webhook_secret;

        if (! $expectedSecret || $request->header('X-Telegram-Bot-Api-Secret-Token') !== $expectedSecret) {
            abort(403);
        }

        if (is_array($callback = $request->input('callback_query'))) {
            // Bot buttons ("b|...") first; anything else is a seller outcome button.
            if (! $botChat->handleCallback($callback)) {
                $sellerTelegram->handleCallback($callback);
            }

            return response()->json(['ok' => true]);
        }

        $message = $request->input('message');
        $text = $message['text'] ?? null;
        $chatId = $message['chat']['id'] ?? null;

        if (! $chatId || ! is_array($message)) {
            return response()->json(['ok' => true]);
        }

        $from = $message['from'] ?? [];

        if (! $text) {
            // A seller confirming their own mobile. Never saved to the inbox.
            if ($sellerTelegram->handleContact($message)) {
                return response()->json(['ok' => true]);
            }

            // A shared contact during registration is handled by the bot; other non-text
            // messages in a buyer's private chat go to the staff inbox.
            if (! $botChat->handleMessage($message) && ($body = $botChat->handleMedia($message)) !== null) {
                $this->storeInInbox($chatId, $from, $body, $message['message_id'] ?? null);
            }

            return response()->json(['ok' => true]);
        }

        // A linking token is a secret: handled here and never saved to the inbox.
        if (preg_match('/^\/start(?:@\w+)?\s+(\S+)/', $text, $match)) {
            if (($message['chat']['type'] ?? null) === 'private') {
                $sellerTelegram->handleStart($match[1], $chatId, $from['username'] ?? null);
            }

            return response()->json(['ok' => true]);
        }

        // The rule-based bot (when switched on) answers buyers in private chats;
        // everything else, and hand-off messages, go to the Admin inbox below.
        if ($botChat->handleMessage($message)) {
            return response()->json(['ok' => true]);
        }

        $this->storeInInbox($chatId, $from, $text, $message['message_id'] ?? null);

        return response()->json(['ok' => true]);
    }

    /**
     * @param  array<string, mixed>  $from
     */
    private function storeInInbox(int|string $chatId, array $from, string $body, mixed $telegramMessageId): void
    {
        $contact = TelegramContact::query()->updateOrCreate(
            ['chat_id' => $chatId],
            [
                'username' => $from['username'] ?? null,
                'first_name' => $from['first_name'] ?? null,
                'last_name' => $from['last_name'] ?? null,
                'last_message_at' => now(),
            ],
        );

        TelegramMessage::create([
            'telegram_contact_id' => $contact->id,
            'direction' => 'in',
            'body' => $body,
            'telegram_message_id' => $telegramMessageId,
        ]);
    }
}
