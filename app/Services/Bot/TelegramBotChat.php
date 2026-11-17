<?php

namespace App\Services\Bot;

use App\Models\ChatSession;
use App\Models\Setting;
use App\Models\TelegramLink;
use App\Rules\PhoneNumber;
use App\Services\Bot\Ai\AiAssistant;
use App\Services\TelegramBotService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The rule-based bot (no AI) in Telegram private chats with buyers. Same
 * BotEngine as the website; this class only translates Telegram updates to
 * engine calls and replies to inline keyboards.
 *
 * Not handled here (left to the existing webhook paths): the bot switched
 * off, group chats, chats linked to a seller account, seller outcome buttons
 * ("ro:" callbacks) and seller linking tokens. "Talk to a person" / "Leave
 * your phone" put the chat in hand-off mode for HANDOFF_MINUTES, during
 * which messages go to the Admin Telegram inbox as before and staff reply
 * from there; /start or /menu brings the bot back. Each chat is limited to
 * PER_MINUTE messages and presses.
 *
 * Every buyer chat is registered first (ChatSession: name + surname, then
 * phone) and nothing is answered before that. Typed text then goes to the AI
 * assistant when it is available, else to the rule bot; the transcript is kept.
 * Non-text messages are never answered by the bot (handleMedia): the buyer is
 * told "text only" and staff get them in the inbox and forwarded.
 */
final class TelegramBotChat
{
    public const CALLBACK_PREFIX = 'b|';

    private const HANDOFF_MINUTES = 30;

    /** Messages and button presses per chat per minute; more are ignored (no reply, nothing stored). */
    private const PER_MINUTE = 20;

    /** Telegram rejects callback_data longer than 64 bytes. */
    private const MAX_CALLBACK_BYTES = 64;

    public function __construct(
        private readonly BotEngine $engine,
        private readonly TelegramBotService $telegram,
        private readonly AiAssistant $ai,
    ) {}

    /**
     * A plain text message. Returns true when the bot answered it, false when
     * the webhook should store it in the Admin inbox as before.
     *
     * @param  array<string, mixed>  $message
     */
    public function handleMessage(array $message): bool
    {
        $chatId = $message['chat']['id'] ?? null;
        $text = trim((string) ($message['text'] ?? ''));
        $contact = is_array($message['contact'] ?? null) ? $message['contact'] : null;

        if (! $chatId || ($text === '' && $contact === null) || ! $this->appliesTo($message['chat'] ?? [])) {
            return false;
        }

        $locale = $this->locale($message['from'] ?? []);
        $isMenu = (bool) preg_match('/^\/(start|menu)(@\w+)?$/i', $text);

        // /start and /menu always bring the bot back, even while talking to a person.
        if ($isMenu) {
            Cache::forget($this->handoffKey($chatId));
            Cache::forget($this->handoffKey($chatId).':ack');
        }

        $session = $this->session($chatId);

        if ($this->inHandoff($chatId)) {
            Cache::put($this->handoffKey($chatId), true, now()->addMinutes(self::HANDOFF_MINUTES));

            // Confirm only the first message of a hand-off, then stay quiet while staff reply.
            if (Cache::add($this->handoffKey($chatId).':ack', true, now()->addMinutes(self::HANDOFF_MINUTES))) {
                $this->send($chatId, __('storefront.bot.telegram_sent', [], $locale));
            }

            if ($session?->isActive() && $text !== '') {
                $session->appendTurn('user', $text, 'handoff');
            }

            return false;
        }

        // A contact outside the phone step is media (handled by handleMedia), not a message for the bot.
        if ($text === '' && ! ($session && $session->state === 'awaiting_phone')) {
            return false;
        }

        if ($this->throttled($chatId)) {
            return true;
        }

        // Nothing is answered before the buyer is registered.
        if (! $session || ! $session->isActive()) {
            $this->register($message, $session, $text, $contact, $isMenu, $locale);

            return true;
        }

        if ($isMenu) {
            $reply = $this->engine->start($locale);
        } else {
            $session->appendTurn('user', $text);
            $reply = ($this->ai->isAvailable() ? $this->ai->answer($session, $text, $locale) : null)
                ?? $this->engine->ask($text, $locale, 'telegram');
        }

        $this->reply($chatId, $reply, $locale, $session);

        return true;
    }

