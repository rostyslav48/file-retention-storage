<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * <x-preview-dialog>: the static shell that resources/js/preview/index.js fills in.
 */
class PreviewDialogTest extends TestCase
{
    public function test_renders_a_labelled_closed_dialog(): void
    {
        $this->blade('<x-preview-dialog />')
            ->assertSee('<dialog class="pv" id="preview-dialog" aria-labelledby="preview-dialog-title" data-state="idle">', false)
            ->assertSee('id="preview-dialog-title"', false)
            ->assertDontSee('<dialog class="pv" id="preview-dialog" open', false);
    }

    public function test_has_every_hook_the_script_needs(): void
    {
        $view = $this->blade('<x-preview-dialog />');

        foreach ([
            'icon', 'title', 'size', 'meter', 'meter-fill', 'expiry', 'download', 'close', 'scroller', 'pages',
            'loading', 'loading-text', 'error', 'error-text', 'error-word', 'pill', 'prev', 'next', 'page', 'page-mobile', 'zoom-out', 'zoom', 'zoom-in', 'fit',
        ] as $hook) {
            $view->assertSee("data-preview-{$hook}", false);
        }
    }

    public function test_controls_have_accessible_names_and_initial_states(): void
    {
        $this->blade('<x-preview-dialog />')
            ->assertSee('aria-label="Close preview"', false)
            ->assertSee('aria-label="Previous page"', false)
            ->assertSee('aria-label="Next page"', false)
            ->assertSee('aria-label="Zoom out"', false)
            ->assertSee('aria-label="Zoom in"', false)
            ->assertSee('aria-label="Fit to width"', false)
            ->assertSee('aria-pressed="true"', false)
            ->assertSee('role="meter"', false)
            ->assertSee('data-preview-loading role="status"', false)
            ->assertSee('data-preview-error role="alert" hidden', false)
            ->assertSee('data-preview-pill hidden', false)
            ->assertSee('data-preview-error-word hidden', false)
            ->assertDontSee('data-preview-error-text hidden', false);
    }

    public function test_copy_matches_the_design(): void
    {
        $this->blade('<x-preview-dialog />')
            ->assertSeeText('Preview not available')
            ->assertSeeText("This file can't be shown here. You can still download it and open it on your", false)
            ->assertSeeText("Preview isn't available for Word files yet. Download the file to open it.", false)
            ->assertSeeText('Download');
    }

    public function test_has_no_docx_notice(): void
    {
        $this->blade('<x-preview-dialog />')
            ->assertDontSee('data-preview-notice', false)
            ->assertDontSeeText('Simplified preview');
    }

    public function test_download_links_bypass_turbo_and_carry_no_file_until_opened(): void
    {
        $html = (string) $this->blade('<x-preview-dialog />');

        $this->assertSame(2, substr_count($html, 'data-preview-download'));
        $this->assertSame(2, substr_count($html, 'href="#" data-preview-download data-turbo="false"'));
    }
}
