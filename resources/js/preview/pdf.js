// PDF pages for the preview, drawn by pdf.js. Loaded with import() on the first PDF preview, so pdf.js and its worker
// never reach the first page load.
//
// - Every page gets a white box of its real size up front, so scrolling and the page indicator work before anything
//   is drawn. Only pages near the viewport get a canvas; pages that scroll far away give their canvas back.
// - A zoom changes the boxes at once (the old canvas stretches for a moment) and then redraws the pages in view at the
//   new scale and the screen's pixel ratio, so text stays sharp. A newer draw cancels an older one for the same page.
import { getDocument, GlobalWorkerOptions } from 'pdfjs-dist/legacy/build/pdf.mjs';
// Bundled by Vite as a .js file (servers that do not know .mjs would refuse it as a module worker).
import workerUrl from 'pdfjs-dist/legacy/build/pdf.worker.min.mjs?worker&url';

GlobalWorkerOptions.workerSrc = workerUrl;

// 72 PDF points are 96 CSS pixels.
const CSS_UNITS = 96 / 72;
// iOS Safari refuses canvases above 16.7 megapixels; stay below that and lower the pixel ratio for huge pages instead.
const MAX_CANVAS_PIXELS = 16_777_216;
// Wait this long after the last zoom or resize before redrawing, so a window drag does not redraw every frame.
const REDRAW_DELAY_MS = 120;

/**
 * @param {object} options
 * @param {ArrayBuffer} options.data the file's bytes
 * @param {HTMLElement} options.container the pages column; pages are appended to it
 * @param {HTMLElement} options.scroller the scrolling viewer (root for "near the viewport")
 * @param {AbortSignal} options.signal aborts loading (closing the popup)
 */
export async function createPdfRenderer({ data, container, scroller, signal }) {
    const task = getDocument({
        data,
        isEvalSupported: false,
        enableXfa: false,
        disableWorkerRendering: true,
        // Nothing but the bytes we already have: no range requests, no font or CMap downloads.
        disableRange: true,
        disableStream: true,
        disableAutoFetch: true,
        useSystemFonts: true,
        verbosity: 0,
    });
    const abort = () => task.destroy();
    signal.addEventListener('abort', abort, { once: true });

    let doc;
    let proxies;
    try {
        doc = await task.promise;
        proxies = await Promise.all(Array.from({ length: doc.numPages }, (_, i) => doc.getPage(i + 1)));
    } catch (error) {
        await task.destroy();
        throw error;
    } finally {
        signal.removeEventListener('abort', abort);
    }

    if (signal.aborted) {
        await task.destroy();
        throw new DOMException('Aborted', 'AbortError');
    }

    const pages = proxies.map((proxy, index) => {
        const base = proxy.getViewport({ scale: CSS_UNITS });
        const el = document.createElement('section');
        el.className = 'pv-page';
        el.setAttribute('aria-label', `Page ${index + 1} of ${proxies.length}`);

        return { proxy, el, width: base.width, height: base.height, near: false, task: null, canvas: null, drawn: null, token: 0 };
    });

    let scale = 1;
    let pixelRatio = window.devicePixelRatio || 1;
    let redrawTimer = null;
    let destroyed = false;

    function size(page) {
        page.el.style.width = `${Math.floor(page.width * scale)}px`;
        page.el.style.height = `${Math.floor(page.height * scale)}px`;
    }

    function release(page) {
        page.token += 1;
        page.task?.cancel();
        page.task = null;
        if (page.canvas) {
            // Zero size frees the bitmap at once (Safari keeps detached canvases' memory for a while otherwise).
            page.canvas.width = 0;
            page.canvas.height = 0;
            page.canvas.remove();
            page.canvas = null;
        }
        page.drawn = null;
        delete page.el.dataset.renderedScale;
    }

    function draw(page) {
        const key = `${scale}@${pixelRatio}`;
        if (destroyed || page.drawn === key) {
            return;
        }

        page.token += 1;
        const token = page.token;
        page.task?.cancel();

        const viewport = page.proxy.getViewport({ scale: scale * CSS_UNITS });
        const area = viewport.width * viewport.height;
        const outputScale = Math.min(pixelRatio, Math.sqrt(MAX_CANVAS_PIXELS / area));

        const canvas = document.createElement('canvas');
        canvas.className = 'pv-page__canvas';
        canvas.setAttribute('aria-hidden', 'true');
        canvas.width = Math.max(1, Math.floor(viewport.width * outputScale));
        canvas.height = Math.max(1, Math.floor(viewport.height * outputScale));

        const task = page.proxy.render({
            canvas,
            viewport,
            transform: outputScale === 1 ? undefined : [outputScale, 0, 0, outputScale, 0, 0],
        });
        page.task = task;

        task.promise.then(
            () => {
                if (token !== page.token || destroyed) {
                    canvas.width = 0;
                    canvas.height = 0;

                    return;
                }
                page.task = null;
                if (page.canvas) {
                    page.canvas.width = 0;
                    page.canvas.height = 0;
                    page.canvas.remove();
                }
                page.canvas = canvas;
                page.drawn = key;
                page.el.dataset.renderedScale = String(scale);
                page.el.append(canvas);
            },
            () => {
                // Cancelled by a newer draw or by closing, or a broken page: leave the white page.
                canvas.width = 0;
                canvas.height = 0;
                if (token === page.token) {
                    page.task = null;
                }
            },
        );
    }

    function redrawNear() {
        clearTimeout(redrawTimer);
        redrawTimer = null;
        pages.filter((page) => page.near).forEach(draw);
    }

    const observer = new IntersectionObserver(
        (entries) => {
            entries.forEach((entry) => {
                const page = pages.find((candidate) => candidate.el === entry.target);
                page.near = entry.isIntersecting;
                if (page.near) {
                    if (!redrawTimer) {
                        draw(page);
                    }
                } else {
                    release(page);
                }
            });
        },
        // One screen above and below, half a screen to the sides.
        { root: scroller, rootMargin: '100% 50%' },
    );

    pages.forEach((page) => {
        size(page);
        container.append(page.el);
        observer.observe(page.el);
    });

    // A window moved to a screen with another pixel ratio (or browser zoom changed): redraw sharp.
    let ratioQuery = null;
    const onRatioChange = () => {
        pixelRatio = window.devicePixelRatio || 1;
        watchRatio();
        redrawNear();
    };
    function watchRatio() {
        ratioQuery?.removeEventListener('change', onRatioChange);
        ratioQuery = window.matchMedia(`(resolution: ${window.devicePixelRatio || 1}dppx)`);
        ratioQuery.addEventListener('change', onRatioChange, { once: true });
    }
    watchRatio();

    return {
        kind: 'pdf',
        pageCount: pages.length,
        naturalWidth: Math.max(...pages.map((page) => page.width)),
        firstPageRatio: pages[0].height / pages[0].width,
        pageElements: () => pages.map((page) => page.el),

        /**
         * Resize every page to `next` now; redraw the pages in view now (`immediate`) or once zooming settles.
         */
        setScale(next, { immediate = false } = {}) {
            scale = next;
            pages.forEach(size);
            clearTimeout(redrawTimer);
            if (immediate) {
                redrawNear();
            } else {
                redrawTimer = setTimeout(redrawNear, REDRAW_DELAY_MS);
            }
        },

        destroy() {
            destroyed = true;
            clearTimeout(redrawTimer);
            observer.disconnect();
            ratioQuery?.removeEventListener('change', onRatioChange);
            pages.forEach(release);
            pages.forEach((page) => page.el.remove());
            // Ends the worker too.
            return task.destroy();
        },
    };
}