    /**
     * A message that is not text (photo, document, voice, video, audio,
     * sticker, animation, location, video_note, poll, contact) in a buyer's
     * private chat. The bot answers "text only"; the caller stores the
     * returned body in the Admin inbox. The message is also forwarded to the
     * bot admin's chat. Null when it is not for the bot (group, seller chat,
     * bot off, not media) or throttled.
     *
     * @param  array<string, mixed>  $message
     */
    public function handleMedia(array $message): ?string
    {
        $chatId = $message['chat']['id'] ?? null;

        if (! $chatId || ! $this->appliesTo($message['chat'] ?? []) || ($body = $this->mediaBody($message)) === null) {
            return null;
        }

        if ($this->throttled($chatId)) {
            return null;
        }

        $locale = $this->locale($message['from'] ?? []);
        $this->send($chatId, __('storefront.bot.telegram_text_only', [], $locale));

        $token = Setting::current()->effectiveTelegramBotToken();
        $adminChat = config('services.telegram.super_admin_chat_id');

        if ($token && $adminChat && isset($message['message_id'])) {
            $this->telegram->forwardMessage($token, $adminChat, $chatId, (int) $message['message_id']);
        }

        return $body;
    }

    private const MEDIA_TYPES = ['photo', 'document', 'voice', 'video', 'audio', 'sticker', 'animation', 'location', 'video_note', 'poll', 'contact'];

    /** "[photo] caption", "[document: file.pdf] caption", "[sticker] emoji"; null when the message carries no media type. */
    private function mediaBody(array $message): ?string
    {
        foreach (self::MEDIA_TYPES as $type) {
            if (! isset($message[$type])) {
                continue;
            }

            $item = is_array($message[$type]) ? $message[$type] : [];
            $name = in_array($type, ['document', 'audio', 'video', 'animation'], true) ? trim((string) ($item['file_name'] ?? '')) : '';
            $tail = match ($type) {
                'sticker' => (string) ($item['emoji'] ?? ''),
                'poll' => (string) ($item['question'] ?? ''),
                default => (string) ($message['caption'] ?? ''),
            };

            return mb_substr(trim(($name !== '' ? "[{$type}: {$name}]" : "[{$type}]").' '.$tail), 0, 1000);
        }

        return null;
    }

    /** The buyer's chat session in this Telegram chat, if any. */
    private function session(int|string $chatId): ?ChatSession
    {
        return ChatSession::query()
            ->where('channel', 'telegram')
            ->where('telegram_chat_id', (string) $chatId)
            ->latest('id')
            ->first();
    }

