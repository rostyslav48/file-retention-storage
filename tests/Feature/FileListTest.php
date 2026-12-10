<?php

namespace Tests\Feature;

use App\Models\StoredFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

class FileListTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_shows_the_details_and_actions_of_a_file(): void
    {
        $this->freezeSecond();

        $file = StoredFile::factory()->create([
            'original_name' => 'report.pdf',
            'size_bytes' => 1536 * 1024,
            'created_at' => Carbon::parse('2026-12-10 14:02:00', 'UTC'),
        ]);
        $this->travelTo(Carbon::parse('2026-12-10 16:32:00', 'UTC'));

        $this->get(route('files.index'))
            ->assertOk()
            ->assertSee('<h1 class="eph-headline">My files</h1>', false)
            ->assertSee('1 file')
            ->assertSee('report.pdf')
            ->assertSee('title="report.pdf"', false)
            ->assertSee('eph-ficon--pdf', false)
            ->assertSee('1.5 MB')
            ->assertSee('Uploaded (UTC)')
            ->assertSee('<time datetime="2026-12-10T14:02:00+00:00">10 Dec 2026, 14:02</time>', false)
            ->assertSee('href="'.route('files.download', $file->uuid).'"', false)
            ->assertSee('aria-label="Download report.pdf"', false)
            ->assertSee('data-url="'.route('files.destroy', $file->uuid).'"', false)
            ->assertSee('aria-label="Delete report.pdf"', false);
    }

    public function test_the_file_name_is_the_button_that_opens_the_preview(): void
    {
        $file = StoredFile::factory()->create([
            'original_name' => 'Q4 <draft>.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 1536 * 1024,
        ]);

        $html = (string) $this->get(route('files.index'))->assertOk()->getContent();

        $this->assertStringContainsString('<tr data-uuid="'.$file->uuid.'">', $html);
        $this->assertSame(1, substr_count($html, 'js-preview-file'));
        $this->assertMatchesRegularExpression('/<button type="button"\s+class="eph-rowbtn js-preview-file files-name__text"/', $html);
        foreach ([
            'aria-haspopup="dialog"',
            'title="Q4 &lt;draft&gt;.pdf"',
            'data-name="Q4 &lt;draft&gt;.pdf"',
            'data-mime="application/pdf"',
            'data-size="1.5 MB"',
            'data-expires-at="'.$file->expires_at->toIso8601String().'"',
            'data-content-url="'.route('files.content', $file->uuid).'"',
            'data-download-url="'.route('files.download', $file->uuid).'"',
            '>Q4 &lt;draft&gt;.pdf</button>',
        ] as $attribute) {
            $this->assertStringContainsString($attribute, $html);
        }
    }

    public function test_each_row_has_a_lifespan_meter_with_the_countdown(): void
    {
        $this->freezeSecond();
        config(['files.retention_minutes' => 1440]);

        StoredFile::factory()->create(['created_at' => now()->subHours(2)->subMinutes(30)]);

        $response = $this->get(route('files.index'))->assertOk();
        // The rows only (the layout's preview popup has a meter of its own).
        $html = Str::between((string) $response->getContent(), '<tbody', '</tbody>');

        // One meter in the table column and one in the narrow layout's second line.
        $this->assertSame(2, substr_count($html, 'role="meter"'));
        $this->assertSame(2, substr_count($html, 'aria-valuetext="Deleted in 21 hours 30 minutes"'));
        $this->assertSame(2, substr_count($html, '>21 h 30 m</span>'));
        $response
            ->assertSee('aria-valuenow="90"', false)
            ->assertSee('style="width: 89.58%"', false)
            ->assertSee('data-retention-seconds="86400"', false)
            ->assertDontSee('eph-meter--low');
    }

    public function test_a_file_in_its_last_quarter_has_a_low_meter(): void
    {
        $this->freezeSecond();
        config(['files.retention_minutes' => 1440]);

        StoredFile::factory()->create(['created_at' => now()->subHours(23)->subMinutes(53)]);

        $html = (string) $this->get(route('files.index'))->assertOk()->getContent();

        $this->assertSame(2, substr_count($html, 'eph-meter eph-meter--low'));
        $this->assertSame(2, substr_count($html, '>7 m</span>'));
    }

    public function test_it_renders_the_delete_dialog(): void
    {
        StoredFile::factory()->create();

        $this->get(route('files.index'))
            ->assertOk()
            ->assertSee('id="delete-dialog"', false)
            ->assertSee('aria-labelledby="delete-dialog-title"', false)
            ->assertSee('Delete this file?')
            ->assertSee('class="eph-btn eph-btn--text eph-confirm__cancel"', false)
            ->assertSee('data-confirm-delete', false);
    }

    public function test_it_lists_only_active_files(): void
    {
        $active = StoredFile::factory()->create(['original_name' => 'active.pdf']);
        StoredFile::factory()->expired()->create(['original_name' => 'expired.pdf']);
        StoredFile::factory()->deleted()->create(['original_name' => 'deleted.pdf']);

        $this->get(route('files.index'))
            ->assertOk()
            ->assertSee($active->original_name)
            ->assertDontSee('expired.pdf')
            ->assertDontSee('deleted.pdf');
    }

    public function test_it_lists_newest_files_first(): void
    {
        StoredFile::factory()->create(['original_name' => 'middle.pdf', 'created_at' => now()->subHours(2)]);
        StoredFile::factory()->create(['original_name' => 'oldest.pdf', 'created_at' => now()->subHours(3)]);
        StoredFile::factory()->create(['original_name' => 'newest.pdf', 'created_at' => now()->subHour()]);

        $this->get(route('files.index'))
            ->assertOk()
            ->assertSeeInOrder(['newest.pdf', 'middle.pdf', 'oldest.pdf']);
    }

    public function test_it_paginates_twenty_files_per_page(): void
    {
        // file-01 is the newest, file-21 the oldest.
        foreach (range(1, 21) as $i) {
            StoredFile::factory()->create([
                'original_name' => sprintf('file-%02d.pdf', $i),
                'created_at' => now()->subMinutes($i),
            ]);
        }

        $this->get(route('files.index'))
            ->assertOk()
            ->assertSee('file-01.pdf')
            ->assertSee('file-20.pdf')
            ->assertDontSee('file-21.pdf')
            ->assertSee('21 files')
            ->assertSee('1–20 of 21')
            ->assertSee(route('files.index', ['page' => 2]), false);

        $this->get(route('files.index', ['page' => 2]))
            ->assertOk()
            ->assertSee('file-21.pdf')
            ->assertSee('21–21 of 21')
            ->assertDontSee('file-20.pdf');
    }

    public function test_a_page_past_the_end_redirects_to_the_last_page(): void
    {
        StoredFile::factory()->count(21)->create();

        $this->get(route('files.index', ['page' => 5]))
            ->assertRedirect(route('files.index', ['page' => 2]));
    }

    public function test_it_shows_an_empty_state(): void
    {
        StoredFile::factory()->deleted()->create();

        config(['files.retention_minutes' => 1440]);

        $this->get(route('files.index'))
            ->assertOk()
            ->assertSee('0 files')
            ->assertSee('No files right now')
            ->assertSee('Uploaded files show up here and are deleted automatically 24 hours later.')
            ->assertSee('href="'.route('upload').'"', false)
            ->assertDontSee('<table', false)
            ->assertDontSee('id="delete-dialog"', false);
    }

    public function test_it_escapes_file_names(): void
    {
        StoredFile::factory()->create(['original_name' => '"><script>alert(1)</script>.pdf']);

        $this->get(route('files.index'))
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false);
    }
}
