<?php

namespace App\Livewire\Admin\Writer;

use App\Livewire\Concerns\AuthorizesAdmin;
use App\Models\Article;
use App\Models\Category;
use App\Models\ContentTask;
use App\Models\Setting;
use App\Services\Content\ContentWriter;
use App\Services\TelegramBotService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Claude as a writing assistant: new article drafts, Telegram channel posts,
 * the list of jobs, and (Super Admin) the switch and monthly limit. Only a
 * Super Admin can send a post to the public channel, after a second press.
 */
class Index extends Component
{
    use AuthorizesAdmin;

    protected function adminAccess(): ?string
    {
        return 'content.manage';
    }

    public string $type = 'article';

    public string $locale = 'ru';

    public string $topic = '';

    public string $notes = '';

    /** @var array<int, string> */
    public array $categoryIds = [];

    public ?int $postArticleId = null;

    public string $postLocale = 'ru';

    #[Locked]
    public ?int $editingId = null;

    public string $postText = '';

    #[Locked]
    public bool $confirming = false;

    public bool $enabled = false;

    public int|string $monthlyUsd = 5;

    public function mount(): void
    {
        $this->authorizeAdmin('content.manage');

        $settings = Setting::current();
        $this->enabled = (bool) $settings->content_ai_enabled;
        $this->monthlyUsd = $settings->content_ai_monthly_usd ?? 5;
    }

    public function saveSettings(): void
    {
        $this->authorizeSuperAdmin();

        $this->validate(
            ['enabled' => ['boolean'], 'monthlyUsd' => ['required', 'integer', 'min:1', 'max:500']],
            attributes: ['monthlyUsd' => __('admin.writer.monthly_limit')],
        );

        Setting::current()->update(['content_ai_enabled' => $this->enabled, 'content_ai_monthly_usd' => (int) $this->monthlyUsd]);

        session()->flash('status', __('admin.writer.settings_saved'));
    }

    public function writeDraft(ContentWriter $writer): void
    {
        $this->authorizeAdmin('content.manage');

        $this->validate([
            'type' => ['required', Rule::in(Article::TYPES)],
            'locale' => ['required', Rule::in(config('ribbon.locales'))],
            'topic' => ['required', 'string', 'max:200'],
            'notes' => ['required', 'string', 'min:50', 'max:20000'],
            'categoryIds' => ['array', 'max:20'],
            'categoryIds.*' => [Rule::exists('categories', 'id')],
        ], attributes: ['topic' => __('admin.writer.topic'), 'notes' => __('admin.writer.notes')]);

        $writer->queue('draft', Auth::user(), [
            'target' => 'article',
            'type' => $this->type,
            'locale' => $this->locale,
            'topic' => $this->topic,
            'notes' => $this->notes,
            'categories' => array_map(intval(...), $this->categoryIds),
            'form' => ['type' => $this->type, 'categoryIds' => array_map(strval(...), $this->categoryIds)],
        ]);

        $this->reset('topic', 'notes', 'categoryIds');
        session()->flash('status', __('admin.writer.queued'));
    }

    public function writePost(ContentWriter $writer): void
    {
        $this->authorizeAdmin('content.manage');

        $this->validate([
            'postArticleId' => ['required', 'integer'],
            'postLocale' => ['required', Rule::in(config('ribbon.locales'))],
        ], attributes: ['postArticleId' => __('admin.ui.article')]);

        $article = Article::findOrFail($this->postArticleId);
        abort_unless($article->isPublished(), 422);

        $writer->queue('telegram', Auth::user(), ['target' => 'article', 'locale' => $this->postLocale], $article);

        $this->postArticleId = null;
        session()->flash('status', __('admin.writer.queued'));
    }

    public function retry(int $id, ContentWriter $writer): void
    {
        $this->authorizeAdmin('content.manage');

        if ($reason = $writer->blockedBy()) {
            $this->addError('writer', __('admin.writer.error.'.$reason));

            return;
        }

        ContentTask::whereKey($id)->where('status', 'failed')->update(['status' => 'queued', 'error' => null]);
    }

