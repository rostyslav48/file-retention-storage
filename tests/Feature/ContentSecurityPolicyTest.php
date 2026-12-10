<?php

namespace Tests\Feature;

use App\Http\Middleware\ContentSecurityPolicy;
use App\Models\StoredFile;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class ContentSecurityPolicyTest extends TestCase
{
    use RefreshDatabase;

    private const POLICY = "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; "
        ."img-src 'self' data: blob:; font-src 'self' data:; connect-src 'self'; worker-src 'self' blob:; "
        ."object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'";

    public function test_the_policy_is_exactly_the_planned_one(): void
    {
        $this->assertSame(self::POLICY, ContentSecurityPolicy::header());
    }

    public function test_html_pages_get_the_policy(): void
    {
        $this->assertPolicy($this->get(route('upload'))->assertOk());
        $this->assertPolicy($this->get(route('files.index'))->assertOk());
    }

    public function test_error_pages_get_the_policy(): void
    {
        $this->assertPolicy($this->get('/no-such-page')->assertNotFound());
    }

    /**
     * The maintenance 503 comes from global middleware: only an outermost (prepended) policy wraps it.
     */
    public function test_the_maintenance_mode_page_gets_the_policy(): void
    {
        $this->app->maintenanceMode()->activate([]);

        try {
            $this->assertPolicy($this->get(route('upload'))->assertServiceUnavailable());
        } finally {
            $this->app->maintenanceMode()->deactivate();
        }
    }

    public function test_an_oversized_post_rejected_by_global_middleware_gets_the_policy(): void
    {
        $response = $this->call('POST', route('files.store'), server: ['CONTENT_LENGTH' => (string) (PHP_INT_MAX >> 1)]);

        $this->assertPolicy($response->assertStatus(413));
    }

    public function test_it_is_the_outermost_global_middleware(): void
    {
        $kernel = $this->app->make(Kernel::class);
        $this->assertInstanceOf(HttpKernel::class, $kernel);
        $this->assertSame(ContentSecurityPolicy::class, $kernel->getGlobalMiddleware()[0]);
    }

    public function test_script_src_never_allows_inline_script(): void
    {
        $this->assertMatchesRegularExpression('/(^|; )script-src \'self\'(;|$)/', ContentSecurityPolicy::header());
        $this->assertStringNotContainsString('nonce-', ContentSecurityPolicy::header());
        $this->assertStringNotContainsString('sha256-', ContentSecurityPolicy::header());
    }

    public function test_no_directive_allows_another_origin(): void
    {
        foreach (explode(';', ContentSecurityPolicy::header()) as $directive) {
            $sources = array_slice(explode(' ', trim($directive)), 1);
            foreach ($sources as $source) {
                $this->assertContains($source, ["'self'", "'none'", "'unsafe-inline'", 'data:', 'blob:'], $directive);
            }
        }
        $this->assertStringNotContainsString("'unsafe-eval'", ContentSecurityPolicy::header());
    }

    public function test_json_responses_are_left_alone(): void
    {
        Storage::fake('s3');

        $response = $this->postJson(route('files.store'), [])->assertUnprocessable();

        $response->assertHeaderMissing('Content-Security-Policy');
    }

    public function test_the_file_content_endpoint_keeps_its_own_sandbox_policy(): void
    {
        Storage::fake('s3');
        $file = StoredFile::factory()->create(['size_bytes' => 8, 'mime_type' => 'application/pdf']);
        Storage::disk('s3')->put($file->storageKey(), '%PDF-1.4');

        $this->get(route('files.content', $file->uuid))
            ->assertOk()
            ->assertHeader('Content-Security-Policy', "sandbox; default-src 'none'");
    }

    /**
     * @param  TestResponse<Response>  $response
     */
    private function assertPolicy(TestResponse $response): void
    {
        $response->assertHeader('Content-Security-Policy', self::POLICY);
    }
}
