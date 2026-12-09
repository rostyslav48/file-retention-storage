<?php

namespace Tests\Feature;

use App\Contracts\NotificationPublisher;
use App\Enums\DeletionReason;
use App\Jobs\PublishFileDeletedMessage;
use App\Models\StoredFile;
use App\Services\FileDeleter;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Flysystem\UnableToDeleteFile;
use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;

class DeleteFileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('s3');
        $this->freezeSecond();
    }

    public function test_manual_delete_removes_object_soft_deletes_row_and_queues_notification(): void
    {
        Queue::fake();
        $file = StoredFile::factory()->create([
            'original_name' => 'report.pdf',
            'size_bytes' => 123,
            'created_at' => now()->subHour(),
        ]);
        Storage::disk('s3')->put($file->storageKey(), 'content');

        $this->deleteJson(route('files.destroy', $file->uuid))->assertNoContent();

        Storage::disk('s3')->assertMissing($file->storageKey());
        $this->assertSoftDeleted($file);
        $this->assertSame(DeletionReason::Manual, StoredFile::withTrashed()->findOrFail($file->id)->deletion_reason);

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

            return $job->connection === 'database' && $job->afterCommit === true;
        });
    }

    public function test_expired_file_cannot_be_deleted_manually(): void
    {
        Queue::fake();
        $file = StoredFile::factory()->expired()->create();
        Storage::disk('s3')->put($file->storageKey(), 'content');

        $this->deleteJson(route('files.destroy', $file->uuid))->assertNotFound();

        Storage::disk('s3')->assertExists($file->storageKey());
        $this->assertNotSoftDeleted($file);
        Queue::assertNothingPushed();
    }

    public function test_deleted_file_returns_404(): void
    {
        Queue::fake();
        $file = StoredFile::factory()->deleted()->create();

        $this->deleteJson(route('files.destroy', $file->uuid))->assertNotFound();

        Queue::assertNothingPushed();
    }

    public function test_unknown_file_returns_404(): void
    {
        Queue::fake();

        $this->deleteJson(route('files.destroy', (string) Str::uuid()))->assertNotFound();

        Queue::assertNothingPushed();
    }

    public function test_second_delete_of_same_file_returns_404_without_second_notification(): void
    {
        Queue::fake();
        $file = StoredFile::factory()->create();

        $this->deleteJson(route('files.destroy', $file->uuid))->assertNoContent();
        $this->deleteJson(route('files.destroy', $file->uuid))->assertNotFound();

        Queue::assertPushed(PublishFileDeletedMessage::class, 1);
    }

    public function test_stale_model_cannot_delete_twice_or_overwrite_the_reason(): void
    {
        Queue::fake();
        $file = StoredFile::factory()->create();
        $stale = StoredFile::query()->findOrFail($file->id);
        $deleter = app(FileDeleter::class);

        $this->assertTrue($deleter->delete($file, DeletionReason::Manual));
        $this->assertFalse($deleter->delete($stale, DeletionReason::Expired));

        $this->assertSame(DeletionReason::Manual, StoredFile::withTrashed()->findOrFail($file->id)->deletion_reason);
        Queue::assertPushed(PublishFileDeletedMessage::class, 1);
    }

    public function test_request_that_loses_the_race_returns_404_without_notification(): void
    {
        Queue::fake();
        $file = StoredFile::factory()->create();

        // Someone else marks the row deleted while this request is talking to storage.
        $this->mockDisk()->shouldReceive('delete')->once()->andReturnUsing(function () use ($file): bool {
            StoredFile::query()->whereKey($file->id)->update([
                'deleted_at' => now(),
                'deletion_reason' => DeletionReason::Expired->value,
            ]);

            return true;
        });

        $this->deleteJson(route('files.destroy', $file->uuid))->assertNotFound();

        Queue::assertNothingPushed();
    }

    public function test_storage_exception_leaves_row_active_and_queues_nothing(): void
    {
        Queue::fake();
        $file = StoredFile::factory()->create();
        $this->mockDisk()->shouldReceive('delete')->once()
            ->andThrow(UnableToDeleteFile::atLocation($file->storageKey()));

        $this->deleteJson(route('files.destroy', $file->uuid))->assertServerError();

        $this->assertTrue(StoredFile::active()->whereKey($file->id)->exists());
        Queue::assertNothingPushed();
    }

    public function test_storage_returning_false_is_treated_as_failure(): void
    {
        Queue::fake();
        $file = StoredFile::factory()->create();
        $this->mockDisk()->shouldReceive('delete')->once()->andReturnFalse();

        $this->deleteJson(route('files.destroy', $file->uuid))->assertServerError();

        $this->assertTrue(StoredFile::active()->whereKey($file->id)->exists());
        Queue::assertNothingPushed();
    }

    public function test_notification_is_stored_on_database_queue_and_delivered_by_worker(): void
    {
        $publisher = Mockery::mock(NotificationPublisher::class);
        $this->app->instance(NotificationPublisher::class, $publisher);
        $file = StoredFile::factory()->create();

        $this->deleteJson(route('files.destroy', $file->uuid))->assertNoContent();

        $this->assertSame(1, DB::table('jobs')->count());

        $publisher->shouldReceive('publish')->once()
            ->with(Mockery::on(fn (array $message): bool => $message['file']['uuid'] === $file->uuid));

        $this->artisan('queue:work', ['connection' => 'database', '--once' => true])->assertSuccessful();

        $this->assertSame(0, DB::table('jobs')->count());
    }

    private function mockDisk(): MockInterface
    {
        $disk = Mockery::mock(Filesystem::class);
        Storage::set('s3', $disk);

        return $disk;
    }
}
