<?php

namespace App\Livewire\Admin\Assistant;

use App\Livewire\Concerns\AuthorizesAdmin;
use App\Services\Content\AdminAssistant;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/**
 * Free chat with AI for the Super Admin. The conversation lives in the
 * person's own session (nothing is stored in the database but the cost of
 * each answer) and is rebuilt from there on every request, so nothing the
 * browser sends can rewrite earlier messages.
 */
class Index extends Component
{
    use AuthorizesAdmin;

    /** Messages kept in the session; older ones drop off. */
    private const KEEP = 60;

    public string $question = '';

    protected function adminAccess(): ?string
    {
        return 'super-admin';
    }

    private function key(): string
    {
        return 'admin_assistant.'.Auth::id();
    }

    /** @return list<array{role: string, text: string}> */
    private function conversation(): array
    {
        return array_values(array_filter((array) session($this->key(), []), fn ($m) => is_array($m) && isset($m['role'], $m['text'])));
    }

    public function ask(AdminAssistant $assistant): void
    {
        $this->authorizeSuperAdmin();
        $this->resetErrorBag();

        $this->validate(['question' => ['required', 'string', 'max:'.AdminAssistant::QUESTION_CHARS]], attributes: ['question' => __('admin.ai.question')]);

        $history = [...$this->conversation(), ['role' => 'user', 'text' => trim($this->question)]];

        try {
            $answer = $assistant->reply(Auth::user(), $history);
        } catch (ValidationException $e) {
            // The question stays in the box so it can be sent again.
            $this->addError('ai', $e->validator->errors()->first());

            return;
        }

        $history[] = ['role' => 'assistant', 'text' => $answer];
        session([$this->key() => array_slice($history, -self::KEEP)]);
        $this->question = '';
        $this->dispatch('assistant-answered');
    }

    public function clear(): void
    {
        $this->authorizeSuperAdmin();

        session()->forget($this->key());
        $this->resetErrorBag();
    }

    public function render(AdminAssistant $assistant)
    {
        return view('livewire.admin.assistant.index', [
            'messages' => $this->conversation(),
            'blocked' => $assistant->blockedBy(),
        ])->layout('layouts.admin', [
            'title' => __('admin.ai.chat_title'),
            'breadcrumb' => [['label' => __('admin.ai.chat_title')]],
        ]);
    }
}
