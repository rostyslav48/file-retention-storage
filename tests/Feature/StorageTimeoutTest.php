<?php

namespace Tests\Feature;

use App\Models\StoredFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\StorageEndpoint;
use Tests\TestCase;

/**
 * The real S3 driver against storage that accepts connections but never answers (like a paused MinIO):
 * every storage call must give up within the configured timeout and the endpoints must fail cleanly.
 */
class StorageTimeoutTest extends TestCase
{
    use RefreshDatabase;

    /** Seconds per attempt in these tests. */
    private const TIMEOUT = 1.0;

    private const ATTEMPTS = 2;

    /** Allowance for the request itself, retry backoff and a slow CI machine. */
    private const SLACK = 2.0;

    private ?StorageEndpoint $endpoint = null;

    protected function tearDown(): void
    {
        $this->endpoint?->close();

        parent::tearDown();
    }

    public function test_the_s3_disks_have_timeouts_and_a_retry_cap_by_default(): void
    {
        foreach (['s3', 's3_public'] as $disk) {
            $this->assertSame(
                ['connect_timeout' => 5.0, 'timeout' => 20.0, 'read_timeout' => 20.0],
                config("filesystems.disks.{$disk}.http"),
                $disk,
            );
            $this->assertSame(['mode' => 'standard', 'max_attempts' => 2], config("filesystems.disks.{$disk}.retries"), $disk);
        }
    }

