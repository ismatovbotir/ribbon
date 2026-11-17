<?php

namespace App\Livewire\Storefront;

use App\Models\ChatSession;
use App\Models\ContactMessage;
use App\Models\Setting;
use App\Rules\PhoneNumber;
use App\Services\Bot\Ai\AiAssistant;
use App\Services\Bot\BotEngine;
use App\Support\Attribution;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The logo button in the storefront corner ("Ribbon consultant").
 *
 * - Bot off (default): a form that stores a question with the visitor's
 *   phone; `chat-messages:send` delivers it to the Super Admin on Telegram on
 *   a schedule, so a Telegram outage never loses a message.
 * - Bot on (Admin > Bot training > Website consultant): the visitor first
 *   registers (first name, surname, phone; stored as a ChatSession whose uuid
 *   lives in the Laravel session only), then the rule-based bot
 *   (App\Services\Bot\BotEngine) answers; typed text goes to the AI
 *   assistant first when it is available, with the rule bot as the floor. "Leave your phone" and
 *   "Talk to a person" open the same form, so nothing reaches staff any
 *   other way. The conversation lives in the visitor's session (no account,
 *   no database row) so it survives page changes; the transcript is #[Locked]
 *   and button presses are read from it, never from client input.
 */
class ChatWidget extends Component
{
    private const MIN_FILL_SECONDS = 3;

    /** Not under `bot.web.`: putting an array there would overwrite the registration uuid key. */
    private const SESSION_KEY = 'bot.chat';

    /** Laravel-session key holding the registered ChatSession uuid (never client input). */
    private const REGISTRATION_KEY = 'bot.web.session';

    private const MAX_MESSAGES = 30;

    /** Typed questions per IP per minute (keeps the Unanswered list clean). */
    private const ASKS_PER_MINUTE = 20;

    /** Button presses per IP per minute (each finder step runs product counts). */
    private const PRESSES_PER_MINUTE = 60;

    public string $phone = '';

    public string $message = '';

    // Registration step (bot mode).
    public string $firstName = '';

    public string $surname = '';

    public string $regPhone = '';

    public bool $submitted = false;

    /** Honeypot: real visitors never fill it. */
    public string $website = '';

    /** What the visitor is typing to the bot. */
    public string $text = '';

    #[Locked]
    public int $renderedAt = 0;

    /** @var array<string, string> */
    #[Locked]
    public array $utm = [];

    #[Locked]
    public ?string $referrer = null;

    /** Path only: a query string could carry personal data. */
    #[Locked]
    public string $page = '';

    #[Locked]
    public bool $botMode = false;

    /** Bot mode on and no registered ChatSession in this Laravel session yet. */
    #[Locked]
    public bool $needsRegistration = false;

    /** @var list<array<string, mixed>> */
    #[Locked]
    public array $messages = [];

    /** null = chatting with the bot; 'lead' | 'handoff' = showing the phone form. */
    #[Locked]
    public ?string $formMode = null;

