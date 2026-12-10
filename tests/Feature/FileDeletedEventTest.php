<?php

namespace Tests\Feature;

use App\Enums\DeletionReason;
use App\Events\FileDeleted;
use App\Listeners\QueueFileDeletedNotification;
use App\Models\StoredFile;
use App\Services\FileDeleter;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\UnableToDeleteFile;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;
use Throwable;

class FileDeletedEventTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('s3');
        Queue::fake();
        Event::fake([FileDeleted::class]);
        $this->freezeSecond();
    }

    public function test_listener_is_registered(): void
    {
        Event::assertListening(FileDeleted::class, QueueFileDeletedNotification::class);
    }

    /**
     * @return array<string, array{DeletionReason}>
     */
    public static function reasons(): array
    {
        return [
            'manual' => [DeletionReason::Manual],
            'expired' => [DeletionReason::Expired],
        ];
    }

    #[DataProvider('reasons')]
    public function test_delete_fires_one_event_with_reason_and_time_and_queues_no_job_itself(DeletionReason $reason): void
    {
        $file = StoredFile::factory()->create();

        $this->assertTrue(app(FileDeleter::class)->delete($file, $reason));

        Event::assertDispatchedTimes(FileDeleted::class, 1);
        Event::assertDispatched(
            FileDeleted::class,
            fn (FileDeleted $event): bool => $event->file->is($file)
                && $event->reason === $reason
                && $event->deletedAt->equalTo(now())
                && StoredFile::withTrashed()->findOrFail($file->id)->deleted_at?->equalTo($event->deletedAt) === true
        );
        // The listener is faked away, so any job here would come from FileDeleter itself.
        Queue::assertNothingPushed();
    }

    public function test_already_deleted_file_fires_no_event(): void
    {
        $file = StoredFile::factory()->create();
        $stale = StoredFile::query()->findOrFail($file->id);
        $deleter = app(FileDeleter::class);

        $this->assertTrue($deleter->delete($file, DeletionReason::Manual));
        $this->assertFalse($deleter->delete($stale, DeletionReason::Expired));

        Event::assertDispatchedTimes(FileDeleted::class, 1);
        Event::assertDispatched(FileDeleted::class, fn (FileDeleted $event): bool => $event->reason === DeletionReason::Manual);
    }

    public function test_caller_that_loses_the_race_fires_no_event(): void
    {
        $file = StoredFile::factory()->create();

        // Someone else marks the row deleted while this caller is talking to storage.
        $this->mockDisk()->shouldReceive('delete')->once()->andReturnUsing(function () use ($file): bool {
            StoredFile::query()->whereKey($file->id)->update([
                'deleted_at' => now(),
                'deletion_reason' => DeletionReason::Expired->value,
            ]);

            return true;
        });

        $this->assertFalse(app(FileDeleter::class)->delete($file, DeletionReason::Manual));

        Event::assertNotDispatched(FileDeleted::class);
    }

    public function test_event_is_held_until_the_transaction_commits(): void
    {
        $file = StoredFile::factory()->create();

        DB::transaction(function () use ($file): void {
            app(FileDeleter::class)->delete($file, DeletionReason::Manual);

            Event::assertNotDispatched(FileDeleted::class);
        });

        Event::assertDispatchedTimes(FileDeleted::class, 1);
    }

    public function test_rolled_back_transaction_fires_no_event(): void
    {
        $file = StoredFile::factory()->create();

        $this->assertThrows(
            fn () => DB::transaction(function () use ($file): void {
                $this->assertTrue(app(FileDeleter::class)->delete($file, DeletionReason::Manual));

                throw new RuntimeException('rollback');
            }),
            RuntimeException::class,
            'rollback',
        );

        $this->assertNotSoftDeleted($file);
        Event::assertNotDispatched(FileDeleted::class);
    }

    public function test_storage_exception_fires_no_event(): void
    {
        $file = StoredFile::factory()->create();
        $this->mockDisk()->shouldReceive('delete')->once()
            ->andThrow(UnableToDeleteFile::atLocation($file->storageKey()));

        $this->assertThrows(fn () => app(FileDeleter::class)->delete($file, DeletionReason::Manual), Throwable::class);

        $this->assertNotSoftDeleted($file);
        Event::assertNotDispatched(FileDeleted::class);
    }

    public function test_storage_returning_false_fires_no_event(): void
    {
        $file = StoredFile::factory()->create();
        $this->mockDisk()->shouldReceive('delete')->once()->andReturnFalse();

        $this->assertThrows(fn () => app(FileDeleter::class)->delete($file, DeletionReason::Manual), RuntimeException::class);

        $this->assertNotSoftDeleted($file);
        Event::assertNotDispatched(FileDeleted::class);
    }

    private function mockDisk(): MockInterface
    {
        $disk = Mockery::mock(Filesystem::class);
        Storage::set('s3', $disk);

        return $disk;
    }
}