    /** Against the real storage of the test environment. */
    public function test_a_10_mb_file_uploads_and_previews_with_the_default_timeouts(): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'big');
        $pdf = (string) file_get_contents(base_path('tests/Fixtures/sample.pdf'));
        file_put_contents($path, $pdf.str_repeat("\n", 10 * 1024 * 1024 - strlen($pdf)));

        $response = $this->post(route('files.store'), [
            'file' => new UploadedFile($path, 'big.pdf', test: true),
        ], ['Accept' => 'application/json'])->assertCreated();

        unlink($path);

        $file = StoredFile::query()->where('uuid', $response->json('data.uuid'))->firstOrFail();
        $preview = $this->get(route('files.content', $file->uuid))->assertOk();
        $this->assertSame(10 * 1024 * 1024, strlen($preview->streamedContent()));
        Storage::disk('s3')->delete($file->storageKey());
    }

    public function test_upload_fails_within_the_timeout_and_creates_no_row(): void
    {
        $this->useSilentStorage();

        [$response, $seconds] = $this->timed(fn () => $this->post(route('files.store'), [
            'file' => new UploadedFile(base_path('tests/Fixtures/sample.pdf'), 'sample.pdf', test: true),
        ], ['Accept' => 'application/json']));

        $response->assertInternalServerError()->assertExactJson(['message' => 'Server Error']);
        $this->assertDatabaseCount('files', 0);
        $this->assertGaveUpInTime($seconds);
    }

    public function test_delete_fails_within_the_timeout_and_leaves_the_row_active(): void
    {
        Queue::fake();
        $file = StoredFile::factory()->create();
        $this->useSilentStorage();

        [$response, $seconds] = $this->timed(fn () => $this->deleteJson(route('files.destroy', $file->uuid)));

        $response->assertInternalServerError()->assertExactJson(['message' => 'Server Error']);
        $this->assertNotSoftDeleted($file);
        Queue::assertNothingPushed();
        $this->assertGaveUpInTime($seconds);
    }

    public function test_preview_answers_503_within_one_timeout(): void
    {
        $file = StoredFile::factory()->create();
        $this->useSilentStorage();

        [$response, $seconds] = $this->timed(fn () => $this->get(route('files.content', $file->uuid)));

        $response->assertStatus(503);
        $body = (string) $response->getContent();
        $this->assertStringNotContainsString($file->storageKey(), $body);
        $this->assertStringNotContainsString('Exception', $body);
        $this->assertStringNotContainsString('127.0.0.1', $body);
        // No exists() probe after the read timed out: one timeout per attempt, not two.
        $this->assertGaveUpInTime($seconds);
    }

    /**
     * The preview fetches the whole object before its response starts (no `stream_reads`),
     * so storage that stalls mid-object still ends in a clean 503, not in a cut-off body.
     */
    public function test_a_preview_whose_storage_stalls_mid_object_answers_503_within_the_timeout(): void
    {
        $log = Log::spy();
        $file = StoredFile::factory()->create(['size_bytes' => 200_000]);
        $this->endpoint = StorageEndpoint::stallingMidBody(100_000, 200_000);
        $this->useStorage($this->endpoint->url);

        [$response, $seconds] = $this->timed(fn () => $this->get(route('files.content', $file->uuid)));

        $response->assertStatus(503);
        $this->assertStringNotContainsString('xxxx', (string) $response->getContent());
        $this->assertLessThan(self::ATTEMPTS * self::TIMEOUT + self::SLACK, $seconds);
        $log->shouldHaveReceived('error')->once()->withArgs(
            fn (string $message, array $context): bool => $context['uuid'] === $file->uuid,
        );
    }

    public function test_download_presigns_locally_without_contacting_storage(): void
    {
        $file = StoredFile::factory()->create();
        $this->useSilentStorage();

        [$response, $seconds] = $this->timed(fn () => $this->get(route('files.download', $file->uuid)));

        $response->assertRedirect();
        $this->assertStringStartsWith($this->endpoint?->url.'/', (string) $response->headers->get('Location'));
        $this->assertSame(0, $this->endpoint?->connections());
        $this->assertLessThan(self::TIMEOUT, $seconds);
    }

    public function test_the_sweep_logs_each_timeout_and_moves_on(): void
    {
        Queue::fake();
        $files = StoredFile::factory()->count(2)->expired()->create();
        $this->useSilentStorage();
        $log = Log::spy();

        $started = microtime(true);
        $this->artisan('files:purge-expired')->assertFailed();
        $seconds = microtime(true) - $started;

        foreach ($files as $file) {
            $this->assertNotSoftDeleted($file);
            $log->shouldHaveReceived('error')->withArgs(
                fn (string $message, array $context): bool => $context['uuid'] === $file->uuid,
            );
        }
        Queue::assertNothingPushed();
        $this->assertSame(2 * self::ATTEMPTS, $this->endpoint?->connections());
        $this->assertLessThan(2 * self::ATTEMPTS * self::TIMEOUT + self::SLACK, $seconds);
    }

    private function useSilentStorage(): void
    {
        $this->endpoint = StorageEndpoint::silent();
        $this->useStorage($this->endpoint->url);
    }

    /** Points both s3 disks at $url with short timeouts; responses as in production (no debug output). */
    private function useStorage(string $url): void
    {
        $http = ['connect_timeout' => self::TIMEOUT, 'timeout' => self::TIMEOUT, 'read_timeout' => self::TIMEOUT];
        $retries = ['mode' => 'standard', 'max_attempts' => self::ATTEMPTS];

        config(['app.debug' => false]);
        foreach (['s3', 's3_public'] as $disk) {
            config([
                "filesystems.disks.{$disk}.endpoint" => $url,
                "filesystems.disks.{$disk}.http" => $http,
                "filesystems.disks.{$disk}.retries" => $retries,
            ]);
            Storage::forgetDisk($disk);
        }
    }

    /**
     * Failed, after waiting for each attempt's timeout (so the timeout is what ended it), and no longer.
     */
    private function assertGaveUpInTime(float $seconds): void
    {
        $this->assertSame(self::ATTEMPTS, $this->endpoint?->connections(), 'attempts');
        $this->assertGreaterThanOrEqual(self::ATTEMPTS * self::TIMEOUT * 0.9, $seconds);
        $this->assertLessThan(self::ATTEMPTS * self::TIMEOUT + self::SLACK, $seconds);
    }

    /**
     * @param  callable(): TestResponse<Response>  $request
     * @return array{TestResponse<Response>, float}
     */
    private function timed(callable $request): array
    {
        $started = microtime(true);
        $response = $request();

        return [$response, microtime(true) - $started];
    }
}