    /**
     * One registration step. Step 1 (awaiting_name): first name and surname as
     * two words. Step 2 (awaiting_phone): the shared contact (only the sender's
     * own) or a typed number. /start and /menu restart at step 1.
     *
     * @param  array<string, mixed>  $message
     * @param  array<string, mixed>|null  $contact
     */
    private function register(array $message, ?ChatSession $session, string $text, ?array $contact, bool $isMenu, string $locale): void
    {
        $chatId = $message['chat']['id'];
        $from = $message['from'] ?? [];

        if (! $session) {
            $session = ChatSession::create([
                'channel' => 'telegram',
                'locale' => $locale,
                'telegram_chat_id' => (string) $chatId,
                'state' => 'awaiting_name',
            ]);
            $isMenu = true;
        }

        if ($isMenu) {
            $session->forceFill(['state' => 'awaiting_name', 'first_name' => null, 'surname' => null, 'phone' => null, 'locale' => $locale])->save();
            $this->askName($chatId, $from, $locale);

            return;
        }

        if ($session->state === 'awaiting_name') {
            $this->acceptName($session, $chatId, $text, $locale, $from);

            return;
        }

        // awaiting_phone
        if ($contact !== null) {
            // Only the sender's own contact counts, not a forwarded or someone else's card.
            if ((string) ($contact['user_id'] ?? '') !== (string) ($from['id'] ?? '') || ! PhoneNumber::isValid('+'.ltrim((string) ($contact['phone_number'] ?? ''), '+'))) {
                $this->askPhone($chatId, $locale, __('storefront.bot.telegram_register_phone_foreign', [], $locale));

                return;
            }

            $phone = '+'.ltrim((string) $contact['phone_number'], '+');
        } elseif (PhoneNumber::isValid($text)) {
            $phone = $text;
        } else {
            $this->askPhone($chatId, $locale, __('storefront.bot.telegram_register_phone_invalid', [], $locale));

            return;
        }

        $session->forceFill(['phone' => mb_substr(trim($phone), 0, 32), 'state' => 'active', 'locale' => $locale])->save();

        $this->send($chatId, __('storefront.bot.telegram_register_done', ['name' => $session->first_name], $locale), ['remove_keyboard' => true]);
        $this->reply($chatId, $this->engine->start($locale), $locale, $session);
    }

    /**
     * @param  array<string, mixed>  $from
     */
    private function acceptName(ChatSession $session, int|string $chatId, string $text, string $locale, array $from): void
    {
        $words = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $valid = count($words) === 2 && collect($words)->every(fn ($w) => (bool) preg_match('/^\p{L}[\p{L}\'’\-]{1,59}$/u', $w));

        if (! $valid) {
            $this->send($chatId, __('storefront.bot.telegram_register_name_invalid', [], $locale));

            return;
        }

        $this->saveName($session, $chatId, $words[0], $words[1], $locale);
    }

    private function saveName(ChatSession $session, int|string $chatId, string $first, string $surname, string $locale): void
    {
        $session->forceFill(['first_name' => $first, 'surname' => $surname, 'state' => 'awaiting_phone', 'locale' => $locale])->save();

        $this->askPhone($chatId, $locale, __('storefront.bot.telegram_register_phone', [], $locale));
    }

    /**
     * @param  array<string, mixed>  $from
     */
    private function askName(int|string $chatId, array $from, string $locale): void
    {
        $first = trim((string) ($from['first_name'] ?? ''));
        $last = trim((string) ($from['last_name'] ?? ''));
        $keyboard = null;

        // Suggest the Telegram profile name when it is a valid first name + surname.
        if ($first !== '' && $last !== '' && mb_strlen($first.' '.$last) <= 30) {
            $keyboard = ['inline_keyboard' => [[['text' => __('storefront.bot.telegram_register_use_name', ['name' => $first.' '.$last], $locale), 'callback_data' => self::CALLBACK_PREFIX.'usename|']]]];
        }

        $this->send($chatId, __('storefront.bot.telegram_register_name', [], $locale), $keyboard);
    }

    private function askPhone(int|string $chatId, string $locale, string $text): void
    {
        $this->send($chatId, $text, [
            'keyboard' => [[['text' => __('storefront.bot.telegram_register_phone_button', [], $locale), 'request_contact' => true]]],
            'resize_keyboard' => true,
            'one_time_keyboard' => true,
        ]);
    }

