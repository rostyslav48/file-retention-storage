<?php

namespace Tests\Feature;

use App\Enums\DeletionReason;
use App\Jobs\PublishFileDeletedMessage;
use App\Models\StoredFile;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class PurgeExpiredFilesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Storage::fake('s3');
    }

    public function test_deletes_only_expired_files_with_reason_expired(): void
    {
        $expired = StoredFile::factory()->expired()->create();
        $active = StoredFile::factory()->create();
        $alreadyDeleted = StoredFile::factory()->expired()->deleted(DeletionReason::Manual)->create();
        Storage::disk('s3')->put($expired->storageKey(), 'content');
        Storage::disk('s3')->put($active->storageKey(), 'content');

        $this->artisan('files:purge-expired')->assertSuccessful();

        Storage::disk('s3')->assertMissing($expired->storageKey());
        Storage::disk('s3')->assertExists($active->storageKey());
        $this->assertSoftDeleted($expired);
        $this->assertNotSoftDeleted($active);
        $this->assertSame(DeletionReason::Expired, StoredFile::withTrashed()->findOrFail($expired->id)->deletion_reason);
        $this->assertSame(DeletionReason::Manual, StoredFile::withTrashed()->findOrFail($alreadyDeleted->id)->deletion_reason);

        Queue::assertPushed(PublishFileDeletedMessage::class, 1);
        Queue::assertPushed(
            PublishFileDeletedMessage::class,
            fn (PublishFileDeletedMessage $job): bool => $job->message['file']['uuid'] === $expired->uuid
                && $job->message['file']['reason'] === 'expired'
        );
    }

    public function test_failure_on_one_file_is_logged_and_does_not_stop_the_run(): void
    {
        [$first, $broken, $last] = StoredFile::factory()->count(3)->expired()->create()->all();

        $disk = Mockery::mock(Filesystem::class);
        $disk->shouldReceive('delete')->times(3)->andReturnUsing(
            fn (string $key): bool => $key === $broken->storageKey()
                ? throw new RuntimeException('storage down')
                : true
        );
        Storage::set('s3', $disk);
        Log::shouldReceive('error')->once()
            ->withArgs(fn (string $message, array $context): bool => $context['uuid'] === $broken->uuid);

        $this->artisan('files:purge-expired')->assertFailed();

        $this->assertSoftDeleted($first);
        $this->assertNotSoftDeleted($broken);
        $this->assertSoftDeleted($last);
        Queue::assertPushed(PublishFileDeletedMessage::class, 2);
    }

    public function test_processes_more_than_one_chunk(): void
    {
        StoredFile::factory()->count(205)->expired()->create();

        $this->artisan('files:purge-expired')->assertSuccessful();

        $this->assertSame(0, StoredFile::expired()->count());
        Queue::assertPushed(PublishFileDeletedMessage::class, 205);
    }

    public function test_is_scheduled_every_minute_without_overlapping(): void
    {
        $events = array_values(array_filter(
            app(Schedule::class)->events(),
            fn (Event $event): bool => str_contains((string) $event->command, 'files:purge-expired')
        ));

        $this->assertCount(1, $events);
        $this->assertSame('* * * * *', $events[0]->expression);
        $this->assertTrue($events[0]->withoutOverlapping);
    }
}
