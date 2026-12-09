<?php

namespace Tests\Feature;

use App\Models\StoredFile;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;
use ZipArchive;

class UploadTest extends TestCase
{
    use RefreshDatabase;

    private const DOCX_MIME = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('s3');
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function validFiles(): array
    {
        return [
            'pdf' => ['sample.pdf', 'pdf', 'application/pdf'],
            'docx' => ['sample.docx', 'docx', self::DOCX_MIME],
        ];
    }

    #[DataProvider('validFiles')]
    public function test_it_stores_a_valid_file(string $fixture, string $extension, string $mimeType): void
    {
        $this->freezeSecond();

        $response = $this->upload($this->fixture($fixture, "My report.{$extension}"));

        $file = StoredFile::query()->sole();

        $response->assertCreated()->assertExactJson([
            'data' => [
                'uuid' => $file->uuid,
                'original_name' => "My report.{$extension}",
                'mime_type' => $mimeType,
                'size_bytes' => filesize($this->fixturePath($fixture)),
                'created_at' => now()->toIso8601String(),
                'expires_at' => now()->addMinutes(1440)->toIso8601String(),
                'download_url' => route('files.download', $file->uuid),
            ],
        ]);

        $this->assertTrue(Str::isUuid($file->uuid));
        $this->assertSame($extension, $file->extension);
        $this->assertSame($mimeType, $file->mime_type);
        $this->assertSame("files/{$file->uuid}.{$extension}", $file->storageKey());
        $this->assertSame(
            file_get_contents($this->fixturePath($fixture)),
            Storage::disk('s3')->get($file->storageKey()),
        );
    }

    /**
     * Valid packages whose entry order makes libmagic report something other than DOCX.
     *
     * @return array<string, array{list<string>}>
     */
    public static function unusualDocxLayouts(): array
    {
        return [
            'customXml first' => [['customXml/item1.xml', '[Content_Types].xml', '_rels/.rels', 'word/document.xml']],
            'customXml third' => [['[Content_Types].xml', '_rels/.rels', 'customXml/item1.xml', 'word/document.xml']],
            'directory entries' => [['[Content_Types].xml', '_rels/', '_rels/.rels', 'docProps/', 'docProps/app.xml', 'word/', 'word/document.xml']],
        ];
    }

    /**
     * @param  list<string>  $entries
     */
    #[DataProvider('unusualDocxLayouts')]
    public function test_it_stores_a_docx_with_an_unusual_entry_order(array $entries): void
    {
        $parts = [];

        foreach ($entries as $entry) {
            $parts[$entry] = match ($entry) {
                '[Content_Types].xml' => $this->contentTypes('wordprocessingml.document.main'),
                default => '<?xml version="1.0"?><root/>',
            };
        }

        $this->upload($this->zip($parts, 'report.docx'))
            ->assertCreated()
            ->assertJsonPath('data.mime_type', self::DOCX_MIME);

        $file = StoredFile::query()->sole();

        $this->assertSame('docx', $file->extension);
        $this->assertSame(self::DOCX_MIME, $file->mime_type);
        Storage::disk('s3')->assertExists("files/{$file->uuid}.docx");
    }

    /**
     * @return array<string, array{array<string, string>}>
     */
    public static function zipsThatAreNotDocx(): array
    {
        $word = self::contentTypes('wordprocessingml.document.main');
        $sheet = self::contentTypes('spreadsheetml.sheet.main');
        $slides = self::contentTypes('presentationml.presentation.main');

        return [
            'plain zip' => [['notes.txt' => 'text']],
            'xlsx' => [['[Content_Types].xml' => $sheet, 'xl/workbook.xml' => '<workbook/>']],
            'pptx' => [['[Content_Types].xml' => $slides, 'ppt/presentation.xml' => '<presentation/>']],
            'only word/evil.exe' => [['word/evil.exe' => 'MZ']],
            'no content types' => [['word/document.xml' => '<document/>']],
            'no main part' => [['[Content_Types].xml' => $word, 'word/evil.exe' => 'MZ']],
            'wrong content type' => [['[Content_Types].xml' => $sheet, 'word/document.xml' => '<document/>']],
            'content type only in a comment' => [[
                '[Content_Types].xml' => "<Types><!-- {$word} --></Types>",
                'word/document.xml' => '<document/>',
            ]],
            'malformed content types' => [['[Content_Types].xml' => '<Types', 'word/document.xml' => '<document/>']],
            'empty content types' => [['[Content_Types].xml' => '', 'word/document.xml' => '<document/>']],
            'content types with a DTD' => [[
                '[Content_Types].xml' => str_replace('<Types', '<!DOCTYPE Types [<!ENTITY a "a">]><Types', $word),
                'word/document.xml' => '<document/>',
            ]],
            // Compresses to a few KB; only the first 64 KB may ever be inflated.
            'oversized content types' => [[
                '[Content_Types].xml' => $word.str_repeat(' ', 5 * 1024 * 1024),
                'word/document.xml' => '<document/>',
            ]],
        ];
    }

