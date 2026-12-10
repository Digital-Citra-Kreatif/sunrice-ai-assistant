<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Attachments;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * A file attached in the chat, on a private disk. Only the admin who
 * attached it can open it; messages name it by its URL.
 *
 * @property string $id
 * @property string $user_id
 * @property string|null $conversation_id
 * @property string $name
 * @property string $extension
 * @property string $mime
 * @property int $size
 * @property string $disk
 * @property string $path
 * @property Carbon|null $created_at
 */
final class Attachment extends Model
{
    use HasUuids;

    protected $table = 'ai_assistant_attachments';

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['size' => 'integer'];
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mime, 'image/');
    }

    public function isPdf(): bool
    {
        return $this->extension === 'pdf';
    }

    public function contents(): string
    {
        return (string) Storage::disk($this->disk)->get($this->path);
    }

    /** A local copy of the file to read (the disk's own path when it is local). */
    public function localPath(): string
    {
        $disk = Storage::disk($this->disk);
        try {
            $path = $disk->path($this->path);
            if (is_file($path)) {
                return $path;
            }
        } catch (\Throwable) {
            // Not a local disk.
        }
        $copy = tempnam(sys_get_temp_dir(), 'aia').'.'.$this->extension;
        file_put_contents($copy, $this->contents());

        return $copy;
    }

    /** The URL the chat names it by, relative so it survives a domain change. */
    public function url(): string
    {
        return route('sunrice.admin.ai-assistant.attachments.show', $this->id, false);
    }

    /** "12 KB", "3.4 MB". */
    public function readableSize(): string
    {
        return $this->size >= 1024 * 1024 ? round($this->size / 1048576, 1).' MB' : max(1, (int) round($this->size / 1024)).' KB';
    }

    /** The attachment id in a URL the chat sent, if it is one of ours. */
    public static function idFromUrl(string $url): ?string
    {
        return preg_match('#/ai-assistant/attachments/([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})(?:[?\#]|$)#i', $url, $m) === 1 ? strtolower($m[1]) : null;
    }
}
