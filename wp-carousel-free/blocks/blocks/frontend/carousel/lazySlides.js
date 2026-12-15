/**
 * Start loading the slides next to the visible ones before the visitor moves to them.
 *
 * Swiper moves its slides with a transform inside an `overflow` clip, and native
 * lazy-loading measures an image against the page viewport, not that clip. How
 * far past the clip a browser fetches is its own guess (Chromium reaches about
 * one screen width; other engines less), so on a slower connection the slides a
 * click away arrive blank. An observer rooted on each clip and widened by the
 * clip's own size on every side sees exactly the slides one move away, whatever
 * the layout, and promotes their media to eager. A slide promoted once stays
 * promoted, so the observer lets go of it.
 *
 * The watch starts only once the block nears the page viewport: rooted on the
 * clip alone, it would load the slides of a carousel far below the fold.
 */

import { LAZY_MEDIA_ROOT_MARGIN, LAZY_MEDIA_SELECTOR, promoteLazyMediaIn } from '../../shared/utils/lazyMedia';

/** One clip width/height beyond the clip on every side: the slides a single move away. */
export const NEARBY_SLIDE_MARGIN = '100%';

/**
 * Slides of one Swiper clip that still hold lazy media. A clip's own slides only:
 * a thumbnails rail inside the block is watched as its own clip.
 *
 * @param {HTMLElement} clip `.swiper` element.
 * @return {HTMLElement[]} Slides to watch.
 */
function lazySlidesOf(clip) {
	return Array.from(clip.querySelectorAll('.swiper-slide')).filter(function (slide) {
		return slide.closest('.swiper') === clip && null !== slide.querySelector(LAZY_MEDIA_SELECTOR);
	});
}

/**
 * Promote each slide's media as it comes within one move of the clip.
 *
 * @param {HTMLElement}   clip   `.swiper` element.
 * @param {HTMLElement[]} slides Slides holding lazy media.
 */
function watchNearbySlides(clip, slides) {
	let remaining = slides.length;
	const slideObserver = new IntersectionObserver(
		function (entries) {
			entries.forEach(function (entry) {
				if (!entry.isIntersecting) {
					return;
				}
				promoteLazyMediaIn(entry.target);
				slideObserver.unobserve(entry.target);
				remaining -= 1;
			});
			if (remaining <= 0) {
				slideObserver.disconnect();
			}
		},
		{ root: clip, rootMargin: NEARBY_SLIDE_MARGIN }
	);
	slides.forEach(function (slide) {
		slideObserver.observe(slide);
	});
}

/**
 * Preload the slides around the visible ones in every Swiper clip of a block.
 * No-op when lazy-loading is off (the server renders `loading="eager"`).
 *
 * @param {HTMLElement} blockRoot `.wpcp-block`.
 */
export function bindLazySlidePreload(blockRoot) {
	if (!blockRoot || '1' === blockRoot.dataset.wpcpLazySlidesBound) {
		return;
	}
	const clips = Array.from(blockRoot.querySelectorAll('.swiper'))
		.map(function (clip) {
			return { clip, slides: lazySlidesOf(clip) };
		})
		.filter(function (entry) {
			return entry.slides.length > 0;
		});
	if (0 === clips.length) {
		return;
	}
	blockRoot.dataset.wpcpLazySlidesBound = '1';

	if (typeof IntersectionObserver === 'undefined') {
		clips.forEach(function (entry) {
			entry.slides.forEach(promoteLazyMediaIn);
		});
		return;
	}

	const viewportObserver = new IntersectionObserver(
		function (entries) {
			if (
				!entries.some(function (entry) {
					return entry.isIntersecting;
				})
			) {
				return;
			}
			viewportObserver.disconnect();
			clips.forEach(function (entry) {
				watchNearbySlides(entry.clip, entry.slides);
			});
		},
		{ rootMargin: LAZY_MEDIA_ROOT_MARGIN }
	);
	viewportObserver.observe(blockRoot);
}
