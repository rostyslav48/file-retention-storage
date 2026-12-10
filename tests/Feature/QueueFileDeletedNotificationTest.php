<?php

namespace Tests\Feature;

use App\Enums\DeletionReason;
use App\Events\FileDeleted;
use App\Jobs\PublishFileDeletedMessage;
use App\Listeners\QueueFileDeletedNotification;
use App\Models\StoredFile;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class QueueFileDeletedNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->freezeSecond();
    }

    public function test_listener_runs_synchronously(): void
    {
        $this->assertNotInstanceOf(ShouldQueue::class, app(QueueFileDeletedNotification::class));
    }

    public function test_queues_the_contract_message_on_the_database_connection(): void
    {
        $file = StoredFile::factory()->create([
            'original_name' => 'report.pdf',
            'size_bytes' => 123,
            'created_at' => now()->subHour(),
        ]);

        app(QueueFileDeletedNotification::class)->handle(new FileDeleted($file, DeletionReason::Manual, now()));

        Queue::assertPushed(PublishFileDeletedMessage::class, 1);
        Queue::assertPushed(PublishFileDeletedMessage::class, function (PublishFileDeletedMessage $job) use ($file): bool {
            $message = $job->message;

            $this->assertTrue(Str::isUuid($message['message_id']));
            $this->assertNotSame('', $message['body']);
            unset($message['message_id'], $message['body']);

            $this->assertSame([
                'type' => 'file.deleted',
                'occurred_at' => now()->toIso8601String(),
                'to' => 'notify@example.com',
                'subject' => 'File "report.pdf" was deleted',
                'file' => [
                    'uuid' => $file->uuid,
                    'original_name' => 'report.pdf',
                    'mime_type' => 'application/pdf',
                    'size_bytes' => 123,
                    'uploaded_at' => now()->subHour()->toIso8601String(),
                    'deleted_at' => now()->toIso8601String(),
                    'reason' => 'manual',
                ],
            ], $message);

            return $job->connection === 'database';
        });
    }

    public function test_reason_and_deletion_time_come_from_the_event(): void
    {
        $file = StoredFile::factory()->create();
        $deletedAt = now()->subMinutes(5);

        app(QueueFileDeletedNotification::class)->handle(new FileDeleted($file, DeletionReason::Expired, $deletedAt));

        Queue::assertPushed(
            PublishFileDeletedMessage::class,
            fn (PublishFileDeletedMessage $job): bool => $job->message['file']['reason'] === 'expired'
                && $job->message['file']['deleted_at'] === $deletedAt->toIso8601String()
                && $job->message['occurred_at'] === $deletedAt->toIso8601String()
        );
    }
}
