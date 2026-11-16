<?php

namespace App\Livewire\Admin\ChatSessions;

use App\Livewire\Concerns\AuthorizesAdmin;
use App\Models\ChatSession;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Registered consultant-chat visitors (web + Telegram). Name and phone are
 * buyer PII, so Super Admin only: the route has `super_admin`, and this
 * component re-checks on every request and action.
 */
class Index extends Component
{
    use AuthorizesAdmin;
    use WithPagination;

    protected function adminAccess(): ?string
    {
        return 'super-admin';
    }

    #[Url(as: 'q', history: true)]
    public string $search = '';

    public function mount(): void
    {
        $this->authorizeSuperAdmin();
    }

    public function updatedSearch(): void
    {
        $this->authorizeSuperAdmin();
        $this->resetPage();
    }

    public function render()
    {
        $this->authorizeSuperAdmin();

        $term = trim($this->search);
        $digits = preg_replace('/\D/', '', $term);
        $like = '%'.addcslashes($term, '%_\\').'%';

        $sessions = ChatSession::query()
            ->when($term !== '', function ($q) use ($like, $digits) {
                $q->where(function ($q) use ($like, $digits) {
                    $q->where('first_name', 'like', $like)
                        ->orWhere('surname', 'like', $like)
                        ->orWhere('phone', 'like', $like);

                    if ($digits !== '') {
                        // Phones are stored as typed ("+998 (90) 111-22-33"): compare digits to digits.
                        $stripped = 'phone';

                        foreach ([' ', '-', '(', ')', '+', '.'] as $char) {
                            $stripped = "REPLACE({$stripped}, '{$char}', '')";
                        }

                        $q->orWhereRaw("{$stripped} LIKE ?", ['%'.$digits.'%']);
                    }
                });
            })
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->paginate(25);

        return view('livewire.admin.chat-sessions.index', ['sessions' => $sessions])
            ->layout('layouts.admin', [
                'title' => __('admin.chat_sessions.title'),
                'breadcrumb' => [['label' => __('admin.chat_sessions.title')]],
            ]);
    }
}
