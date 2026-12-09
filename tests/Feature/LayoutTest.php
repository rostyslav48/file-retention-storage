<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LayoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_upload_page_renders_the_layout(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('name="csrf-token"', false)
            ->assertSee('id="toast-container"', false)
            ->assertSee(route('files.index'), false);
    }

    public function test_files_page_renders_the_layout(): void
    {
        $this->get('/files')
            ->assertOk()
            ->assertSee('name="csrf-token"', false)
            ->assertSee('id="toast-container"', false)
            ->assertSee(route('upload'), false);
    }
}