    /**
     * A pressed inline button. Returns true when it was a bot button ("b|"),
     * false for anything else (seller outcome buttons keep their own handler).
     *
     * @param  array<string, mixed>  $callback
     */
    public function handleCallback(array $callback): bool
    {
        $data = (string) ($callback['data'] ?? '');

        if (! str_starts_with($data, self::CALLBACK_PREFIX)) {
            return false;
        }

        $token = Setting::current()->effectiveTelegramBotToken();
        $chat = $callback['message']['chat'] ?? [];
        $chatId = $chat['id'] ?? null;

        if ($token && isset($callback['id'])) {
            $this->telegram->answerCallbackQuery($token, (string) $callback['id'], '');
        }

        // Only in the buyer's own private chat, and only while the bot is on.
        if (! $chatId || ($callback['from']['id'] ?? null) !== $chatId || ! $this->appliesTo($chat)) {
            return true;
        }

        if ($this->throttled($chatId)) {
            return true;
        }

        [, $action, $target] = array_pad(explode('|', $data, 3), 3, '');
        $locale = $this->locale($callback['from'] ?? []);
        $session = $this->session($chatId);

        // Nothing is answered before the buyer is registered.
        if (! $session || ! $session->isActive()) {
            $this->registerFromButton($action, $session, $chatId, $callback['from'] ?? [], $locale);

            return true;
        }

        if ($action === 'ai') {
            $this->handleAiPress($chatId, $session, $target, $locale);

            return true;
        }

        $this->reply($chatId, $this->engine->press($action, $target, $locale), $locale, $session);

        return true;
    }

    /**
     * A press on an AI question chip (b|ai|<index>, b|ai|skip, b|ai|cancel).
     * The text comes from the session's stored pending question, never from the
     * client; an invalid index or no pending question is silently ignored.
     */
    private function handleAiPress(int|string $chatId, ChatSession $session, string $target, string $locale): void
    {
        // Callback data: b|ai|<nonce>|<index|skip|cancel>.
        [$nonce, $what] = array_pad(explode('|', $target, 2), 2, '');

        $action = match ($what) {
            'skip' => 'ai_skip',
            'cancel' => 'ai_cancel',
            default => 'ai_option',
        };

        $text = $this->ai->resolvePress($session, $action, $action === 'ai_option' ? $nonce.':'.$what : $nonce, $locale);

        if ($text === null) {
            return;
        }

        $session->appendTurn('user', $text);
        $reply = ($this->ai->isAvailable() ? $this->ai->answer($session, $text, $locale) : null)
            ?? $this->engine->ask($text, $locale, 'telegram');

        $this->reply($chatId, $reply, $locale, $session);
    }

    /**
     * A button pressed before registration is finished: the "use my Telegram
     * name" suggestion, otherwise the step is simply asked again.
     *
     * @param  array<string, mixed>  $from
     */
    private function registerFromButton(string $action, ?ChatSession $session, int|string $chatId, array $from, string $locale): void
    {
        if (! $session) {
            $session = ChatSession::create(['channel' => 'telegram', 'locale' => $locale, 'telegram_chat_id' => (string) $chatId, 'state' => 'awaiting_name']);
        }

        if ($session->state === 'awaiting_name' && $action === 'usename') {
            $first = trim((string) ($from['first_name'] ?? ''));
            $last = trim((string) ($from['last_name'] ?? ''));
            $ok = fn (string $w) => (bool) preg_match('/^\p{L}[\p{L}\'’\- ]{1,59}$/u', $w);

            if ($ok($first) && $ok($last)) {
                $this->saveName($session, $chatId, $first, $last, $locale);

                return;
            }
        }

        if ($session->state === 'awaiting_name') {
            $this->askName($chatId, $from, $locale);
        } else {
            $this->askPhone($chatId, $locale, __('storefront.bot.telegram_register_phone', [], $locale));
        }
    }

    /** Private chat, bot switched on, and not a seller's linked chat. */
    private function appliesTo(array $chat): bool
    {
        return ($chat['type'] ?? null) === 'private'
            && Setting::current()->bot_telegram_enabled
            && ! TelegramLink::where('chat_id', (string) ($chat['id'] ?? ''))->exists();
    }

