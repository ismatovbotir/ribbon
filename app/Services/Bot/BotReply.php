<?php

namespace App\Services\Bot;

/**
 * One bot message for any channel. Buttons: list of
 * ['label' => string, 'action' => string, 'target' => string, 'url' => ?string].
 * A button with a url is a link; the rest are presses sent back to the engine.
 */
final class BotReply
{
    /**
     * @param  'answer'|'finder'|'fallback'|'form'  $kind
     * @param  list<array{label: string, action: string, target: string, url: ?string}>  $buttons
     * @param  'lead'|'handoff'|null  $form
     * @param  array{question?: array{text: string, options: list<string>}|null, links?: list<array{type: string, label: string, url: string}>, profile?: array<string, string>|null}  $meta  AI extras; [] for rule-bot replies
     */
    public function __construct(
        public readonly string $kind,
        public readonly string $text,
        public readonly array $buttons = [],
        public readonly ?int $answerId = null,
        public readonly ?string $matchedBy = null,
        public readonly ?string $form = null,
        public readonly array $meta = [],
    ) {}

    public function toArray(): array
    {
        return [
            'kind' => $this->kind,
            'text' => $this->text,
            'buttons' => $this->buttons,
            'answerId' => $this->answerId,
            'matchedBy' => $this->matchedBy,
            'form' => $this->form,
            'meta' => $this->meta,
        ];
    }

    /** Plain text for the transcript / AI history: the message plus the question it asked. */
    public function transcriptText(): string
    {
        $question = $this->meta['question']['text'] ?? null;

        return $question ? trim($this->text."\n".$question) : $this->text;
    }
}
