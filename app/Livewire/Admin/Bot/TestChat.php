<?php

namespace App\Livewire\Admin\Bot;

use App\Livewire\Concerns\AuthorizesAdmin;
use App\Models\ChatSession;
use App\Services\Bot\Ai\AiAssistant;
use App\Services\Bot\BotEngine;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Admin test chat: talks to the real engine with learning off (no hit counts,
 * nothing saved to Unanswered) and shows why each reply was chosen. The
 * transcript is #[Locked], so button presses are taken from the server's
 * copy, never from client-supplied action strings.
 */
class TestChat extends Component
{
    use AuthorizesAdmin;

    private const MAX_MESSAGES = 60;

    protected function adminAccess(): ?string
    {
        return 'bot.manage';
    }

    public string $locale = '';

    public string $text = '';

    /** Throwaway AI session (never saved): keeps ai_turns and pending between pressed chips. */
    #[Locked]
    public array $throwaway = [];

    /** @var list<array{from: string, text: string, buttons?: array, matchedBy?: ?string, form?: ?string, kind?: string}> */
    #[Locked]
    public array $messages = [];

    public function mount(BotEngine $engine): void
    {
        $this->authorizeAdmin('bot.manage');

        $this->locale = in_array(app()->getLocale(), config('ribbon.locales'), true) ? app()->getLocale() : config('ribbon.locales')[0];
        $this->restart($engine);
    }

    public function updatedLocale(): void
    {
        $this->authorizeAdmin('bot.manage');

        if (! in_array($this->locale, config('ribbon.locales'), true)) {
            $this->locale = config('ribbon.locales')[0];
        }

        $this->restart(app(BotEngine::class));
    }

    public function restart(BotEngine $engine): void
    {
        $this->authorizeAdmin('bot.manage');

        $this->messages = [];
        $this->throwaway = [];
        $this->addBot($engine->start($this->locale)->toArray());
    }

    public function send(BotEngine $engine): void
    {
        $this->authorizeAdmin('bot.manage');

        $text = trim(mb_substr($this->text, 0, 500));
        $this->text = '';

        if ($text === '') {
            return;
        }

        $this->add(['from' => 'user', 'text' => $text]);

        // Throwaway, never saved: the AI sees a session with no history and no buyer data.
        $this->reply($engine, $text, $this->session());
    }

    private function reply(BotEngine $engine, string $text, ChatSession $session): void
    {
        $ai = app(AiAssistant::class);
        $reply = $ai->isAvailable() ? $ai->answer($session, $text, $this->locale) : null;

        // Carry the in-memory AI state (turns, pending question, profile) to the next press; nothing is saved.
        $this->throwaway = array_intersect_key($session->getAttributes(), array_flip(['ai_turns', 'pending', 'profile', 'greeted_at']));

        $this->addBot(($reply ?? $engine->ask($text, $this->locale, 'admin', learn: false))->toArray());
    }

    private function session(): ChatSession
    {
        $session = new ChatSession(['channel' => 'web', 'locale' => $this->locale]);
        $session->setRawAttributes(array_merge(['ai_turns' => 0], $session->getAttributes(), $this->throwaway));

        return $session;
    }

    public function press(BotEngine $engine, int $message, int $button): void
    {
        $this->authorizeAdmin('bot.manage');

        $picked = $this->messages[$message]['buttons'][$button] ?? null;

        if (! $picked || $picked['url']) {
            return;
        }

        if (in_array($picked['action'], ['ai_option', 'ai_skip', 'ai_cancel'], true)) {
            $session = $this->session();
            $text = app(AiAssistant::class)->resolvePress($session, $picked['action'], (string) $picked['target'], $this->locale);

            if ($text !== null) {
                $this->add(['from' => 'user', 'text' => $text]);
                $this->reply($engine, $text, $session);
            }

            return;
        }

        $this->add(['from' => 'user', 'text' => $picked['label']]);
        $this->addBot($engine->press($picked['action'], $picked['target'], $this->locale, learn: false)->toArray());
    }

    private function addBot(array $reply): void
    {
        $this->add(['from' => 'bot'] + $reply);
    }

    private function add(array $message): void
    {
        $this->messages[] = $message;
        $this->messages = array_slice($this->messages, -self::MAX_MESSAGES);
    }

    public function render()
    {
        return view('livewire.admin.bot.test-chat')->layout('layouts.admin', [
            'title' => __('admin.bot.tab_test'),
            'breadcrumb' => [
                ['label' => __('admin.bot.title'), 'url' => route('admin.bot.index')],
                ['label' => __('admin.bot.tab_test')],
            ],
        ]);
    }
}
