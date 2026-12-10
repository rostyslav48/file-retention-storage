<?php

namespace Tests\Feature;

use App\Models\StoredFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * The Upload page (GET /): limits from config, the drop zone, the upload panel and "Recently uploaded".
 */
class UploadPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_page_has_the_uploader(): void
    {
        $this->get(route('upload'))
            ->assertOk()
            ->assertSee('<h1 class="eph-headline">Upload</h1>', false)
            ->assertSee('id="drop-zone"', false)
            ->assertSee('id="file-input"', false)
            ->assertSee('multiple', false)
            ->assertSee('accept=".pdf,application/pdf,.docx,application/vnd.openxmlformats-officedocument.wordprocessingml.document"', false)
            ->assertSee('data-url="'.route('files.store').'"', false)
            ->assertSee('data-max-bytes="10485760"', false)
            ->assertSee('data-recent-limit="3"', false)
            ->assertSee('Drop files here')
            ->assertSee('Choose files')
            ->assertSee('Tap to choose files')
            ->assertSee('Drop to upload')
            ->assertSee('id="upload-panel"', false)
            ->assertSee('aria-label="Close uploads panel"', false)
            ->assertSee('id="upload-row"', false);
    }

    public function test_the_chips_show_the_limits_from_config(): void
    {
        $this->get(route('upload'))
            ->assertSeeInOrder(['PDF · DOCX', 'Up to 10 MB each', 'Kept for 24 hours']);

        config(['files.max_size_kb' => 512, 'files.retention_minutes' => 90]);

        $this->get(route('upload'))
            ->assertSee('data-max-bytes="524288"', false)
            ->assertSee('Up to 512 KB each')
            ->assertSee('Kept for 90 minutes');
    }

    public function test_recent_uploads_are_the_newest_three_active_files(): void
    {
        $this->freezeSecond();

        $oldest = StoredFile::factory()->create(['original_name' => 'oldest.pdf', 'created_at' => now()->subHours(5)]);
        $third = StoredFile::factory()->create(['original_name' => 'third.pdf', 'created_at' => now()->subHours(3)]);
        $second = StoredFile::factory()->docx()->create(['original_name' => 'second.docx', 'created_at' => now()->subHours(2)]);
        // Same second as $newest-but-one below: the later id wins.
        $tieFirst = StoredFile::factory()->create(['original_name' => 'tie-first.pdf', 'created_at' => now()->subHour()]);
        $tieSecond = StoredFile::factory()->create(['original_name' => 'tie-second.pdf', 'created_at' => now()->subHour()]);
        StoredFile::factory()->expired()->create(['original_name' => 'expired-unswept.pdf']);
        StoredFile::factory()->deleted()->create(['original_name' => 'deleted.pdf', 'created_at' => now()]);

        $response = $this->get(route('upload'))->assertOk();

        $this->assertSame(
            [$tieSecond->uuid, $tieFirst->uuid, $second->uuid],
            $this->recentFiles($response)->pluck('uuid')->all(),
        );
        $response->assertSeeInOrder(['tie-second.pdf', 'tie-first.pdf', 'second.docx'])
            ->assertDontSee('third.pdf')
            ->assertDontSee('oldest.pdf')
            ->assertDontSee('expired-unswept.pdf')
            ->assertDontSee('deleted.pdf')
            ->assertDontSee($third->uuid)
            ->assertDontSee($oldest->uuid);
    }

    public function test_recent_uploads_exclude_expired_and_deleted_files(): void
    {
        StoredFile::factory()->expired()->create();
        StoredFile::factory()->deleted()->create();
        $active = StoredFile::factory()->create();

        $response = $this->get(route('upload'));

        $this->assertSame([$active->uuid], $this->recentFiles($response)->pluck('uuid')->all());
    }

    public function test_a_recent_row_has_the_icon_date_size_meter_and_download_link(): void
    {
        $this->freezeSecond();
        config(['files.retention_minutes' => 1440]);

        $file = StoredFile::factory()->docx()->create([
            'original_name' => 'Contract <signed>.docx',
            'size_bytes' => 325_632,
            'created_at' => now()->setDate(2026, 12, 10)->setTime(9, 47, 5),
        ]);
        $this->travelTo($file->created_at->copy()->addHours(4)->addMinutes(17));

        $this->get(route('upload'))
            ->assertSee('data-uuid="'.$file->uuid.'"', false)
            ->assertSee('eph-ficon eph-ficon--docx', false)
            ->assertSee('title="Contract &lt;signed&gt;.docx"', false)
            ->assertSee('<time datetime="2026-12-10T09:47:05+00:00">10 Dec 2026, 09:47</time>', false)
            ->assertSee('318 KB')
            ->assertSee('data-lifespan-meter', false)
            ->assertSee('19 h 43 m')
            ->assertSee('href="'.route('files.download', $file->uuid).'"', false)
            ->assertSee('aria-label="Download Contract &lt;signed&gt;.docx"', false)
            ->assertSee('See all')
            ->assertSee('href="'.route('files.index').'"', false);
    }

    public function test_a_recent_row_name_opens_the_preview(): void
    {
        $file = StoredFile::factory()->docx()->create(['original_name' => 'Contract.docx', 'size_bytes' => 325_632]);

        $this->get(route('upload'))
            ->assertSee('class="eph-rowbtn js-preview-file up-row__label"', false)
            ->assertSee('data-mime="'.$file->mime_type.'"', false)
            ->assertSee('data-size="318 KB"', false)
            ->assertSee('data-expires-at="'.$file->expires_at->toIso8601String().'"', false)
            ->assertSee('data-content-url="'.route('files.content', $file->uuid).'"', false)
            ->assertSee('data-download-url="'.route('files.download', $file->uuid).'"', false)
            ->assertSee('>Contract.docx</button>', false);
    }

    public function test_a_recent_row_can_be_deleted_through_the_shared_dialog(): void
    {
        $file = StoredFile::factory()->create(['original_name' => 'Report <final>.pdf']);

        $this->get(route('upload'))
            ->assertOk()
            ->assertSeeInOrder([
                'aria-label="Download Report &lt;final&gt;.pdf"',
                'class="eph-iconbtn eph-iconbtn--danger js-delete-file"',
                'data-url="'.route('files.destroy', $file->uuid).'"',
                'data-name="Report &lt;final&gt;.pdf"',
                'aria-label="Delete Report &lt;final&gt;.pdf"',
                'aria-haspopup="dialog"',
            ], false)
            ->assertSee('id="delete-dialog"', false)
            ->assertSee('Delete this file?')
            ->assertSee('data-confirm-delete', false);
    }

    public function test_the_page_has_the_delete_dialog_and_url_template_even_without_files(): void
    {
        // Rows uploaded on this page are built in JS and need both.
        $this->get(route('upload'))
            ->assertOk()
            ->assertSee('data-destroy-url="'.route('files.destroy', '__uuid__').'"', false)
            ->assertSee('id="delete-dialog"', false)
            ->assertDontSee('js-delete-file', false);
    }

    public function test_the_empty_state_shows_when_nothing_is_active(): void
    {
        StoredFile::factory()->expired()->create();
        StoredFile::factory()->deleted()->create();

        $content = (string) $this->get(route('upload'))
            ->assertOk()
            ->assertSee('Nothing here yet. Files you upload show up here for 24 hours.')
            ->getContent();

        $this->assertMatchesRegularExpression('/<p class="up-recent__empty"\s+data-recent-empty>/', $content);
        $this->assertMatchesRegularExpression('/<table class="up-table"\s+hidden\s+data-recent-table>/', $content);
        $this->assertMatchesRegularExpression('/hidden\s+data-recent-more>/', $content);
    }

    public function test_with_files_the_empty_state_is_hidden(): void
    {
        StoredFile::factory()->create();

        $content = (string) $this->get(route('upload'))->getContent();

        $this->assertMatchesRegularExpression('/<p class="up-recent__empty"\s+hidden\s+data-recent-empty>/', $content);
        $this->assertMatchesRegularExpression('/<table class="up-table"\s+data-recent-table>/', $content);
    }

    public function test_the_page_runs_one_query_for_recent_files(): void
    {
        StoredFile::factory()->count(5)->create();

        DB::enableQueryLog();
        $this->get(route('upload'))->assertOk();
        $queries = collect(DB::getQueryLog())->pluck('query')
            ->filter(fn (string $sql): bool => str_contains($sql, 'from `files`'))
            ->values();

        // The shell's active-file count plus the recent list.
        $this->assertCount(2, $queries);
        $this->assertStringContainsString('limit 3', $queries->first(fn (string $sql): bool => ! str_contains($sql, 'count(*)')));
    }

    /**
     * @param  TestResponse<Response>  $response
     * @return Collection<int, StoredFile>
     */
    private function recentFiles(TestResponse $response): Collection
    {
        /** @var Collection<int, StoredFile> $files */
        $files = $response->viewData('recentFiles');

        return $files;
    }
}
