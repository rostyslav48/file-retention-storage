<?php

namespace Tests\Feature;

use App\Models\StoredFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
            'created_at' => now()->subHours(2)->subMinutes(30),
        ]);

        $this->get(route('files.index'))
            ->assertOk()
            ->assertSee('report.pdf')
            ->assertSee('PDF')
            ->assertSee('1.5 MB')
            ->assertSee($file->created_at->format('Y-m-d H:i').' UTC')
            ->assertSee('21h 30m')
            ->assertSee('href="'.route('files.download', $file->uuid).'"', false)
            ->assertSee('data-url="'.route('files.destroy', $file->uuid).'"', false);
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
            ->assertSee(route('files.index', ['page' => 2]), false);

        $this->get(route('files.index', ['page' => 2]))
            ->assertOk()
            ->assertSee('file-21.pdf')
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

        $this->get(route('files.index'))
            ->assertOk()
            ->assertSee('No files yet.')
            ->assertDontSee('<table', false);
    }

    public function test_it_escapes_file_names(): void
    {
        StoredFile::factory()->create(['original_name' => '"><script>alert(1)</script>.pdf']);

        $this->get(route('files.index'))
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false);
    }
}
