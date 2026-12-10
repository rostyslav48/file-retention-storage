<?php

namespace Tests\Feature;

use App\Models\StoredFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LayoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_upload_page_renders_the_shell(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('data-bs-theme="dark"', false)
            ->assertSee('name="csrf-token"', false)
            ->assertSee('id="toast-container"', false)
            ->assertSee('class="eph-shell"', false)
            ->assertSee('class="eph-side"', false)
            ->assertSee('class="eph-tabbar"', false)
            ->assertSee('Ephemera')
            ->assertSee('data-shell-upload', false)
            ->assertSee(route('files.index'), false)
            ->assertSee('<title>Upload · Ephemera</title>', false);
    }

    public function test_files_page_renders_the_shell(): void
    {
        $this->get('/files')
            ->assertOk()
            ->assertSee('name="csrf-token"', false)
            ->assertSee('id="toast-container"', false)
            ->assertSee('class="eph-shell"', false)
            ->assertSee(route('upload'), false);
    }

    public function test_every_page_is_set_up_for_turbo_drive(): void
    {
        foreach (['/' => 'upload', '/files' => 'files'] as $url => $page) {
            $html = (string) $this->get($url)->assertOk()->getContent();

            // Page marker read by app.js, which starts the page script on each Turbo visit.
            $this->assertStringContainsString('<body data-page="'.$page.'"', $html);
            // Live data: no cached previews, no hover prefetch.
            $this->assertStringContainsString('<meta name="turbo-cache-control" content="no-cache">', $html);
            $this->assertStringContainsString('<meta name="turbo-prefetch" content="false">', $html);
            // The upload panel (and its row template) and the snackbars outlive a visit on every page.
            $this->assertMatchesRegularExpression('/<section id="upload-panel"[^>]*data-turbo-permanent/', $html);
            $this->assertStringContainsString('id="upload-row"', $html);
            $this->assertMatchesRegularExpression('/<div id="toast-container"[^>]*data-turbo-permanent/', $html);
            $this->assertSame(1, substr_count($html, 'id="upload-panel"'));
            // The skip link keeps the browser's own focus move.
            $this->assertStringContainsString('href="#content" data-turbo="false"', $html);
            // One preview popup, outside <main>, re-bound by the page script after each visit (not permanent).
            $this->assertSame(1, substr_count($html, 'id="preview-dialog"'));
            $this->assertGreaterThan(strpos($html, '</main>'), strpos($html, 'id="preview-dialog"'));
            $this->assertDoesNotMatchRegularExpression('/<dialog[^>]*id="preview-dialog"[^>]*data-turbo-permanent/', $html);
        }
    }

    public function test_the_current_page_is_the_active_nav_item(): void
    {
        $upload = $this->get('/')->getContent();
        $this->assertSame(2, substr_count((string) $upload, 'aria-current="page"'), 'sidebar pill + tab');
        $this->assertStringContainsString('class="eph-nav is-active" href="'.route('upload').'"', (string) $upload);
        $this->assertStringContainsString('class="eph-tab is-active" href="'.route('upload').'"', (string) $upload);

        $files = $this->get('/files')->getContent();
        $this->assertSame(2, substr_count((string) $files, 'aria-current="page"'));
        $this->assertStringContainsString('class="eph-nav is-active" href="'.route('files.index').'"', (string) $files);
        $this->assertStringContainsString('class="eph-tab is-active" href="'.route('files.index').'"', (string) $files);
    }

    public function test_my_files_shows_the_number_of_active_files(): void
    {
        StoredFile::factory()->count(3)->create();
        StoredFile::factory()->expired()->create();
        StoredFile::factory()->deleted()->create();

        $this->get('/')
            ->assertSee('data-active-file-count="3"', false)
            ->assertSee('<span data-count-value>3</span>', false);
    }

    public function test_the_active_file_count_costs_one_query(): void
    {
        StoredFile::factory()->count(2)->create();

        DB::enableQueryLog();
        $this->get('/');
        // The Upload page also lists recent files; the shell itself adds a single COUNT.
        $counts = collect(DB::getQueryLog())->pluck('query')
            ->filter(fn (string $sql): bool => str_contains($sql, 'from `files`') && str_contains($sql, 'count(*)'));

        $this->assertCount(1, $counts);
    }

    public function test_the_retention_note_comes_from_config(): void
    {
        config(['files.retention_minutes' => 1440]);
        $this->get('/')
            ->assertSee('Files are deleted automatically 24 hours after upload.')
            ->assertSee('data-retention-seconds="86400"', false);

        config(['files.retention_minutes' => 90]);
        $this->get('/')->assertSee('Files are deleted automatically 90 minutes after upload.');
    }

    public function test_the_floating_upload_button_shows_on_my_files_only_when_files_are_listed(): void
    {
        $this->get('/files')->assertDontSee('class="eph-fab"', false);

        StoredFile::factory()->create();

        $this->get('/files')->assertSee('class="eph-fab"', false);
        $this->get('/')->assertDontSee('class="eph-fab"', false);
    }
}