    /**
     * @param  array<string, string>  $parts
     */
    #[DataProvider('zipsThatAreNotDocx')]
    public function test_it_rejects_a_zip_that_is_not_a_docx(array $parts): void
    {
        $this->upload($this->zip($parts, 'fake.docx'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file' => 'Only PDF and DOCX files are allowed.']);

        $this->assertNothingStored();
    }

    public function test_it_rejects_an_attribute_flood_without_parsing_it(): void
    {
        // libxml needs over 30 s for these. The Word content type is declared, so only the size limit rejects it.
        $attributes = implode(' ', array_map(fn (int $i): string => 'a'.dechex($i).'=""', range(0, 99999)));
        $contentTypes = str_replace('<Types', "<Types {$attributes}", self::contentTypes('wordprocessingml.document.main'));
        $file = $this->zip(['[Content_Types].xml' => $contentTypes, 'word/document.xml' => '<document/>'], 'flood.docx');

        $start = microtime(true);

        $this->upload($file)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file' => 'Only PDF and DOCX files are allowed.']);

        $this->assertLessThan(5, microtime(true) - $start);
        $this->assertNothingStored();
    }

    public function test_it_rejects_a_damaged_zip(): void
    {
        $content = substr((string) file_get_contents($this->fixturePath('sample.docx')), 0, 200);

        $this->upload(UploadedFile::fake()->createWithContent('broken.docx', $content))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file' => 'Only PDF and DOCX files are allowed.']);

        $this->assertNothingStored();
    }

    public function test_it_rejects_a_php_file_name(): void
    {
        $this->upload($this->fixture('sample.pdf', 'shell.php'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');

        $this->assertNothingStored();
    }

    public function test_the_stored_extension_comes_from_the_content_not_the_name(): void
    {
        $this->upload($this->fixture('sample.pdf', 'misnamed.docx'))->assertCreated();

        $file = StoredFile::query()->sole();

        $this->assertSame('pdf', $file->extension);
        $this->assertSame('misnamed.docx', $file->original_name);
        Storage::disk('s3')->assertExists($file->storageKey());
    }

    public function test_a_too_long_name_is_shortened_and_keeps_its_extension(): void
    {
        $this->upload($this->fixture('sample.pdf', str_repeat('ї', 300).'.pdf'))->assertCreated();

        $name = StoredFile::query()->sole()->original_name;

        $this->assertSame(str_repeat('ї', 251).'.pdf', $name);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function wrongTypes(): array
    {
        return [
            'text file' => ['notes.txt', 'just some text'],
            'text renamed to pdf' => ['fake.pdf', 'just some text'],
            'image renamed to docx' => ['fake.docx', "\x89PNG\r\n\x1a\n\0\0\0\rIHDR\0\0\0\x01\0\0\0\x01\x08\x02\0\0\0"],
            'empty file' => ['empty.pdf', ''],
        ];
    }

    #[DataProvider('wrongTypes')]
    public function test_it_rejects_a_wrong_type(string $name, string $content): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'upload');
        file_put_contents($path, $content);

        $this->upload(new UploadedFile($path, $name, test: true))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file' => 'Only PDF and DOCX files are allowed.']);

        $this->assertNothingStored();
    }

    public function test_it_rejects_an_oversize_file(): void
    {
        $this->upload(UploadedFile::fake()->create('big.pdf', 10241, 'application/pdf'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file' => 'The file must not be larger than 10 MB.']);

        $this->assertNothingStored();
    }

    public function test_it_accepts_a_file_of_exactly_the_maximum_size(): void
    {
        $this->upload(UploadedFile::fake()->create('limit.pdf', 10240, 'application/pdf'))
            ->assertCreated();
    }

    public function test_the_maximum_size_is_configurable(): void
    {
        config(['files.max_size_kb' => 1]);

        $this->upload($this->fixture('sample.docx'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file' => 'The file must not be larger than 1 KB.']);

        $this->assertNothingStored();
    }

    public function test_it_rejects_a_missing_file(): void
    {
        $this->postJson(route('files.store'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file' => 'Choose a file to upload.']);

        $this->assertNothingStored();
    }

    public function test_it_rejects_a_string_instead_of_a_file(): void
    {
        $this->postJson(route('files.store'), ['file' => 'sample.pdf'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');

        $this->assertNothingStored();
    }

    public function test_the_object_is_removed_when_the_database_insert_fails(): void
    {
        Exceptions::fake();
        $keyAtInsert = null;

        StoredFile::creating(function (StoredFile $file) use (&$keyAtInsert): void {
            // The object is already there when the row is about to be inserted.
            Storage::disk('s3')->assertExists($file->storageKey());
            $keyAtInsert = $file->storageKey();

            throw new RuntimeException('Database is down');
        });

        $this->upload($this->fixture('sample.pdf'))->assertInternalServerError();

        $this->assertNotNull($keyAtInsert);
        $this->assertNothingStored();
        Exceptions::assertReported(fn (RuntimeException $e): bool => $e->getMessage() === 'Database is down');
    }

    public function test_a_failed_cleanup_does_not_hide_the_database_error(): void
    {
        Exceptions::fake();
        $this->mockDisk(function (MockInterface $disk): void {
            $disk->shouldReceive('putFileAs')->once()->andReturn('files/object.pdf');
            $disk->shouldReceive('delete')->once()->andThrow(new RuntimeException('Cleanup failed'));
        });
        StoredFile::creating(fn () => throw new RuntimeException('Database is down'));

        $this->upload($this->fixture('sample.pdf'))->assertInternalServerError();

        Exceptions::assertReported(fn (RuntimeException $e): bool => $e->getMessage() === 'Cleanup failed');
        Exceptions::assertReported(fn (RuntimeException $e): bool => $e->getMessage() === 'Database is down');
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function storageFailures(): array
    {
        return ['throws' => [true], 'returns false' => [false]];
    }

    #[DataProvider('storageFailures')]
    public function test_no_row_is_created_when_storage_fails(bool $throws): void
    {
        Exceptions::fake();
        $this->mockDisk(function (MockInterface $disk) use ($throws): void {
            $expectation = $disk->shouldReceive('putFileAs')->once();
            $throws
                ? $expectation->andThrow(new RuntimeException('Storage is down'))
                : $expectation->andReturn(false);
        });

        $this->upload($this->fixture('sample.pdf'))->assertInternalServerError();

        $this->assertDatabaseCount('files', 0);
    }

    public function test_the_upload_page_has_the_uploader(): void
    {
        $this->get(route('upload'))
            ->assertOk()
            ->assertSee('id="drop-zone"', false)
            ->assertSee('id="file-input"', false)
            ->assertSee('multiple', false)
            ->assertSee('data-url="'.route('files.store').'"', false)
            ->assertSee('data-max-bytes="10485760"', false)
            ->assertSee('up to 10 MB each')
            ->assertSee('deleted after 24 hours');
    }

    /**
     * @return TestResponse<Response>
     */
    private function upload(UploadedFile $file): TestResponse
    {
        return $this->post(route('files.store'), ['file' => $file], ['Accept' => 'application/json']);
    }

    private static function contentTypes(string $mainType): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/main.xml" ContentType="application/vnd.openxmlformats-officedocument.'.$mainType.'+xml"/>'
            .'</Types>';
    }

    /**
     * A zip with the given entries, in order. Names ending in "/" become directory entries.
     *
     * @param  array<string, string>  $parts
     */
    private function zip(array $parts, string $name): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'upload');
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path, ZipArchive::OVERWRITE));

        foreach ($parts as $entry => $content) {
            str_ends_with($entry, '/')
                ? $zip->addEmptyDir(rtrim($entry, '/'))
                : $zip->addFromString($entry, $content);
        }

        $this->assertTrue($zip->close());

        return new UploadedFile($path, $name, test: true);
    }

    /** A real file from tests/Fixtures, so the type is detected from its content. */
    private function fixture(string $fixture, ?string $name = null): UploadedFile
    {
        return new UploadedFile($this->fixturePath($fixture), $name ?? $fixture, test: true);
    }

    private function fixturePath(string $fixture): string
    {
        return base_path("tests/Fixtures/{$fixture}");
    }

    /**
     * @param  callable(MockInterface): void  $expect
     */
    private function mockDisk(callable $expect): void
    {
        $disk = Mockery::mock(Filesystem::class);
        $expect($disk);
        Storage::set('s3', $disk);
    }

    private function assertNothingStored(): void
    {
        $this->assertDatabaseCount('files', 0);
        $this->assertSame([], Storage::disk('s3')->allFiles());
    }
}
