// Zoom maths for the preview, kept free of the DOM so it is easy to reason about.
// A scale of 1 is "100 %": a PDF page at its print size in CSS pixels (72 pt = 96 px).

export const ZOOM_STEPS = [0.5, 0.75, 1, 1.25, 1.5, 2, 3];
export const MIN_ZOOM = ZOOM_STEPS[0];
export const MAX_ZOOM = ZOOM_STEPS[ZOOM_STEPS.length - 1];

// A step this close to the current scale (relative) is skipped, so fit at 123 % goes to 150 %, not 125 %.
const MIN_STEP = 1.1;

/** The next step clearly above `scale`, or null at (or past) the top. */
export function zoomInStep(scale) {
    if (scale >= MAX_ZOOM - 0.001) {
        return null;
    }

    return ZOOM_STEPS.find((step) => step >= scale * MIN_STEP) ?? MAX_ZOOM;
}

/** The next step clearly below `scale`, or null at (or below) the bottom. */
export function zoomOutStep(scale) {
    if (scale <= MIN_ZOOM + 0.001) {
        return null;
    }

    return [...ZOOM_STEPS].reverse().find((step) => step <= scale / MIN_STEP) ?? MIN_ZOOM;
}

/**
 * The scale at which the widest page fills `available` CSS pixels.
 *
 * @param {number} available viewer width minus its padding (the scrollbar gutter is already outside clientWidth)
 * @param {number} naturalWidth the widest page at scale 1
 */
export function fitScale(available, naturalWidth) {
    if (!(available > 0) || !(naturalWidth > 0)) {
        return 1;
    }

    return available / naturalWidth;
}

/** Pinch zoom on phones: no smaller than fit (pages never narrower than the screen), no larger than 300 %. */
export function clampPinch(scale, fit) {
    return Math.min(Math.max(scale, fit), Math.max(MAX_ZOOM, fit));
}

/** "152%". */
export function formatZoom(scale) {
    return `${Math.round(scale * 100)}%`;
}
