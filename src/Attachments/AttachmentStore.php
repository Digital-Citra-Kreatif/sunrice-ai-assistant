<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Attachments;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Sunrice\Admin\Media\FileContent;
use Sunrice\Admin\Media\MediaConfig;

/**
 * Keeps the files attached in the chat: checks each one (type, content,
 * size) and stores it privately, per admin.
 */
final class AttachmentStore
{
    /** What the content may really be, per extension (whatever the name says). */
    private const CONTENT = [
        'pdf' => ['application/pdf'],
        'docx' => ['application/zip', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/octet-stream'],
        'xlsx' => ['application/zip', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/octet-stream'],
    ];

    /** @return array<string, string> extension => type */
    public static function types(): array
    {
        return array_filter((array) config('ai-assistant.attachments.types', []), 'is_string');
    }

    public static function maxKb(): int
    {
        return max(1, (int) config('ai-assistant.attachments.max_kb', 10240));
    }

    public static function maxTotalKb(): int
    {
        return max(1, (int) config('ai-assistant.attachments.max_total_kb', 30720));
    }

    public static function maxFiles(): int
    {
        return max(1, (int) config('ai-assistant.attachments.max_files', 10));
    }

    /** @throws ValidationException */
    public function store(UploadedFile $file, string|int $userId): Attachment
    {
        $name = Str::limit(trim(str_replace(['/', '\\', "\0"], '', $file->getClientOriginalName())), 200, '') ?: 'file';
        $extension = strtolower($file->getClientOriginalExtension());
        $types = self::types();
        if (! isset($types[$extension])) {
            throw ValidationException::withMessages(['file' => __(':name can\'t be attached. Allowed: :allowed.', ['name' => $name, 'allowed' => implode(', ', array_keys($types))])]);
        }
        if ($file->getSize() > self::maxKb() * 1024) {
            throw ValidationException::withMessages(['file' => __(':name is larger than :size.', ['name' => $name, 'size' => self::readable(self::maxKb())])]);
        }
        $this->checkContent($file, $extension, $name);

        $disk = (string) config('ai-assistant.attachments.disk', 'local');
        $directory = trim((string) config('ai-assistant.attachments.directory', 'ai-assistant/attachments'), '/').'/'.Str::slug((string) $userId, '_');
        $id = (string) Str::uuid7();
        $path = $file->storeAs($directory, $id.'.'.$extension, ['disk' => $disk]);
        if (! is_string($path)) {
            throw ValidationException::withMessages(['file' => __(':name could not be saved. Try again.', ['name' => $name])]);
        }

        return Attachment::query()->create([
            'id' => $id,
            'user_id' => (string) $userId,
            'name' => $name,
            'extension' => $extension,
            'mime' => $types[$extension],
            'size' => (int) $file->getSize(),
            'disk' => $disk,
            'path' => $path,
        ]);
    }

    /**
     * The admin's attachments with these ids, in the order given; null when
     * one isn't theirs (or doesn't exist).
     *
     * @param  list<string>  $ids
     * @return Collection<int, Attachment>|null
     */
    public function owned(array $ids, string|int $userId): ?Collection
    {
        $found = Attachment::query()->whereKey($ids)->where('user_id', (string) $userId)->get()->keyBy('id');
        $ordered = collect($ids)->map(fn (string $id) => $found->get($id));

        return $ordered->contains(null) ? null : $ordered->filter()->values();
    }

    private function checkContent(UploadedFile $file, string $extension, string $name): void
    {
        $detected = strtolower((string) $file->getMimeType());
        $bad = fn () => ValidationException::withMessages(['file' => __(':name isn\'t a valid .:extension file.', ['name' => $name, 'extension' => $extension])]);
        if (in_array($detected, MediaConfig::BLOCKED_MIME_TYPES, true)) {
            throw $bad();
        }
        if (in_array($extension, FileContent::IMAGE_EXTENSIONS, true)) {
            if (FileContent::containsPhp($file) || ! FileContent::matchesExtension($file)) {
                throw $bad();
            }

            return;
        }
        if (isset(self::CONTENT[$extension])) {
            if (! in_array($detected, self::CONTENT[$extension], true)) {
                throw $bad();
            }

            return;
        }
        // CSV, text, Markdown, JSON: text, not a binary file renamed.
        if (! str_starts_with($detected, 'text/') && ! in_array($detected, ['application/json', 'application/csv', 'inode/x-empty', 'application/x-empty'], true)) {
            throw $bad();
        }
    }

    public static function readable(int $kb): string
    {
        return $kb >= 1024 ? round($kb / 1024, 1).' MB' : $kb.' KB';
    }
}
