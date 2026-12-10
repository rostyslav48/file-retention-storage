{{--
    File preview popup, driven by resources/js/preview/index.js (window.Ephemera.preview.open / close).
    Include once per page, outside <main>. Everything file-specific (name, size, meter, links, pages) is filled in by the
    script on open and cleared on close, so the markup itself is static and safe to cache.
    Desktop (≥ 768px): 1040px dialog over a 60% scrim. iPhone (< 768px): full screen, Close left, Download icon right.
--}}
<dialog class="pv" id="preview-dialog" aria-labelledby="preview-dialog-title" data-state="idle">
    <header class="pv-head">
        <span class="eph-ficon pv-head__icon" data-preview-icon aria-hidden="true"></span>
        <div class="pv-head__text">
            <h2 class="pv-head__title" id="preview-dialog-title" data-preview-title></h2>
            <div class="pv-head__meta">
                <span data-preview-size></span>
                <span aria-hidden="true">·</span>
                <span class="pv-meter" data-preview-meter role="meter" aria-label="Time left"
                      aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
                    <span class="pv-meter__fill" data-preview-meter-fill></span>
                </span>
                <span class="pv-head__expiry" data-preview-expiry></span>
            </div>
        </div>
        <a class="pv-download" href="#" data-preview-download data-turbo="false">
            <i class="bi bi-download" aria-hidden="true"></i>
            <span class="pv-download__label">Download</span>
        </a>
        <button type="button" class="eph-iconbtn pv-close" data-preview-close aria-label="Close preview">
            <i class="bi bi-x-lg" aria-hidden="true"></i>
        </button>
    </header>

    <p class="pv-notice" data-preview-notice hidden>
        <i class="bi bi-info-circle" aria-hidden="true"></i>
        <span class="pv-desktop-only">Simplified preview. The layout may differ from Word, so download the file for the original.</span>
        <span class="pv-mobile-only">Simplified preview. Download the file for the original layout.</span>
    </p>

    <div class="pv-viewer">
        <div class="pv-scroller" data-preview-scroller tabindex="0" aria-label="Document pages">
            <div class="pv-pages" data-preview-pages></div>
        </div>

        <div class="pv-loading" data-preview-loading role="status">
            <svg class="pv-spinner" width="40" height="40" viewBox="0 0 40 40" aria-hidden="true">
                <circle cx="20" cy="20" r="16" fill="none" stroke="var(--surface-3)" stroke-width="4"></circle>
                <path d="M20 4a16 16 0 0 1 16 16" fill="none" stroke="var(--accent)" stroke-width="4" stroke-linecap="round"></path>
            </svg>
            <span data-preview-loading-text></span>
        </div>

        <div class="pv-error" data-preview-error role="alert" hidden>
            <span class="pv-error__icon"><i class="bi bi-eye-slash" aria-hidden="true"></i></span>
            <h3 class="pv-error__title">Preview not available</h3>
            <p class="pv-error__text">
                This file can't be shown here. You can still download it and open it on your
                <span class="pv-desktop-only">device.</span><span class="pv-mobile-only">phone.</span>
            </p>
            <a class="eph-btn eph-btn--primary pv-error__download" href="#" data-preview-download data-turbo="false">
                <i class="bi bi-download" aria-hidden="true"></i>
                Download
            </a>
        </div>

        <div class="pv-pill" data-preview-pill hidden>
            <div class="pv-pill__controls">
                <button type="button" class="eph-iconbtn" data-preview-prev aria-label="Previous page">
                    <i class="bi bi-chevron-left" aria-hidden="true"></i>
                </button>
                <span class="pv-pill__page" data-preview-page></span>
                <button type="button" class="eph-iconbtn" data-preview-next aria-label="Next page">
                    <i class="bi bi-chevron-right" aria-hidden="true"></i>
                </button>
                <span class="pv-pill__divider" aria-hidden="true"></span>
                <button type="button" class="eph-iconbtn" data-preview-zoom-out aria-label="Zoom out">
                    <i class="bi bi-dash-lg" aria-hidden="true"></i>
                </button>
                <span class="pv-pill__zoom" data-preview-zoom aria-live="polite"></span>
                <button type="button" class="eph-iconbtn" data-preview-zoom-in aria-label="Zoom in">
                    <i class="bi bi-plus-lg" aria-hidden="true"></i>
                </button>
                <button type="button" class="eph-iconbtn pv-pill__fit" data-preview-fit aria-label="Fit to width"
                        title="Fit to width" aria-pressed="true">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"
                         stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M3 5v14M21 5v14M7 12h10M10 9l-3 3 3 3M14 9l3 3-3 3"></path>
                    </svg>
                </button>
            </div>
            <span class="pv-pill__mobile" data-preview-page-mobile aria-live="polite"></span>
        </div>
    </div>
</dialog>
