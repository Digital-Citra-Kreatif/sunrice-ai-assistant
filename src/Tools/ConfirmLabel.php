<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Tools;

use Illuminate\Support\Str;
use Sunrice\Admin\Media\Media;
use Sunrice\Admin\Panel;
use Sunrice\Cms\Models\Entry;
use Throwable;

/**
 * The Confirm card's one line, in plain words: what will happen and to
 * what ("Move to trash: page “About us”", "Cancel order #1042"). Never a
 * tool name: a tool without its own label reads "Confirm this change".
 */
final class ConfirmLabel
{
    /** @param  array<string, mixed>  $arguments */
    public function for(string $tool, array $arguments, ?string $error = null, string $language = 'en'): string
    {
        $id = $language === 'id';
        $trash = $id ? 'Pindahkan ke sampah' : 'Move to trash';

        $label = match ($tool) {
            'cms_trash_entry' => $this->trashing($trash, $this->entry($arguments['id'] ?? null), $id ? 'entri' : 'entry'),
            'manage_media' => $this->trashing($trash, $this->media($arguments['id'] ?? null), 'file'),
            'delete_record' => $this->trashing($trash, $this->record($arguments['resource'] ?? null, $arguments['id'] ?? null), $id ? 'data' : 'record'),
            default => $this->fromError($error),
        };

        return $label ?? ($id ? 'Konfirmasi perubahan ini' : 'Confirm this change');
    }

    /** @param  array{0: string, 1: ?string}|null  $what  [kind, name] */
    private function trashing(string $verb, ?array $what, string $fallbackKind): string
    {
        [$kind, $name] = $what ?? [$fallbackKind, null];

        return $verb.': '.$kind.($name !== null && $name !== '' ? ' “'.Str::limit($name, 80).'”' : '');
    }

    /**
     * Commerce asks in a sentence: "This will cancel order #1042. Ask the user first, …" → "Cancel order #1042".
     */
    private function fromError(?string $error): ?string
    {
        if ($error === null || preg_match('/This will (.+?)\.\s*Ask the user/s', $error, $m) !== 1) {
            return null;
        }

        return Str::ucfirst(Str::limit(trim($m[1]), 120));
    }

    /** @return array{0: string, 1: ?string}|null */
    private function entry(mixed $id): ?array
    {
        if ((! is_int($id) && ! (is_string($id) && ctype_digit($id))) || ! class_exists(Entry::class)) {
            return null;
        }
        try {
            $entry = Entry::query()->withTrashed()->with('collection', 'translations')->find((int) $id);
            if ($entry === null) {
                return null;
            }
            $collection = (string) $entry->collection->title;
            $kind = $collection !== '' ? Str::lower(Str::singular($collection)) : 'entry';

            $translation = $entry->mainTranslation();

            // A draft that was never published has only its draft title.
            return [$kind, $translation === null ? null : ($translation->draft_title ?: $translation->title)];
        } catch (Throwable) {
            return null;
        }
    }

    /** @return array{0: string, 1: ?string}|null */
    private function media(mixed $id): ?array
    {
        if (! is_int($id) && ! (is_string($id) && ctype_digit($id))) {
            return null;
        }
        try {
            $file = Media::query()->withTrashed()->find((int) $id);

            return $file === null ? null : ['file', (string) ($file->title ?: $file->filename)];
        } catch (Throwable) {
            return null;
        }
    }

    /** @return array{0: string, 1: ?string}|null */
    private function record(mixed $resource, mixed $id): ?array
    {
        if (! is_string($resource) || (! is_int($id) && ! is_string($id))) {
            return null;
        }
        try {
            $registered = app(Panel::class)->getResources()[$resource] ?? null;
            if ($registered === null) {
                return null;
            }
            $class = $registered->class;
            $record = $class::query()->whereKey($id)->first();

            return [Str::lower($class::singularLabel()), $record === null ? null : $class::title($record)];
        } catch (Throwable) {
            return null;
        }
    }
}
