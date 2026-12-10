<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Http\Controllers;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Sunrice\AiAssistant\Attachments\Attachment;
use Sunrice\AiAssistant\Attachments\AttachmentStore;
use Symfony\Component\HttpFoundation\Response;

/**
 * POST /admin/ai-assistant/attachments: one file attached in the chat
 * (the chat uploads each on its own, with progress), kept privately.
 * GET /admin/ai-assistant/attachments/{id}: the file, for the admin who
 * attached it only.
 */
final class AttachmentController
{
    public function store(Request $request, AttachmentStore $store): JsonResponse
    {
        $request->validate(['file' => ['required', 'file']], ['file.uploaded' => __('The file didn\'t finish uploading, or is larger than the server accepts.')]);
        $file = $request->file('file');
        abort_unless($file instanceof UploadedFile, 422);
        /** @var Authenticatable $user */
        $user = $request->user();
        $attachment = $store->store($file, $user->getAuthIdentifier());

        return response()->json([
            'id' => $attachment->id,
            'url' => $attachment->url(),
            'name' => $attachment->name,
            'mediaType' => $attachment->mime,
            'size' => $attachment->size,
        ], 201);
    }

    public function show(Request $request, string $attachment): Response
    {
        /** @var Authenticatable $user */
        $user = $request->user();
        $file = Attachment::query()->whereKey(strtolower($attachment))->where('user_id', (string) $user->getAuthIdentifier())->first();
        abort_if($file === null || ! Storage::disk($file->disk)->exists($file->path), 404);
        $disposition = $file->isImage() || $file->isPdf() ? 'inline' : 'attachment';

        return Storage::disk($file->disk)->response($file->path, $file->name, [
            'Content-Type' => $file->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=86400',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; sandbox",
        ], $disposition);
    }
}
