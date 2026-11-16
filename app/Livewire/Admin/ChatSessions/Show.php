<?php

namespace App\Livewire\Admin\ChatSessions;

use App\Livewire\Concerns\AuthorizesAdmin;
use App\Models\ChatSession;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** One chat session's transcript (buyer PII): Super Admin only. */
class Show extends Component
{
    use AuthorizesAdmin;

    protected function adminAccess(): ?string
    {
        return 'super-admin';
    }

    #[Locked]
    public int $sessionId = 0;

    public function mount(ChatSession $session): void
    {
        $this->authorizeSuperAdmin();
        $this->sessionId = $session->id;
    }

    public function render()
    {
        $this->authorizeSuperAdmin();

        $session = ChatSession::query()->findOrFail($this->sessionId);
        $messages = $session->messages()->orderBy('id')->get();

        return view('livewire.admin.chat-sessions.show', ['session' => $session, 'messages' => $messages])
            ->layout('layouts.admin', [
                'title' => __('admin.chat_sessions.title'),
                'breadcrumb' => [
                    ['label' => __('admin.chat_sessions.title'), 'url' => route('admin.chat-sessions.index')],
                    ['label' => trim($session->first_name.' '.$session->surname)],
                ],
            ]);
    }
}
