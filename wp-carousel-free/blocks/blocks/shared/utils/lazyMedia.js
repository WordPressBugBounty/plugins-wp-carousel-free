/**
 * Lazy-media promotion for the Swiper carousels. Native lazy-loading measures
 * media against the page viewport, not the carousel's own clip, so the carousel
 * promotes the media it is about to show.
 */

/** Media rendered lazily: slide images, and any embed rendered the same way. */
export const LAZY_MEDIA_SELECTOR = 'img[loading="lazy"], iframe[loading="lazy"]';

/** How near the page viewport a carousel has to come before it promotes anything. */
export const LAZY_MEDIA_ROOT_MARGIN = '200px';

/**
 * Switch every lazy image/iframe inside a subtree to eager so the browser fetches it now.
 *
 * @param {HTMLElement} root Subtree to promote (a slide).
 */
export function promoteLazyMediaIn(root) {
	root.querySelectorAll(LAZY_MEDIA_SELECTOR).forEach(function (media) {
		media.setAttribute('loading', 'eager');
	});
}
