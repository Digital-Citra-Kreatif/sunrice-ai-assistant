<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Tools\Write;

use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Tools\Request;
use Sunrice\Admin\Actions\Media\SaveMediaFolder;
use Sunrice\Admin\Actions\Media\UploadMedia;
use Sunrice\Admin\Activity\ActivityLog;
use Sunrice\Admin\Ai\AiUpload;
use Sunrice\Admin\Media\MediaFolder;
use Sunrice\AiAssistant\Attachments\Attachment;
use Sunrice\AiAssistant\Support\AssistantContext;
use Sunrice\AiAssistant\Tools\AssistantTool;
use Sunrice\AiAssistant\Tools\ToolRefusal;

/**
 * Copies a file the admin attached in the chat into the media library
 * (folder "AI uploads {date time}"), so it can be used in the store: a
 * product photo, a page image. Attachments only go there when asked.
 */
final class SaveAttachment extends AssistantTool
{
    public function name(): string
    {
        return 'save_attachment';
    }

    public function description(): string
    {
        return 'Only when the admin wants an attached file used in the store (product photo, page image): copy it into the media library and get its media id. Not for reading it.';
    }

    public function area(): string
    {
        return 'content';
    }

    protected function parameters(JsonSchema $schema): array
    {
        return [
            'attachment_id' => $schema->string()->description('The attachment id shown with the attached file.')->required(),
            'title' => $schema->string()->description('Media title (default: the file name).'),
            'alt' => $schema->string()->description('Alt text for an image.'),
        ];
    }

    public function availableTo(Authorizable $user): bool
    {
        return parent::availableTo($user) && $user->can('sunrice.media.upload');
    }

    /** @return array<string, mixed> */
    protected function run(Request $request): array
    {
        $user = app(AssistantContext::class)->user;
        $userId = $user instanceof Authenticatable ? (string) $user->getAuthIdentifier() : '';
        $id = strtolower(trim((string) ($request['attachment_id'] ?? '')));
        $attachment = $id === '' ? null : Attachment::query()->whereKey($id)->where('user_id', $userId)->first();
        if ($attachment === null) {
            throw new ToolRefusal('No attached file has that id. Use the id shown with the file the admin attached.');
        }
        $path = $attachment->localPath();
        $file = new UploadedFile($path, $attachment->name, $attachment->mime, null, true);
        $title = trim((string) ($request['title'] ?? ''));
        $alt = trim((string) ($request['alt'] ?? ''));
        try {
            $media = app(ActivityLog::class)->withSource('ai', 'AI assistant', fn () => app(UploadMedia::class)->handle($file, array_filter([
                'folder_id' => $this->folder($attachment),
                'title' => $title !== '' ? $title : null,
                'alt' => $alt !== '' ? $alt : null,
                'uploaded_by' => $userId !== '' ? $userId : null,
            ], fn ($value) => $value !== null)));
        } catch (ValidationException $e) {
            throw new ToolRefusal(collect($e->errors())->flatten()->implode(' '));
        }

        return [
            'media_id' => $media->id,
            'filename' => $media->filename,
            'url' => $media->url(),
            'folder' => $media->folder_id !== null ? MediaFolder::query()->whereKey($media->folder_id)->value('name') : null,
        ];
    }

    /** The "AI uploads {date time}" folder for the time the file was attached (shared with the files attached with it). */
    private function folder(Attachment $attachment): ?int
    {
        $name = 'AI uploads '.($attachment->created_at ?? now())->copy()->setTimezone(AiUpload::timezone())->format('Y-m-d H:i');
        $existing = MediaFolder::query()->whereNull('parent_id')->where('name', $name)->value('id');
        if ($existing !== null) {
            return (int) $existing;
        }
        try {
            return app(SaveMediaFolder::class)->handle($name)->id;
        } catch (ValidationException) {
            return null;
        }
    }
}
