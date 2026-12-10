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
            'icon', 'title', 'size', 'meter', 'meter-fill', 'expiry', 'download', 'close', 'notice', 'scroller', 'pages',
            'loading', 'loading-text', 'error', 'pill', 'prev', 'next', 'page', 'page-mobile', 'zoom-out', 'zoom', 'zoom-in', 'fit',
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
            ->assertSee('data-preview-notice hidden', false);
    }

    public function test_copy_matches_the_design(): void
    {
        $this->blade('<x-preview-dialog />')
            ->assertSeeText('Preview not available')
            ->assertSeeText("This file can't be shown here. You can still download it and open it on your", false)
            ->assertSeeText('Download')
            ->assertDontSeeText("Preview isn't available for Word files yet", false);
    }

    public function test_docx_notice_has_desktop_and_phone_copy(): void
    {
        $this->blade('<x-preview-dialog />')
            ->assertSeeText('Simplified preview. The layout may differ from Word, so download the file for the original.')
            ->assertSeeText('Simplified preview. Download the file for the original layout.');
    }

    public function test_download_links_bypass_turbo_and_carry_no_file_until_opened(): void
    {
        $html = (string) $this->blade('<x-preview-dialog />');

        $this->assertSame(2, substr_count($html, 'data-preview-download'));
        $this->assertSame(2, substr_count($html, 'href="#" data-preview-download data-turbo="false"'));
    }
}
