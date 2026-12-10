<?php

namespace Tests\Feature;

use App\Models\StoredFile;
use App\Support\ContentDisposition;
use Database\Factories\StoredFileFactory;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use League\Flysystem\UnableToReadFile;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

class FilePreviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('s3');
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function fixtures(): array
    {
        return [
            'PDF' => ['sample.pdf', 'pdf', 'application/pdf'],
            'DOCX' => ['sample.docx', 'docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
        ];
    }

    #[DataProvider('fixtures')]
    public function test_an_active_file_is_streamed_inline_with_safe_headers(string $fixture, string $extension, string $mime): void
    {
        $bytes = (string) file_get_contents(base_path("tests/Fixtures/{$fixture}"));
        $file = $this->storedFile($bytes, [
            'original_name' => "Quarterly report.{$extension}",
            'extension' => $extension,
            'mime_type' => $mime,
        ]);

        $response = $this->get(route('files.content', $file->uuid))->assertOk();

        $this->assertInstanceOf(StreamedResponse::class, $response->baseResponse);
        $response->assertHeader('Content-Type', $mime);
        $response->assertHeader('Content-Length', (string) strlen($bytes));
        $response->assertHeader('Content-Disposition', "inline; filename=\"Quarterly report.{$extension}\"");
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Content-Security-Policy', "sandbox; default-src 'none'");
        $this->assertCacheControl($response);
        $this->assertSame($bytes, $response->streamedContent());
    }

    #[DataProvider('fileNames')]
    public function test_the_name_is_encoded_like_the_download(string $name, string $fallback, string $encoded): void
    {
        $file = $this->storedFile('%PDF-1.4', ['original_name' => $name]);

        $disposition = (string) $this->get(route('files.content', $file->uuid))->headers->get('Content-Disposition');

        $this->assertStringStartsWith('inline;', $disposition);
        $this->assertStringContainsString($fallback, $disposition);
        $this->assertStringContainsString($encoded, $disposition);
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function fileNames(): array
    {
        return [
            'non-ASCII' => ['résumé.pdf', 'filename=resume.pdf', "filename*=utf-8''r%C3%A9sum%C3%A9.pdf"],
            'percent' => ['100%.pdf', 'filename=100_.pdf', "filename*=utf-8''100%25.pdf"],
            'slashes' => ['a/b\\c.pdf', 'filename=a_b_c.pdf', 'a_b_c.pdf'],
            'nothing transliterable' => ['报告.pdf', 'filename=download.pdf', "filename*=utf-8''%E6%8A%A5%E5%91%8A.pdf"],
        ];
    }

    public function test_a_deleted_file_is_not_found(): void
    {
        $file = $this->storedFile('%PDF-1.4', [], fn ($factory) => $factory->deleted());

        $this->get(route('files.content', $file->uuid))->assertNotFound();
    }

    public function test_an_expired_but_unswept_file_is_not_found(): void
    {
        $file = $this->storedFile('%PDF-1.4', [], fn ($factory) => $factory->expired());

        $this->get(route('files.content', $file->uuid))->assertNotFound();
    }

    public function test_a_file_stops_being_previewable_when_retention_ends(): void
    {
        $file = $this->storedFile('%PDF-1.4');

        $this->travel(config()->integer('files.retention_minutes') + 1)->minutes();

        $this->get(route('files.content', $file->uuid))->assertNotFound();
    }

    public function test_an_unknown_file_is_not_found(): void
    {
        $this->get(route('files.content', (string) Str::uuid()))->assertNotFound();
    }

    public function test_a_malformed_uuid_is_not_found(): void
    {
        $this->get('/files/not-a-uuid/content')->assertNotFound();
    }

    public function test_a_missing_object_is_not_found_and_logged(): void
    {
        $log = Log::spy();
        $file = StoredFile::factory()->create();

        $response = $this->get(route('files.content', $file->uuid))->assertNotFound();

        $this->assertLeaksNothing($response, $file);
        $log->shouldHaveReceived('error')->once()->withArgs(
            fn (string $message, array $context): bool => str_contains($message, 'missing') && $context['uuid'] === $file->uuid,
        );
    }

    public function test_a_storage_outage_answers_503_and_is_logged(): void
    {
        $log = Log::spy();
        $file = StoredFile::factory()->create();
        $disk = Mockery::mock(Filesystem::class, function (MockInterface $disk) use ($file): void {
            $disk->shouldReceive('readStream')->once()->with($file->storageKey())
                ->andThrow(UnableToReadFile::fromLocation($file->storageKey(), 'Connection refused'));
            $disk->shouldReceive('exists')->once()->andThrow(new \RuntimeException('Connection refused'));
        });
        Storage::set('s3', $disk);

        $response = $this->get(route('files.content', $file->uuid))->assertStatus(503);

        $this->assertLeaksNothing($response, $file);
        $log->shouldHaveReceived('error')->once()->withArgs(
            fn (string $message, array $context): bool => $context['uuid'] === $file->uuid
                && $context['exception'] instanceof UnableToReadFile,
        );
    }

    /**
     * The real S3 driver against a port nobody listens on: the same failure as MinIO being down.
     */
    public function test_unreachable_storage_answers_503_without_a_trace(): void
    {
        config([
            'app.debug' => true,
            'filesystems.disks.s3.endpoint' => 'http://127.0.0.1:1',
            'filesystems.disks.s3.http' => ['connect_timeout' => 2],
        ]);
        Storage::forgetDisk('s3');
        $file = StoredFile::factory()->create();

        $response = $this->get(route('files.content', $file->uuid))->assertStatus(503);

        $this->assertLeaksNothing($response, $file);
        $this->assertStringNotContainsString('127.0.0.1', (string) $response->getContent());
    }

    /**
     * The 10 MB object is copied to the output in chunks, so peak memory grows far less than the file size.
     */
    public function test_a_large_file_is_streamed_without_buffering_it(): void
    {
        $size = 10 * 1024 * 1024;
        $file = StoredFile::factory()->create(['size_bytes' => $size]);
        $source = fopen('php://temp', 'w+b');
        $this->assertIsResource($source);
        for ($i = 0; $i < $size / 65536; $i++) {
            fwrite($source, str_repeat(chr($i % 256), 65536));
        }
        rewind($source);
        Storage::disk('s3')->writeStream($file->storageKey(), $source);
        fclose($source);

        $response = $this->get(route('files.content', $file->uuid))->assertOk();
        $response->assertHeader('Content-Length', (string) $size);

        $sent = 0;
        $before = memory_get_usage();
        memory_reset_peak_usage();
        ob_start(function (string $chunk) use (&$sent): string {
            $sent += strlen($chunk);

            return '';
        }, 8192);
        $response->baseResponse->sendContent();
        ob_end_clean();
        $peak = memory_get_peak_usage() - $before;

        $this->assertSame($size, $sent);
        $this->assertLessThan(1024 * 1024, $peak, "Peak grew by {$peak} bytes while streaming {$size} bytes.");
    }

    /**
     * HEAD is how the preview checks a file whose type it cannot show: the same headers, no body, no object read.
     */
    public function test_head_checks_existence_without_reading_the_object(): void
    {
        $file = StoredFile::factory()->docx()->create(['original_name' => 'Contract.docx', 'size_bytes' => 1234]);
        $disk = Mockery::mock(Filesystem::class, function (MockInterface $disk) use ($file): void {
            $disk->shouldReceive('exists')->once()->with($file->storageKey())->andReturnTrue();
            $disk->shouldNotReceive('readStream');
        });
        Storage::set('s3', $disk);

        $response = $this->call('HEAD', route('files.content', $file->uuid))->assertOk();

        $response->assertHeader('Content-Type', $file->mime_type);
        $response->assertHeader('Content-Length', '1234');
        $response->assertHeader('Content-Disposition', ContentDisposition::inline($file));
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Content-Security-Policy', "sandbox; default-src 'none'");
        $this->assertCacheControl($response);
        $this->assertSame('', $response->streamedContent());
    }

    public function test_head_for_a_missing_object_is_not_found_and_logged(): void
    {
        $log = Log::spy();
        $file = StoredFile::factory()->docx()->create();

        $this->call('HEAD', route('files.content', $file->uuid))->assertNotFound();

        $log->shouldHaveReceived('error')->once()->withArgs(
            fn (string $message, array $context): bool => str_contains($message, 'missing') && $context['uuid'] === $file->uuid,
        );
    }

    public function test_head_for_a_deleted_or_expired_file_is_not_found(): void
    {
        $deleted = $this->storedFile('PK', [], fn ($factory) => $factory->docx()->deleted());
        $expired = $this->storedFile('PK', [], fn ($factory) => $factory->docx()->expired());

        $this->call('HEAD', route('files.content', $deleted->uuid))->assertNotFound();
        $this->call('HEAD', route('files.content', $expired->uuid))->assertNotFound();
    }

    public function test_head_during_a_storage_outage_answers_503_and_is_logged(): void
    {
        $log = Log::spy();
        $file = StoredFile::factory()->docx()->create();
        $disk = Mockery::mock(Filesystem::class, function (MockInterface $disk): void {
            $disk->shouldReceive('exists')->once()->andThrow(new \RuntimeException('Connection refused'));
            $disk->shouldNotReceive('readStream');
        });
        Storage::set('s3', $disk);

        $response = $this->call('HEAD', route('files.content', $file->uuid))->assertStatus(503);

        $this->assertLeaksNothing($response, $file);
        $log->shouldHaveReceived('error')->once()->withArgs(
            fn (string $message, array $context): bool => $context['uuid'] === $file->uuid
                && $context['exception'] instanceof \RuntimeException,
        );
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  (callable(StoredFileFactory): StoredFileFactory)|null  $state
     */
    private function storedFile(string $bytes, array $attributes = [], ?callable $state = null): StoredFile
    {
        $factory = StoredFile::factory();
        if ($state !== null) {
            $factory = $state($factory);
        }
        $file = $factory->create(['size_bytes' => strlen($bytes), ...$attributes]);
        Storage::disk('s3')->put($file->storageKey(), $bytes);

        return $file;
    }

    /**
     * @param  TestResponse<Response>  $response
     */
    private function assertCacheControl(TestResponse $response): void
    {
        $directives = array_map('trim', explode(',', (string) $response->headers->get('Cache-Control')));
        sort($directives);
        $this->assertSame(['no-store', 'private'], $directives);
    }

    /**
     * @param  TestResponse<Response>  $response
     */
    private function assertLeaksNothing(TestResponse $response, StoredFile $file): void
    {
        $body = (string) $response->getContent();
        $this->assertStringNotContainsString($file->storageKey(), $body);
        $this->assertStringNotContainsString('files/', $body);
        $this->assertStringNotContainsString('Exception', $body);
        $this->assertStringNotContainsString(base_path(), $body);
    }
}
