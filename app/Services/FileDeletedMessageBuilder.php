<?php

namespace App\Services;

use App\Enums\DeletionReason;
use App\Models\StoredFile;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * Builds the "file deleted" notification message published to RabbitMQ.
 */
class FileDeletedMessageBuilder
{
    /**
     * @return array<string, mixed>
     */
    public function build(StoredFile $file, DeletionReason $reason, CarbonInterface $deletedAt): array
    {
        $cause = match ($reason) {
            DeletionReason::Manual => 'it was deleted manually',
            DeletionReason::Expired => 'its retention period expired',
        };

        return [
            'message_id' => (string) Str::uuid(),
            'type' => 'file.deleted',
            'occurred_at' => $deletedAt->toIso8601String(),
            'to' => (string) config('files.notify_email'),
            'subject' => "File \"{$file->original_name}\" was deleted",
            'body' => "The file \"{$file->original_name}\" was deleted on {$deletedAt->toDayDateTimeString()} ({$deletedAt->tzName}) because {$cause}.",
            'file' => [
                'uuid' => $file->uuid,
                'original_name' => $file->original_name,
                'mime_type' => $file->mime_type,
                'size_bytes' => $file->size_bytes,
                'uploaded_at' => $file->created_at->toIso8601String(),
                'deleted_at' => $deletedAt->toIso8601String(),
                'reason' => $reason->value,
            ],
        ];
    }
}