    public function mount(): void
    {
        $this->renderedAt = now()->getTimestamp();
        $this->page = '/'.ltrim(request()->path(), '/');

        ['utm' => $this->utm, 'referrer' => $this->referrer] = Attribution::current(request());

        $this->botMode = (bool) Setting::current()->bot_web_enabled;

        if ($this->botMode) {
            $saved = session(self::SESSION_KEY);
            $current = is_array($saved) && ($saved['locale'] ?? null) === app()->getLocale();
            $this->messages = $current ? (array) ($saved['messages'] ?? []) : [];
            $this->formMode = $current && in_array($saved['form'] ?? null, ['lead', 'handoff'], true) ? $saved['form'] : null;

            $session = $this->chatSession();
            $this->needsRegistration = $session === null;

            if ($this->needsRegistration) {
                $this->messages = [];
                $this->formMode = null;
            } elseif ($this->messages === []) {
                // Keep the dialog: the Laravel session cache is gone but the registration is not.
                $this->messages = $this->rebuildFromTranscript($session);
                $this->formMode = null;
                $this->remember();
            }
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        return [
            'phone' => [$this->botMode ? 'nullable' : 'required', 'string', 'max:32', new PhoneNumber],
            'message' => ['required', 'string', 'min:2', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'phone' => __('storefront.chat.phone'),
            'message' => __('storefront.chat.message'),
            'firstName' => __('storefront.chat.register_first_name'),
            'surname' => __('storefront.chat.register_surname'),
            'regPhone' => __('storefront.chat.register_phone'),
        ];
    }

    /** The registered session of this visitor, looked up by the server-held uuid only. */
    private function chatSession(): ?ChatSession
    {
        $uuid = session(self::REGISTRATION_KEY);

        if (! is_string($uuid) || $uuid === '') {
            return null;
        }

        return ChatSession::query()->where('uuid', $uuid)->where('channel', 'web')->first();
    }

    /** Registration form submit: validate, trap, throttle, then create the ChatSession. */
    public function register(BotEngine $engine): void
    {
        if (! $this->botMode || ! $this->needsRegistration) {
            return;
        }

        // Spam traps: save nothing and just show the form again (no signal, no fake success).
        if ($this->website !== '' || now()->getTimestamp() - $this->renderedAt < self::MIN_FILL_SECONDS) {
            return;
        }

        $name = ['required', 'string', 'min:2', 'max:60', "regex:/^[\\p{L}\\p{M}][\\p{L}\\p{M}\\s'’\\-]*$/u"];

        $this->resetErrorBag();
        $this->validate([
            'firstName' => $name,
            'surname' => $name,
            'regPhone' => ['required', 'string', 'max:32', new PhoneNumber],
        ], ['firstName.regex' => __('storefront.chat.register_name_invalid'), 'surname.regex' => __('storefront.chat.register_name_invalid')]);

        $ipKey = 'chatreg:ip:'.request()->ip();
        $phoneKey = 'chatreg:phone:'.PhoneNumber::digits($this->regPhone);

        if (RateLimiter::tooManyAttempts($ipKey, 5) || RateLimiter::tooManyAttempts($phoneKey, 3)) {
            $this->addError('regPhone', __('storefront.chat.throttled'));

            return;
        }

        RateLimiter::hit($ipKey, 600);
        RateLimiter::hit($phoneKey, 3600);

        $session = ChatSession::create([
            'uuid' => (string) Str::uuid(),
            'channel' => 'web',
            'first_name' => trim($this->firstName),
            'surname' => trim($this->surname),
            'phone' => trim($this->regPhone),
            'locale' => app()->getLocale(),
            'state' => 'active',
            'page' => mb_substr($this->page, 0, 255),
            'utm' => $this->utm !== [] ? $this->utm : null,
            'referrer' => $this->referrer,
        ]);

        session()->put(self::REGISTRATION_KEY, $session->uuid);
        $this->needsRegistration = false;
        $this->firstName = $this->surname = $this->regPhone = '';
        $this->messages = [];
        $this->formMode = null;
        $this->addBot($engine->start(app()->getLocale())->toArray());
    }

    /** First open: greet with the start menu. Called by the window, so plain page views cost nothing. */
    public function openBot(BotEngine $engine): void
    {
        if ($this->botMode && ! $this->needsRegistration && $this->messages === []) {
            $this->addBot($engine->start(app()->getLocale())->toArray());
        }
    }

    public function restartBot(BotEngine $engine): void
    {
        if (! $this->botMode || $this->needsRegistration) {
            return;
        }

        $this->messages = [];
        $this->formMode = null;
        $this->submitted = false;
        $this->addBot($engine->start(app()->getLocale())->toArray());
    }

    public function ask(BotEngine $engine): void
    {
        $text = trim(mb_substr($this->text, 0, 500));
        $this->text = '';

        if (! $this->botMode || $this->needsRegistration || $text === '') {
            return;
        }

        $key = 'bot:ip:'.request()->ip();

        if (RateLimiter::tooManyAttempts($key, self::ASKS_PER_MINUTE)) {
            $this->addBot(['kind' => 'fallback', 'text' => __('storefront.chat.throttled'), 'buttons' => []]);

            return;
        }

        RateLimiter::hit($key, 60);

        // `typed`: a real question (button labels are recorded as user turns too).
        $this->add(['from' => 'user', 'text' => $text, 'typed' => true]);

        $session = $this->chatSession();

        if ($session === null) {
            $this->needsRegistration = true;

            return;
        }

        $this->answerText($engine, $session, $text);
    }

    /** AI first when it is available, the rule bot as the floor. */
    private function answerText(BotEngine $engine, ChatSession $session, string $text): void
    {
        $ai = app(AiAssistant::class);
        $reply = $ai->isAvailable() ? $ai->answer($session, $text, app()->getLocale()) : null;

        $this->handle(($reply ?? $engine->ask($text, app()->getLocale(), 'web'))->toArray());
    }

    /**
     * The last 30 stored turns as visible bubbles. Rule-bot buttons are gone; only the
     * last AI turn gets its question chips back, rebuilt from ChatSession::pending.
     *
     * @return list<array<string, mixed>>
     */
    private function rebuildFromTranscript(ChatSession $session): array
    {
        $rows = $session->messages()->reorder('id', 'desc')->limit(self::MAX_MESSAGES)->get()->reverse()->values();
        $messages = [];

        foreach ($rows as $i => $row) {
            if ($row->from === 'user') {
                $messages[] = ['from' => 'user', 'text' => (string) $row->text, 'typed' => true];

                continue;
            }

            $turn = ['from' => 'bot', 'kind' => 'answer', 'text' => (string) $row->text, 'buttons' => []];

            if ($row->from === 'ai' || $row->matched_by === 'ai') {
                $turn['matchedBy'] = 'ai';
                $turn['meta'] = [];

                if ($i === $rows->count() - 1) {
                    $turn = $this->withPendingQuestion($turn, $session);
                }
            }

            $messages[] = $turn;
        }

        return $messages;
    }

    /** @param array<string, mixed> $turn */
    private function withPendingQuestion(array $turn, ChatSession $session): array
    {
        $pending = $session->pending ?? null;
        $options = is_array($pending) ? ($pending['options'] ?? (array_is_list($pending) ? $pending : [])) : [];
        $options = array_values(array_filter((array) $options, 'is_string'));
        $nonce = is_array($pending) ? (int) ($pending['n'] ?? 0) : 0;

        if ($options === [] || $nonce === 0) {
            return $turn;
        }

        $locale = app()->getLocale();
        $buttons = [];

        foreach ($options as $index => $option) {
            $buttons[] = ['label' => $option, 'action' => 'ai_option', 'target' => $nonce.':'.$index, 'url' => null];
        }

        $buttons[] = ['label' => __('storefront.bot.ai_skip', [], $locale), 'action' => 'ai_skip', 'target' => (string) $nonce, 'url' => null];
        $buttons[] = ['label' => __('storefront.bot.ai_cancel', [], $locale), 'action' => 'ai_cancel', 'target' => (string) $nonce, 'url' => null];
        $buttons[] = ['label' => __('storefront.bot.handoff', [], $locale), 'action' => 'handoff', 'target' => '', 'url' => null];

        $turn['buttons'] = $buttons;
        $turn['meta'] = ['question' => ['text' => $turn['text'], 'options' => $options], 'links' => [], 'profile' => null];

        return $turn;
    }

    public function press(BotEngine $engine, int $message, int $button): void
    {
        $picked = $this->messages[$message]['buttons'][$button] ?? null;

        if (! $this->botMode || $this->needsRegistration || ! is_array($picked) || ! empty($picked['url'])) {
            return;
        }

        // The server session may have expired since the page was rendered.
        $session = $this->chatSession();

        if ($session === null) {
            $this->needsRegistration = true;

            return;
        }

        $key = 'bot:press:'.request()->ip();

        if (RateLimiter::tooManyAttempts($key, self::PRESSES_PER_MINUTE)) {
            $this->addBot(['kind' => 'fallback', 'text' => __('storefront.chat.throttled'), 'buttons' => []]);

            return;
        }

        RateLimiter::hit($key, 60);

        $action = (string) $picked['action'];

        if (in_array($action, ['ai_option', 'ai_skip', 'ai_cancel'], true)) {
            // Quick replies to an AI question: the text comes from the server's pending question, never the client.
            // They cost an AI call, so they share the typed-ask limiter.
            $askKey = 'bot:ip:'.request()->ip();

            if (RateLimiter::tooManyAttempts($askKey, self::ASKS_PER_MINUTE)) {
                $this->addBot(['kind' => 'fallback', 'text' => __('storefront.chat.throttled'), 'buttons' => []]);

                return;
            }

            RateLimiter::hit($askKey, 60);

            $text = app(AiAssistant::class)->resolvePress($session, $action, (string) $picked['target'], app()->getLocale());

            if ($text === null) {
                return;
            }

            $this->add(['from' => 'user', 'text' => $text, 'typed' => false, 'action' => $action, 'target' => (string) $picked['target']]);
            $this->answerText($engine, $session, $text);

            return;
        }

        $this->add(['from' => 'user', 'text' => (string) $picked['label'], 'typed' => false, 'action' => $action, 'target' => (string) $picked['target']]);
        $this->handle($engine->press((string) $picked['action'], (string) $picked['target'], app()->getLocale())->toArray());
    }

    /** Leave the phone form and go back to the conversation. */
    public function backToBot(): void
    {
        $this->formMode = null;
        $this->resetErrorBag();
        $this->remember();
    }

    private function handle(array $reply): void
    {
        $this->addBot($reply);

        if (in_array($reply['form'] ?? null, ['lead', 'handoff'], true)) {
            $this->formMode = $reply['form'];
            $this->submitted = false;
            $this->remember();

            // Carry what the visitor already told the bot into the form so they need not repeat it.
            if (trim($this->message) === '') {
                $this->message = $this->contextForForm();
            }
        }
    }

    /**
     * The last typed question, plus the product finder choices made after it
     * (e.g. "Ribbons → 110 mm → Wax"), so staff see what the buyer was looking for.
     */
    private function contextForForm(): string
    {
        $typed = '';
        $choices = [];

        foreach (array_reverse(array_filter($this->messages, fn ($m) => $m['from'] === 'user')) as $turn) {
            if (! empty($turn['typed'])) {
                $typed = (string) $turn['text'];
                break;
            }

            $action = $turn['action'] ?? null;

            if ($action === 'finder' && ($turn['target'] ?? '') !== '') {
                array_unshift($choices, (string) $turn['text']);
            } elseif ($choices !== []) {
                break; // the finder started here (or the visitor left it)
            }
        }

        return trim($typed."\n".implode(' → ', $choices));
    }

    private function addBot(array $reply): void
    {
        $this->add(['from' => 'bot'] + array_intersect_key($reply, array_flip(['kind', 'text', 'buttons', 'form', 'meta', 'matchedBy'])), $reply['matchedBy'] ?? null);
    }

    private function add(array $message, ?string $matchedBy = null): void
    {
        $this->record($message, $matchedBy);

        $this->messages = array_slice([...$this->messages, $message], -self::MAX_MESSAGES);
        $this->remember();
    }

    /** Append the turn (text only) to the registered session's transcript. */
    private function record(array $message, ?string $matchedBy): void
    {
        if (! $this->botMode || $this->needsRegistration) {
            return;
        }

        $session = $this->chatSession();

        if ($session === null) {
            return;
        }

        $from = $message['from'] === 'user' ? 'user' : ($matchedBy === 'ai' ? 'ai' : 'bot');

        // The stored line carries the question the assistant asked, so history and rebuilds keep the thread.
        $text = trim((string) ($message['text'] ?? '')."\n".(string) ($message['meta']['question']['text'] ?? ''));

        $session->appendTurn($from, $text, $matchedBy);
    }

    /** Keep the conversation (and an open phone form) for the next page. */
    private function remember(): void
    {
        session()->put(self::SESSION_KEY, ['locale' => app()->getLocale(), 'messages' => $this->messages, 'form' => $this->formMode]);
    }

    public function submit(): void
    {
        // Spam traps first: pretend success so bots get no signal (nothing is stored).
        if ($this->website !== '' || now()->getTimestamp() - $this->renderedAt < self::MIN_FILL_SECONDS) {
            $this->sent();

            return;
        }

        $this->resetErrorBag();

        // Bot mode: name and phone come from the registered session, never from the client.
        $session = null;

        if ($this->botMode) {
            $session = $this->chatSession();

            if ($session === null) {
                $this->needsRegistration = true;

                return;
            }

            $this->validateOnly('message');
            $phone = $session->phone;
        } else {
            $this->validate();
            $phone = trim($this->phone);
        }

        $ipKey = 'chat:ip:'.request()->ip();
        $phoneKey = 'chat:phone:'.PhoneNumber::digits($phone);

        if (RateLimiter::tooManyAttempts($ipKey, 5) || RateLimiter::tooManyAttempts($phoneKey, 3)) {
            $this->addError('message', __('storefront.chat.throttled'));

            return;
        }

        RateLimiter::hit($ipKey, 600);
        RateLimiter::hit($phoneKey, 3600);

        ContactMessage::create([
            'source' => 'chat',
            'name' => $session ? $session->fullName() : null,
            'phone' => $phone,
            'message' => trim($this->message),
            'page' => mb_substr($this->page, 0, 255),
            'locale' => app()->getLocale(),
            'utm' => $this->utm !== [] ? $this->utm : null,
            'referrer' => $this->referrer,
            'status' => 'new',
        ]);

        $this->sent();
    }

    /** The visitor sees the same "sent" state whether the message was stored or caught by a spam trap. */
    private function sent(): void
    {
        $this->submitted = true;

        if ($this->botMode) {
            $this->formMode = null;
            $this->message = '';
            $this->addBot(['kind' => 'answer', 'text' => __('storefront.chat.success'), 'buttons' => []]);
        }
    }

    public function render()
    {
        return view('livewire.storefront.chat-widget', [
            'registeredPhone' => $this->botMode && ! $this->needsRegistration && $this->formMode !== null ? $this->chatSession()?->phone : null,
        ]);
    }
}
