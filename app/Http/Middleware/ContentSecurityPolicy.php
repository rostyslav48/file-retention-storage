<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Content-Security-Policy for the app's HTML pages. Nothing on a page may load from another origin, run inline script
 * or be framed.
 *
 * - Scripts, styles, fonts, images, fetches and workers come from the app's own origin (the Vite build).
 * - `style-src 'unsafe-inline'`: style attributes (lifespan meter width, the preview's sizes and zoom), Turbo's
 *   progress-bar <style> and the <style> elements docx-preview writes for a Word document.
 * - `img-src data: blob:` and `font-src data:`: Bootstrap's inline SVG icons, the fonts pdf.js builds from a PDF's
 *   embedded font data, and a Word document's own images and fonts (docx-preview turns them into data: URLs).
 * - The Word preview does not filter the CSS in a document: this policy is what stops it loading anything from
 *   another origin (an image or font url(), an @import).
 * - `worker-src blob:`: pdf.js may start its worker from a blob: URL.
 *
 * Registered with `prepend()` in bootstrap/app.php, so it is the outermost global middleware: responses made by other
 * global middleware (the maintenance-mode 503, a 413 for an oversized POST) and error pages carry the policy too.
 * Responses that set their own policy keep it: the file content endpoint sends `sandbox; default-src 'none'`.
 *
 * By design this also blocks the inline scripts of Laravel's debug exception page (APP_DEBUG=true), so that page is
 * not interactive; read the log or the page's text instead. Never add `'unsafe-inline'` (or a nonce or hash for it) to
 * `script-src` to make it work: that would let any injected markup run script on every page.
 */
class ContentSecurityPolicy
{
    private const DIRECTIVES = [
        'default-src' => "'self'",
        'script-src' => "'self'",
        'style-src' => "'self' 'unsafe-inline'",
        'img-src' => "'self' data: blob:",
        'font-src' => "'self' data:",
        'connect-src' => "'self'",
        'worker-src' => "'self' blob:",
        'object-src' => "'none'",
        'base-uri' => "'none'",
        'form-action' => "'self'",
        'frame-ancestors' => "'none'",
    ];

    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        if ($this->isHtml($response) && ! $response->headers->has('Content-Security-Policy')) {
            $response->headers->set('Content-Security-Policy', self::header());
        }

        return $response;
    }

    public static function header(): string
    {
        $parts = [];
        foreach (self::DIRECTIVES as $directive => $sources) {
            $parts[] = "{$directive} {$sources}";
        }

        return implode('; ', $parts);
    }

    private function isHtml(Response $response): bool
    {
        return str_starts_with(strtolower((string) $response->headers->get('Content-Type')), 'text/html');
    }
}
