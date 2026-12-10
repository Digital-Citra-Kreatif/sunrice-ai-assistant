<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Changes;

use Sunrice\Cms\Models\EntryTranslation;

/** An entry translation's draft and live version, as undo puts them back. */
final class EntrySnapshot
{
    /** @return array<string, mixed> */
    public static function of(EntryTranslation $translation): array
    {
        $translation->refresh();

        return [
            'entry_id' => $translation->entry_id,
            'locale' => $translation->locale,
            'status' => $translation->status,
            'published_at' => $translation->published_at?->toIso8601String(),
            'draft' => ['title' => $translation->draft_title, 'slug' => $translation->draft_slug, 'data' => $translation->draft_data],
            'live' => $translation->isPublished() ? ['title' => $translation->title, 'slug' => $translation->slug, 'data' => $translation->data ?? []] : null,
        ];
    }

    /**
     * What the card compares: the draft's title, slug and fields, and whether it's published.
     *
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    public static function visible(array $snapshot): array
    {
        return ['published' => $snapshot['status'] === EntryTranslation::PUBLISHED, 'title' => $snapshot['draft']['title'],
            'slug' => $snapshot['draft']['slug'], ...((array) $snapshot['draft']['data'])];
    }
}
