{{--
    Upload progress (resources/js/upload.js): a floating panel on desktop, a collapsible card above the tab bar on phones.
    In the layout and `data-turbo-permanent`, so uploads keep their progress and results across Turbo visits.
--}}
<section id="upload-panel" class="up-panel" aria-labelledby="upload-panel-title" data-turbo-permanent hidden>
    <div class="up-panel__head" data-panel-head>
        <h2 id="upload-panel-title" class="up-panel__title" aria-live="polite" data-panel-title></h2>
        <span class="up-panel__summary" data-panel-summary></span>
        <button type="button" class="eph-iconbtn up-panel__toggle" aria-expanded="false" aria-controls="upload-panel-list"
                aria-label="Show uploads" data-panel-toggle>
            <i class="bi bi-chevron-up" aria-hidden="true"></i>
        </button>
        <button type="button" class="eph-iconbtn up-panel__close" aria-label="Close uploads panel" data-panel-close>
            <i class="bi bi-x-lg" aria-hidden="true"></i>
        </button>
    </div>
    <div class="up-panel__bar" aria-hidden="true"><span data-panel-bar></span></div>
    <ul id="upload-panel-list" class="up-panel__list" data-panel-list></ul>
    <div class="up-panel__foot" hidden data-panel-foot>
        <a class="eph-btn eph-btn--text" href="{{ route('files.index') }}">Go to My files</a>
    </div>

    <template id="upload-row">
        <li class="up-item">
            <span class="eph-ficon" aria-hidden="true"></span>
            <span class="up-item__name"></span>
            <span class="up-item__state">
                <span class="up-ring" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
                    <svg viewBox="0 0 22 22" aria-hidden="true" focusable="false">
                        <circle class="up-ring__track" cx="11" cy="11" r="8"></circle>
                        <circle class="up-ring__fill" cx="11" cy="11" r="8"></circle>
                    </svg>
                </span>
            </span>
            <span class="up-item__msg" hidden></span>
        </li>
    </template>
</section>
