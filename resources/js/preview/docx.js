// DOCX pages for the preview, laid out as HTML by docx-preview (a simplified layout). Loaded with import() on the first
// DOCX preview. The protection is deliberately small, for an app used locally by one person (uploader = viewer):
//
// - The document is rendered into detached nodes, cleaned by sanitize() below (no script, frames, plugins, event
//   handlers or script URLs), and only then put in a shadow root, so its styles stay out of the app and the app's out
//   of it. The CSS docx-preview writes is not filtered: the page's Content-Security-Policy refuses any image, font or
//   stylesheet from another origin, and `script-src 'self'` backs up the script removal.
// - The shadow host sits in a light-DOM frame with paint containment (preview.css `.pv-docx-frame`): nothing in the
//   document, not even position: fixed or a :host rule, can paint outside the frame, so it cannot cover the popup's
//   header or pill.
// - Zoom scales the rendered pages with a transform; the host box takes the scaled size so the viewer scrolls the
//   same way as for a PDF. Text stays vector, so it is sharp at any zoom.
import { parseAsync, renderDocument } from 'docx-preview';

const REMOVE = 'script, iframe, object, embed, link, meta, base';
const URL_ATTRIBUTES = new Set(['href', 'xlink:href', 'src']);

/** True for a javascript: or vbscript: URL, the way a browser reads it (spaces and control characters dropped). */
function isScriptUrl(value) {
    return /^(javascript|vbscript):/i.test(value.replace(/[\u0000-\u0020\u007f]/g, ''));
}

/**
 * Remove what could run script from docx-preview's output: script, frame, plugin, link, meta and base elements,
 * on* attributes, and javascript:/vbscript: URLs. Links left get target="_blank" rel="noopener noreferrer", except
 * "#bookmark" ones. Returns the top-level nodes that are left.
 *
 * @param {Node[]} nodes
 * @returns {Node[]}
 */
export function sanitize(nodes) {
    const elements = nodes.filter((node) => node.nodeType === Node.ELEMENT_NODE);
    elements.flatMap((root) => [root, ...root.querySelectorAll('*')]).forEach((el) => {
        if (el.matches(REMOVE)) {
            el.remove();

            return;
        }
        [...el.attributes].forEach(({ name, value }) => {
            const lower = name.toLowerCase();
            if (lower.startsWith('on') || (URL_ATTRIBUTES.has(lower) && isScriptUrl(value))) {
                el.removeAttribute(name);
            }
        });
        // Document links open in a new tab instead of leaving the app; "#bookmark" links stay as docx-preview made them.
        if (el.matches('a[href]:not([href^="#"])')) {
            el.setAttribute('target', '_blank');
            el.setAttribute('rel', 'noopener noreferrer');
        }
    });

    return nodes.filter((node) => node.nodeType !== Node.ELEMENT_NODE || !node.matches(REMOVE));
}

// Elements are built in a document with no window: nothing in it loads or runs, even when docx-preview sets an image
// source before sanitize() has looked at it (it sets `src = null` for a picture it cannot find, which would fetch
// "/null"). The cleaned nodes are adopted into the page only when they are put in the shadow root.
const inert = document.implementation.createHTMLDocument('');

/** docx-preview's element factory (its `h` option), on the inert document. */
function inertElement(spec) {
    if (typeof spec === 'string') {
        return inert.createTextNode(spec);
    }
    if (spec instanceof Node) {
        return spec;
    }

    const { ns, tagName, className, style, children, ...props } = spec;
    if (tagName === '#fragment') {
        const fragment = inert.createDocumentFragment();
        children?.forEach((child) => fragment.appendChild(inertElement(child)));

        return fragment;
    }
    if (tagName === '#comment') {
        return inert.createComment(children ? String(children[0]) : '');
    }

    const el = ns ? inert.createElementNS(ns, tagName) : inert.createElement(tagName);
    if (className) {
        el.setAttribute('class', className);
    }
    if (typeof style === 'string') {
        el.setAttribute('style', style);
    } else if (style) {
        Object.assign(el.style, style);
    }
    Object.entries(props).forEach(([key, value]) => {
        if (value !== undefined) {
            el[key] = value;
        }
    });
    children?.forEach((child) => el.appendChild(inertElement(child)));

    return el;
}

const OPTIONS = {
    h: inertElement,
    className: 'docx',
    inWrapper: true,
    breakPages: true,
    // Word records where its pages ended (w:lastRenderedPageBreak); following those gives Word's pages instead of
    // one tall page per section. Documents without them are split into page-high slices for the indicator (below).
    ignoreLastRenderedPageBreak: false,
    experimental: false,
    // data: URLs for images and fonts: nothing to revoke, nothing fetched.
    useBase64URL: true,
    // Embedded HTML chunks would be rendered in an iframe; leave them out.
    renderAltChunks: false,
    renderComments: false,
    renderChanges: false,
    renderHeaders: true,
    renderFooters: true,
    renderFootnotes: true,
    renderEndnotes: true,
};

