<?php

namespace Tests\Feature;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Tests\TestCase;

class PaginationViewTest extends TestCase
{
    /**
     * @return LengthAwarePaginator<int, int>
     */
    private function paginator(int $total, int $page): LengthAwarePaginator
    {
        /** @var list<int> $items */
        $items = $total > 0 ? range(1, $total) : [];

        return new LengthAwarePaginator(
            array_slice($items, ($page - 1) * 20, 20),
            $total,
            20,
            $page,
            ['path' => 'http://localhost/files'],
        );
    }

    public function test_ephemera_view_is_the_default_pagination_view(): void
    {
        $this->assertSame('vendor.pagination.ephemera', Paginator::$defaultView);
    }

    public function test_first_page_shows_the_range_and_a_next_link(): void
    {
        $html = $this->paginator(23, 1)->links()->toHtml();

        $this->assertStringContainsString('class="eph-pager"', $html);
        $this->assertStringContainsString('1–20 of 23', $html);
        $this->assertMatchesRegularExpression('/<span class="eph-iconbtn is-disabled"[^>]*aria-label="Previous page"/', $html);
        $this->assertStringContainsString('href="http://localhost/files?page=2" rel="next" aria-label="Next page"', $html);
    }

    public function test_last_page_shows_the_range_and_a_previous_link(): void
    {
        $html = $this->paginator(23, 2)->links()->toHtml();

        $this->assertStringContainsString('21–23 of 23', $html);
        $this->assertStringContainsString('href="http://localhost/files?page=1" rel="prev" aria-label="Previous page"', $html);
        $this->assertMatchesRegularExpression('/<span class="eph-iconbtn is-disabled"[^>]*aria-label="Next page"/', $html);
    }

    public function test_a_single_page_disables_both_buttons(): void
    {
        $html = $this->paginator(3, 1)->links()->toHtml();

        $this->assertStringContainsString('1–3 of 3', $html);
        $this->assertSame(2, substr_count($html, 'aria-disabled="true"'));
    }

    public function test_nothing_is_rendered_without_items(): void
    {
        $this->assertSame('', trim($this->paginator(0, 1)->links()->toHtml()));
    }
}
