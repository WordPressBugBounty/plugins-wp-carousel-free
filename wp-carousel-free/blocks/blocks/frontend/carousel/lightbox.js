import { buildLightboxOptions } from '../../shared/lightbox/buildLightboxOptions';
import { buildLightboxGallery, isLightboxTrigger } from '../../shared/lightbox/lightboxItems';

/**
 * Slide the trigger's own Swiper to the slide holding it.
 *
 * @param {HTMLElement}      blockRoot `.wpcp-block`
 * @param {HTMLElement|null} trigger   Current lightbox slide's trigger.
 */
function syncSwiperToTrigger(blockRoot, trigger) {
	const slide = trigger?.closest?.('.swiper-slide');
	const swiper = slide?.closest('.swiper')?.swiper;
	if (!swiper || swiper.destroyed || !blockRoot.contains(slide)) {
		return;
	}

	if (swiper.params.loop) {
		const realIndex = Number(slide.dataset.swiperSlideIndex);
		if (Number.isInteger(realIndex) && realIndex !== swiper.realIndex) {
			swiper.slideToLoop(realIndex);
		}
		return;
	}

	const index = swiper.slides.indexOf(slide);
	if (index >= 0 && index !== swiper.activeIndex) {
		swiper.slideTo(index);
	}
}

/**
 * Block lightbox init — Fancybox scoped per `.wpcp-block` root.
 *
 * @param {HTMLElement} blockRoot `.wpcp-block`
 */
export function initBlockLightbox(blockRoot) {
	if (!blockRoot || blockRoot.dataset.wpcpLightboxInit === '1') {
		return;
	}

	const Fancybox = window.Fancybox;
	if (
		!Fancybox ||
		typeof Fancybox.show !== 'function' ||
		typeof window.wpcp_lightbox !== 'object' ||
		window.wpcp_lightbox === null ||
		typeof window.wpcp_lightbox.fancybox !== 'object'
	) {
		return;
	}

	blockRoot.dataset.wpcpLightboxInit = '1';

	// Slides are built from an allow-list rather than Fancybox.bind(), which copies every trigger data-* into the slide.
	blockRoot.addEventListener('click', (event) => {
		if (event.defaultPrevented || event.button || event.ctrlKey || event.metaKey || event.shiftKey) {
			return;
		}

		const trigger = event.target.closest?.('[data-fancybox]');
		if (!trigger || !blockRoot.contains(trigger) || !isLightboxTrigger(trigger)) {
			return;
		}

		const openedInstances = new WeakSet();
		const options = buildLightboxOptions({
			// Hash deep links would reopen a lightbox from triggers parsed by Fancybox itself.
			Hash: false,
			on: {
				// Follow lightbox navigation, as the editor preview does; skips the change fired on open.
				'Carousel.change': (fancybox) => {
					if (!openedInstances.has(fancybox)) {
						openedInstances.add(fancybox);
						return;
					}
					syncSwiperToTrigger(blockRoot, fancybox?.getSlide?.()?.triggerEl);
				},
				// Fancybox scrolls an off-screen trigger into view on close, which shifts the clipped Swiper viewport.
				destroy: () => {
					blockRoot.querySelectorAll('.swiper').forEach((swiperEl) => {
						swiperEl.scrollLeft = 0;
						swiperEl.scrollTop = 0;
					});
				},
			},
		});

		const { items, startIndex } = buildLightboxGallery(blockRoot, trigger, true === options?.Carousel?.rtl);

		event.preventDefault();
		if (!items.length) {
			return;
		}

		Fancybox.show(items, { ...options, startIndex });
	});

	// Overlay lightbox icons are click proxies (no `data-fancybox`) when the slide
	// media is already a gallery member — forward their click to that media anchor
	// so the gallery isn't duplicated (one slide per image, not per trigger).
	blockRoot.addEventListener('click', (event) => {
		const proxy = event.target.closest('.wpcp-lightbox-icon[data-wpcp-lb-proxy]');
		if (!proxy || !blockRoot.contains(proxy)) {
			return;
		}
		// Normal slides nest the icon inside `.wpcp-item-media` next to the media
		// anchor. Super Flow renders its controls in a slide-level
		// `.wpcp-premium-slide-controls` layer (a sibling of the media), so fall
		// back to the whole slide to find the media anchor — otherwise the proxy
		// resolves to nothing and the icon's href navigates to the image instead.
		const scope = proxy.closest('.wpcp-item-media') || proxy.closest('.wpcp-item');
		const mediaAnchor = scope && scope.querySelector('a[data-fancybox^="wpcp-"]');
		if (mediaAnchor) {
			event.preventDefault();
			mediaAnchor.click();
		}
	});
}