    private function editablePost(int $id): ContentTask
    {
        return ContentTask::where('kind', 'telegram')->where('status', 'ready')->whereNull('published_at')->findOrFail($id);
    }

    public function editPost(int $id): void
    {
        $this->authorizeAdmin('content.manage');

        $task = $this->editablePost($id);
        $this->editingId = $task->id;
        $this->postText = $task->result['text'];
        $this->confirming = false;
        $this->resetErrorBag();
    }

    public function closePost(): void
    {
        $this->reset('editingId', 'postText', 'confirming');
    }

    /** Any edit after the first press needs a new confirmation. */
    public function updatedPostText(): void
    {
        $this->confirming = false;
    }

    public function savePost(): void
    {
        $this->authorizeAdmin('content.manage');

        $task = $this->editablePost((int) $this->editingId);
        $this->validate(['postText' => ['required', 'string', 'max:3500']], attributes: ['postText' => __('admin.writer.post_text')]);

        $task->update(['result' => ['text' => trim($this->postText)] + $task->result]);
    }

    public function askToPublish(): void
    {
        $this->authorizeSuperAdmin();
        $this->savePost();

        if (str_contains($this->postText, ContentWriter::GAP)) {
            $this->addError('postText', __('admin.writer.error.gaps_left'));

            return;
        }

        if (! $this->channel()) {
            $this->addError('postText', __('admin.writer.error.no_channel'));

            return;
        }

        $this->confirming = true;
    }

    public function publishPost(TelegramBotService $telegram): void
    {
        $this->authorizeSuperAdmin();
        abort_unless($this->confirming, 403);

        $task = $this->editablePost((int) $this->editingId);
        $token = Setting::current()->effectiveTelegramBotToken();
        $channel = $this->channel();
        $this->confirming = false;

        // Claimed first, so a double press can't post twice.
        if (! $token || ! $channel || ! $task->article?->isPublished()
            || ! ContentTask::whereKey($task->id)->whereNull('published_at')->update(['published_at' => now(), 'published_by' => Auth::id()])) {
            $this->addError('postText', __('admin.writer.error.not_posted'));

            return;
        }

        $url = $task->article->publicUrl($task->input['locale']).'?utm_source=telegram&utm_medium=channel&utm_campaign=article-'.$task->article_id;

        if ($telegram->sendMessage($token, $channel, $task->result['text']."\n\n".$url) === null) {
            ContentTask::whereKey($task->id)->update(['published_at' => null, 'published_by' => null]);
            $this->addError('postText', __('admin.writer.error.not_posted'));

            return;
        }

        $this->closePost();
        session()->flash('status', __('admin.writer.posted'));
    }

    /** "@name" from the public channel link in Settings. */
    private function channel(): ?string
    {
        return preg_match('#^https?://(?:t\.me|telegram\.me)/([A-Za-z]\w{3,31})/?$#', (string) Setting::current()->telegram_channel_url, $match) ? '@'.$match[1] : null;
    }

    public function render(ContentWriter $writer)
    {
        $tasks = ContentTask::with(['article', 'user'])->where('input->target', 'article')->latest('id')->limit(30)->get()
            // A translation of a form nobody saved can only be reopened by its author.
            ->reject(fn (ContentTask $task) => ! $task->article_id && $task->kind !== 'draft' && $task->user_id !== Auth::id());

        return view('livewire.admin.writer.index', [
            'tasks' => $tasks,
            'waiting' => $tasks->contains(fn (ContentTask $task) => $task->isWaiting()),
            'blocked' => $writer->blockedBy(),
            'spent' => $writer->spentThisMonth(),
            'limit' => $writer->monthlyLimit(),
            'isSuper' => Gate::allows('super-admin'),
            'channel' => $this->channel(),
            'categories' => Category::where('is_active', true)->orderBy('sort_order')->get(),
            'articles' => Article::whereNotNull('published_at')->where('published_at', '<=', now())->latest('published_at')->get(),
        ])->layout('layouts.admin', [
            'title' => __('admin.writer.title'),
            'breadcrumb' => [['label' => __('admin.writer.title')]],
        ]);
    }
}
