<?php

namespace Tests\Feature;

use App\Models\StoredFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Presigning happens locally, so these tests use the real s3_public disk without a running storage server.
 */
class FileDownloadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['filesystems.disks.s3_public.endpoint' => 'http://files.example.test:9000']);
    }

    public function test_an_active_file_redirects_to_a_presigned_url(): void
    {
        config(['files.presign_ttl_minutes' => 7]);
        $file = StoredFile::factory()->create();

        $response = $this->get(route('files.download', $file->uuid))->assertStatus(302);

        $url = (string) $response->headers->get('Location');
        $this->assertStringStartsWith('http://files.example.test:9000/', $url);
        $this->assertStringEndsWith('/'.$file->storageKey(), (string) parse_url($url, PHP_URL_PATH));

        $query = $this->queryOf($url);
        $this->assertArrayHasKey('X-Amz-Signature', $query);
        $this->assertEqualsWithDelta(7 * 60, (int) $query['X-Amz-Expires'], 2);
    }

    #[DataProvider('fileNames')]
    public function test_the_download_keeps_the_original_name(string $name, string $fallback, string $encoded): void
    {
        $file = StoredFile::factory()->create(['original_name' => $name]);

        $url = (string) $this->get(route('files.download', $file->uuid))->headers->get('Location');

        $disposition = $this->queryOf($url)['response-content-disposition'];
        $this->assertStringStartsWith('attachment;', $disposition);
        $this->assertStringContainsString($fallback, $disposition);
        $this->assertStringContainsString($encoded, $disposition);
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function fileNames(): array
    {
        return [
            'plain' => ['report.pdf', 'filename=report.pdf', 'report.pdf'],
            'spaces' => ['my report.pdf', 'filename="my report.pdf"', 'my report.pdf'],
            'non-ASCII' => ['résumé.pdf', 'filename=resume.pdf', "filename*=utf-8''r%C3%A9sum%C3%A9.pdf"],
            'percent' => ['100%.pdf', 'filename=100_.pdf', "filename*=utf-8''100%25.pdf"],
            'slashes' => ['a/b\\c.pdf', 'filename=a_b_c.pdf', 'a_b_c.pdf'],
            'nothing transliterable' => ['报告.pdf', 'filename=download.pdf', "filename*=utf-8''%E6%8A%A5%E5%91%8A.pdf"],
        ];
    }

    public function test_an_expired_file_is_not_found(): void
    {
        $file = StoredFile::factory()->expired()->create();

        $this->get(route('files.download', $file->uuid))->assertNotFound();
    }

    public function test_a_file_stops_being_downloadable_when_retention_ends(): void
    {
        $file = StoredFile::factory()->create();

        $this->travel(config()->integer('files.retention_minutes') + 1)->minutes();

        $this->get(route('files.download', $file->uuid))->assertNotFound();
    }

    public function test_a_deleted_file_is_not_found(): void
    {
        $file = StoredFile::factory()->deleted()->create();

        $this->get(route('files.download', $file->uuid))->assertNotFound();
    }

    public function test_an_unknown_file_is_not_found(): void
    {
        $this->get(route('files.download', (string) Str::uuid()))->assertNotFound();
    }

    /**
     * @return array<mixed>
     */
    private function queryOf(string $url): array
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return $query;
    }
}
