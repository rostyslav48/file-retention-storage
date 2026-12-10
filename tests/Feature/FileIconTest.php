<?php

namespace Tests\Feature;

use Tests\TestCase;

class FileIconTest extends TestCase
{
    public function test_pdf_icon(): void
    {
        $this->blade('<x-file-icon extension="pdf" />')
            ->assertSee('class="eph-ficon eph-ficon--pdf"', false)
            ->assertDontSee('eph-ficon--long', false)
            ->assertSee('aria-hidden="true"', false)
            ->assertSee('>PDF<', false);
    }

    public function test_docx_icon_is_case_insensitive_and_keeps_extra_classes(): void
    {
        $this->blade('<x-file-icon extension="DOCX" class="me-2" />')
            ->assertSee('class="eph-ficon eph-ficon--docx eph-ficon--long me-2"', false)
            ->assertSee('>DOCX<', false);
    }

    public function test_unknown_type_gets_no_type_colour(): void
    {
        $this->blade('<x-file-icon extension="txt" />')
            ->assertSee('class="eph-ficon"', false)
            ->assertSee('>TXT<', false);
    }
}