// The page look of the app (white pages, 16px apart, shadow-1) on top of docx-preview's own styles.
// The gap is divided by the zoom so pages stay 16px apart on screen at any scale.
const SHADOW_CSS = `
:host { all: initial; display: block; position: relative; width: 100%; height: 100%; }
.docx-wrapper {
    display: flex; flex-direction: column; align-items: center;
    gap: calc(var(--pv-gap, 16px) / var(--pv-scale, 1));
    width: max-content; padding: 0 !important; background: transparent !important;
    transform: scale(var(--pv-scale, 1)); transform-origin: 0 0;
}
.docx-wrapper > section.docx {
    /* A document without page setup gets a Letter page with 1 inch margins (inline sizes from the file win). */
    width: 612pt; min-height: 792pt; padding: 72pt;
    margin: 0 !important; background: #fff; color: #1f2328; border-radius: 4px;
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.5), 0 4px 8px 3px rgba(0, 0, 0, 0.25) !important;
}
a[href] { color: inherit; }
`;

/** True when Word recorded where its pages ended (w:lastRenderedPageBreak) anywhere in the body. */
function hasWordPageMarks(element, depth = 0) {
    if (element?.break === 'lastRenderedPageBreak') {
        return true;
    }

    return depth < 64 && Array.isArray(element?.children)
        && element.children.some((child) => hasWordPageMarks(child, depth + 1));
}

/**
 * How many page-high slices one rendered section counts as for the indicator and ‹ ›.
 * Word's own page marks make each section one Word page: it is never split, even when docx-preview's rendering is a
 * bit taller than the paper (fallback fonts are often wider than Word's). Without marks (LibreOffice, Google Docs,
 * generators) a section is a whole Word section; it is split only when it is clearly more than one page (≥ 1.5×
 * the paper), so a page that merely overflows a little still counts as one.
 */
export function sliceCount(height, paper, wordMarks) {
    if (wordMarks || !(paper > 0) || height < paper * 1.5) {
        return 1;
    }

    return Math.ceil(height / paper - 0.05);
}

/**
 * @param {object} options
 * @param {ArrayBuffer} options.data the file's bytes
 * @param {HTMLElement} options.container the pages column; the document host is appended to it
 * @param {AbortSignal} options.signal aborts loading (closing the popup)
 */
export async function createDocxRenderer({ data, container, signal }) {
    const doc = await parseAsync(data, OPTIONS);
    const wordMarks = hasWordPageMarks(doc.documentPart?.body);
    const nodes = sanitize(await renderDocument(doc, OPTIONS));
    if (signal.aborted) {
        throw new DOMException('Aborted', 'AbortError');
    }

    const wrapper = nodes.find((node) => node.nodeType === Node.ELEMENT_NODE && node.classList.contains('docx-wrapper'));
    if (!wrapper) {
        throw new Error('docx-preview returned no pages');
    }
    // A picture docx-preview could not find in the file (a linked one, say) gets the source "null", which would
    // request /null from the app once the nodes are in the page. Embedded pictures are data: URLs.
    wrapper.querySelectorAll('img:not([src^="data:"])').forEach((img) => img.removeAttribute('src'));

    const frame = document.createElement('div');
    frame.className = 'pv-docx-frame';
    const host = document.createElement('div');
    host.className = 'pv-docx';
    frame.append(host);
    const root = host.attachShadow({ mode: 'open' });
    const base = document.createElement('style');
    base.textContent = SHADOW_CSS;
    // docx-preview's styles first, ours last so they win.
    root.append(...nodes.filter((node) => node !== wrapper), base, wrapper);
    container.append(frame);

    const sections = [...wrapper.querySelectorAll(':scope > section.docx')];
    sections.forEach((section, index) => {
        section.setAttribute('aria-label', `Page ${index + 1} of ${sections.length}`);
    });

    // Pages for the indicator and ‹ ›: a section much taller than its paper in a document saved without Word's
    // page-break marks (so docx-preview could not split it) counts as that many page-high slices (sliceCount).
    let slices = [];
    function measurePages() {
        slices = sections.flatMap((section) => {
            const paper = parseFloat(getComputedStyle(section).minHeight) || 0;
            const height = section.offsetHeight;
            const count = sliceCount(height, paper, wordMarks);

            return Array.from({ length: count }, (unused, index) => ({
                getBoundingClientRect() {
                    const rect = section.getBoundingClientRect();
                    const step = count > 1 ? rect.height * (paper / height) : rect.height;
                    const top = rect.top + index * step;

                    return { top, height: Math.min(step, rect.bottom - top), left: rect.left, width: rect.width };
                },
            }));
        });
    }

    let scale = 1;
    // Unscaled size of all pages together; a transform does not change it.
    let naturalWidth = wrapper.offsetWidth;
    let naturalHeight = wrapper.offsetHeight;

    function sizeHost() {
        host.style.setProperty('--pv-scale', String(scale));
        frame.style.width = `${Math.ceil(naturalWidth * scale)}px`;
        frame.style.height = `${Math.ceil(naturalHeight * scale)}px`;
    }

    // Late font loads or images can change the layout; keep the host in step.
    const observer = new ResizeObserver(() => {
        naturalWidth = wrapper.offsetWidth;
        naturalHeight = wrapper.offsetHeight;
        measurePages();
        sizeHost();
    });
    observer.observe(wrapper);
    measurePages();
    sizeHost();

    return {
        kind: 'docx',
        get pageCount() {
            return slices.length;
        },
        get naturalWidth() {
            return naturalWidth;
        },
        firstPageRatio: sections[0] ? sections[0].offsetHeight / Math.max(1, sections[0].offsetWidth) : Math.SQRT2,
        pageElements: () => slices,

        setScale(next) {
            scale = next;
            sizeHost();
        },

        destroy() {
            observer.disconnect();
            frame.remove();
        },
    };
}
