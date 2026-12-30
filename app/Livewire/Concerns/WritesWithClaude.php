<?php

namespace App\Livewire\Concerns;

use App\Models\Article;
use App\Models\ContentTask;
use App\Models\Page;
use App\Services\Content\ContentWriter;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;

/**
 * "Write with Claude" on a form with per-language fields (articles, pages).
 * Works on what is in the form now, saved or not. The result goes back into
 * the form only when the person presses the button, and only Save stores it.
 */
trait WritesWithClaude
{
    #[Locked]
    public ?int $writerTaskId = null;

    public string $writerLocale = 'uz';

    public bool $writerOverwrite = false;

    /** Notes about the text just put into the form. */
    #[Locked]
    public ?array $writerNotes = null;

    /** Part of the rich text editors' key: they load their text only once. */
    #[Locked]
    public int $editorVersion = 0;

    /** @return array<string, string> field name for Claude => component property */
    abstract protected function writerFields(): array;

    abstract protected function writerRecord(): Article|Page|null;

    /** 'article' or 'page'. */
    abstract protected function writerTarget(): string;

    /** Form values besides the texts, to restore a form that was never saved. */
    protected function writerExtras(): array
    {
        return [];
    }

    private function writerValues(string $locale): array
    {
        return array_map(fn (string $property) => $this->{$property}[$locale] ?? '', $this->writerFields());
    }

    private function writerReady(string $locale): bool
    {
        return filled($this->title[$locale] ?? null) && filled(trim(strip_tags($this->body[$locale] ?? '')));
    }

    public function translateWithClaude(ContentWriter $writer): void
    {
        $this->authorizeAdmin($this->adminAccess());

        if (! $this->writerCheckSource()) {
            return;
        }

        $targets = array_values(array_filter(
            config('ribbon.locales'),
            fn (string $locale) => $locale !== $this->writerLocale && ($this->writerOverwrite || ! $this->writerReady($locale)),
        ));

        if ($targets === []) {
            $this->addError('writer', __('admin.writer.error.nothing_to_translate'));

            return;
        }

        $this->writerQueue($writer, 'translate', ['source' => $this->writerLocale, 'targets' => $targets]);
    }

    protected function writerCheckSource(): bool
    {
        $this->resetErrorBag('writer');

        // The language and texts are client-controlled.
        abort_unless(in_array($this->writerLocale, config('ribbon.locales'), true), 422);

        if ($this->writerTask()?->isWaiting()) {
            return false;
        }

        if (! $this->writerReady($this->writerLocale)) {
            $this->addError('writer', __('admin.writer.error.source_empty', ['locale' => strtoupper($this->writerLocale)]));

            return false;
        }

        return true;
    }

    protected function writerQueue(ContentWriter $writer, string $kind, array $input): void
    {
        $form = [];

        foreach ($this->writerFields() as $property) {
            $form[$property] = $this->{$property};
        }

        $this->writerNotes = null;
        $this->writerTaskId = $writer->queue($kind, Auth::user(), $input + [
            'target' => $this->writerTarget(),
            'fields' => $this->writerValues($this->writerLocale),
            'form' => $form + $this->writerExtras(),
        ], $this->writerRecord())->id;
    }

    protected function writerTask(): ?ContentTask
    {
        return $this->writerTaskId ? ContentTask::find($this->writerTaskId) : null;
    }

    /** Opens a finished task from ?task=ID (the Claude page links here). */
    protected function openWriterTask(): void
    {
        $record = $this->writerRecord();
        $task = ContentTask::query()
            ->whereIn('kind', ['draft', 'translate', 'improve'])
            ->where('status', 'ready')
            ->where('input->target', $this->writerTarget())
            ->where($this->writerTarget().'_id', $record?->id)
            ->find(request()->integer('task'));

        // An unsaved form belongs to no record, so only its author may open it
        // (except article drafts, which are listed for all content staff).
        if (! $task || (! $record && $task->kind !== 'draft' && $task->user_id !== Auth::id())) {
            return;
        }

        if (! $record) {
            foreach ($task->input['form'] ?? [] as $property => $value) {
                $this->{$property} = $value;
            }
        }

        $this->writerTaskId = $task->id;
        $this->applyWriterTask();
    }

    public function applyWriterTask(): void
    {
        $this->authorizeAdmin($this->adminAccess());

        $task = $this->writerTask();

        if ($task?->status !== 'ready') {
            return;
        }

        foreach ($task->result['locales'] as $locale => $fields) {
            foreach ($this->writerFields() as $field => $property) {
                if (array_key_exists($field, $fields)) {
                    $this->{$property}[$locale] = $fields[$field];
                }
            }
        }

        $this->writerNotes = [
            'changes' => $task->result['changes'] ?? [],
            'numbers' => $task->result['numbers'] ?? [],
            'gaps' => str_contains(json_encode($task->result['locales']), ContentWriter::GAP),
        ];
        $this->writerLocale = $task->input['source'] ?? $task->input['locale'];
        $this->writerTaskId = null;
        $this->editorVersion++;
        $this->resetErrorBag();
    }

    public function dismissWriterTask(): void
    {
        $this->writerTaskId = null;
        $this->writerNotes = null;
    }

    /** @return array<string, mixed> */
    protected function writerViewData(): array
    {
        $writer = app(ContentWriter::class);

        return [
            'writerTask' => $this->writerTask(),
            'writerBlocked' => $writer->blockedBy(),
            'writerCanImprove' => method_exists($this, 'improveWithClaude'),
        ];
    }
}