    private function reply(int|string $chatId, BotReply $reply, string $locale, ?ChatSession $session = null): void
    {
        if ($reply->form !== null) {
            Cache::put($this->handoffKey($chatId), true, now()->addMinutes(self::HANDOFF_MINUTES));
            Cache::forget($this->handoffKey($chatId).':ack');

            $this->send($chatId, __('storefront.bot.telegram_handoff', [], $locale));
            $session?->appendTurn('bot', __('storefront.bot.telegram_handoff', [], $locale), 'handoff');

            return;
        }

        $isAi = $reply->matchedBy === 'ai';
        $rows = [];
        $links = [];

        foreach ($reply->buttons as $button) {
            if ($button['url']) {
                $label = ($isAi ? '🔗 ' : '').$button['label'];

                // Telegram only accepts valid https link buttons (one bad one drops the whole reply); other links go in the text.
                if (str_starts_with($button['url'], 'https://') && BotEngine::safeUrl($button['url']) !== null) {
                    $rows[] = [['text' => $label, 'url' => $button['url']]];
                } else {
                    $links[] = $label.': '.$button['url'];
                }

                continue;
            }

            // AI chips use the short b|ai|<index|skip|cancel> form.
            $data = match ($button['action']) {
                'ai_option' => self::CALLBACK_PREFIX.'ai|'.str_replace(':', '|', $button['target']),
                'ai_skip' => self::CALLBACK_PREFIX.'ai|'.$button['target'].'|skip',
                'ai_cancel' => self::CALLBACK_PREFIX.'ai|'.$button['target'].'|cancel',
                default => self::CALLBACK_PREFIX.$button['action'].'|'.$button['target'],
            };
            $label = $isAi && $button['action'] === 'handoff' ? '👤 '.$button['label'] : $button['label'];

            if (strlen($data) <= self::MAX_CALLBACK_BYTES) {
                $rows[] = [['text' => $label, 'callback_data' => $data]];
            }
        }

        $body = $reply->text;

        if ($isAi) {
            $body = '🤖 '.$body;

            if ($question = $reply->meta['question']['text'] ?? null) {
                $body .= "\n\n❓ ".$question;
            }
        }

        $text = trim($body."\n\n".implode("\n", $links));

        $session?->appendTurn($isAi ? 'ai' : 'bot', $reply->transcriptText(), $reply->matchedBy);

        $this->send($chatId, $text, $rows === [] ? null : ['inline_keyboard' => $this->pairShort($rows)]);
    }

    /** Two short buttons share a row; long ones get their own. */
    private function pairShort(array $rows): array
    {
        $out = [];
        $pending = null;

        foreach ($rows as $row) {
            $short = count($row) === 1 && mb_strlen($row[0]['text']) <= 18 && isset($row[0]['callback_data']);

            if ($short && $pending !== null) {
                $out[] = [$pending, $row[0]];
                $pending = null;
            } elseif ($short) {
                $pending = $row[0];
            } else {
                if ($pending !== null) {
                    $out[] = [$pending];
                    $pending = null;
                }
                $out[] = $row;
            }
        }

        if ($pending !== null) {
            $out[] = [$pending];
        }

        return $out;
    }

    private function send(int|string $chatId, string $text, ?array $keyboard = null): void
    {
        $token = Setting::current()->effectiveTelegramBotToken();

        if ($token) {
            $this->telegram->sendMessage($token, $chatId, mb_substr($text, 0, 4000), null, $keyboard);
        }
    }

    /** Telegram's language_code ("ru", "uz", "en-US") mapped to a site locale. */
    private function locale(array $from): string
    {
        $code = strtolower(substr((string) ($from['language_code'] ?? ''), 0, 2));

        return in_array($code, config('ribbon.locales'), true) ? $code : config('ribbon.locales')[0];
    }

    private function throttled(int|string $chatId): bool
    {
        $key = 'bot:tg:'.$chatId;

        if (RateLimiter::tooManyAttempts($key, self::PER_MINUTE)) {
            return true;
        }

        RateLimiter::hit($key, 60);

        return false;
    }

    private function inHandoff(int|string $chatId): bool
    {
        return (bool) Cache::get($this->handoffKey($chatId));
    }

    private function handoffKey(int|string $chatId): string
    {
        return 'bot:tg:handoff:'.$chatId;
    }
}
