<?php

namespace App\Livewire\Concerns;

use App\Services\Content\AdminAssistant;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * "Fill the other languages" button of an admin form (Super Admin only):
 * what is typed in the open language is translated by AI into the languages
 * that are still empty. Filled languages are never replaced and nothing is
 * saved: the person reads the result and saves the form as usual.
 *
 * The component lists the properties this may touch in AI_TEXT_FIELDS: each
 * a plain-text array keyed by locale. Used together with AuthorizesAdmin.
 */
trait FillsLanguagesWithAi
{
    /**
     * @param  string  $from  the language that is filled in
     * @param  list<string>  $fields  which of the form's fields to fill
     */
    public function aiFillLanguages(string $from, array $fields = []): void
    {
        $this->authorizeSuperAdmin();
        $this->resetErrorBag('ai');

        $locales = config('ribbon.locales');

        if (! in_array($from, $locales, true)) {
            return;
        }

        // Both arguments come from the browser: only this form's own listed fields are touched.
        $fields = array_values(array_intersect(self::AI_TEXT_FIELDS, array_filter($fields, 'is_string')));
        $texts = [];

        foreach ($fields as $field) {
            $values = (array) $this->{$field};
            $source = trim((string) ($values[$from] ?? ''));
            $hasEmpty = collect($locales)->contains(fn (string $locale) => $locale !== $from && blank($values[$locale] ?? null));

            if ($source !== '' && $hasEmpty) {
                $texts[$field] = $source;
            }
        }

        if ($texts === []) {
            $this->addError('ai', __('admin.ai.nothing_to_fill', ['locale' => strtoupper($from)]));

            return;
        }

        if (collect($texts)->contains(fn (string $text) => mb_strlen($text) > AdminAssistant::FIELD_CHARS)) {
            $this->addError('ai', __('admin.ai.too_long'));

            return;
        }

        try {
            $filled = app(AdminAssistant::class)->fillLanguages(Auth::user(), $texts, $from);
        } catch (ValidationException $e) {
            $this->addError('ai', $e->validator->errors()->first());

            return;
        }

        foreach ($filled as $field => $translations) {
            $values = (array) $this->{$field};

            foreach ($translations as $locale => $text) {
                if (in_array($locale, $locales, true) && blank($values[$locale] ?? null) && $text !== '') {
                    $values[$locale] = $text;
                }
            }

            $this->{$field} = $values;
        }
    }
}
