/**
 * Build Fancybox slides from block lightbox triggers through an allow-list.
 *
 * Fancybox's own trigger parsing copies every `data-*` of the trigger into the
 * slide (`data-html`, `data-type="ajax"`, `data-src="#id"`, …), and post content
 * can carry forged triggers, so only the fields the block renderers emit are read.
 */

import { sanitizeItemCaption, sanitizeItemPlainText } from '../utils/sanitizeItemText';

export const LIGHTBOX_GROUP_PREFIX = 'wpcp-';

// The only types the block renderers emit; every other Fancybox type renders HTML or templates.
const ALLOWED_TYPES = new Set(['image', 'iframe']);

const ALLOWED_URL_PROTOCOLS = new Set(['http:', 'https:']);

// URL parsing leaves these unencoded in a host, and Fancybox interpolates `src` into HTML templates.
const URL_UNSAFE_CHARACTERS = /["<>`\\\s]/;

const CSS_SIZE_PATTERN = /^(?:\d+(?:\.\d+)?(?:px|%|vw|vh|em|rem)?|calc\(\s*\d+(?:\.\d+)?(?:px|%|vw|vh|em|rem)\s*[-+]\s*\d+(?:\.\d+)?(?:px|%|vw|vh|em|rem)\s*\))$/;

/**
 * Escape a value Fancybox interpolates into an HTML template.
 *
 * @param {string} value Raw value.
 * @return {string} Attribute-safe value.
 */
export function escapeLightboxAttr(value) {
	return String(value)
		.replace(/&/g, '&amp;')
		.replace(/"/g, '&quot;')
		.replace(/'/g, '&#39;')
		.replace(/</g, '&lt;')
		.replace(/>/g, '&gt;');
}

/**
 * Resolve a URL to an absolute http(s) URL, or '' when it is anything else.
 *
 * @param {string|null|undefined} value Raw URL.
 * @return {string} Absolute URL or ''.
 */
export function resolveLightboxUrl(value) {
	if (!value || 'string' !== typeof value) {
		return '';
	}

	/* eslint-disable-next-line no-control-regex */
	const trimmed = value.trim().replace(/[\u0000-\u001F\u007F]/g, '');
	if ('' === trimmed || '#' === trimmed.charAt(0) || URL_UNSAFE_CHARACTERS.test(trimmed)) {
		return '';
	}

	let url;
	try {
		url = new URL(trimmed, window.location.href);
	} catch (error) {
		return '';
	}

	if (!ALLOWED_URL_PROTOCOLS.has(url.protocol) || URL_UNSAFE_CHARACTERS.test(url.href)) {
		return '';
	}

	return url.href;
}

/**
 * Whether a URL is this site's admin or login screen, which must never be framed.
 *
 * @param {string} href Absolute URL.
 * @return {boolean} True for a same-origin wp-admin or wp-login.php URL.
 */
function isAdminScreenUrl(href) {
	const url = new URL(href);
	if (url.origin !== window.location.origin) {
		return false;
	}
	let path;
	try {
		path = decodeURIComponent(url.pathname).toLowerCase();
	} catch (error) {
		return true;
	}
	return path.includes('/wp-admin') || path.includes('wp-login.php');
}

/**
 * Keep a CSS length only when it is a plain size or a simple calc().
 *
 * @param {string|undefined} value Raw size.
 * @return {string|undefined} Size, or undefined when rejected.
 */
function sanitizeCssSize(value) {
	if ('string' !== typeof value) {
		return undefined;
	}
	const trimmed = value.trim();
	return trimmed.length <= 64 && CSS_SIZE_PATTERN.test(trimmed) ? trimmed : undefined;
}

/**
 * Whether an element is a block lightbox trigger.
 *
 * @param {Element} element Candidate.
 * @return {boolean} True for `[data-fancybox^="wpcp-"]`.
 */
export function isLightboxTrigger(element) {
	const group = element?.getAttribute?.('data-fancybox');
	return 'string' === typeof group && group.startsWith(LIGHTBOX_GROUP_PREFIX) && group.length > LIGHTBOX_GROUP_PREFIX.length;
}

/**
 * Every trigger in the root that shares the given trigger's group, in DOM order.
 *
 * @param {HTMLElement} blockRoot `.wpcp-block`.
 * @param {Element}     trigger   Clicked trigger.
 * @return {Element[]} Group members.
 */
export function collectGroupTriggers(blockRoot, trigger) {
	const group = trigger.getAttribute('data-fancybox');
	return Array.from(blockRoot.querySelectorAll('[data-fancybox]')).filter(
		(node) => node.getAttribute('data-fancybox') === group
	);
}

/**
 * Turn one trigger into a Fancybox slide, or null when it has no usable source.
 *
 * @param {Element} trigger Lightbox trigger.
 * @return {Object|null} Slide.
 */
export function buildLightboxItem(trigger) {
	const src = resolveLightboxUrl(trigger.getAttribute('data-src') || trigger.getAttribute('href'));
	if (!src) {
		return null;
	}

	const type = trigger.getAttribute('data-type') || 'image';
	if (!ALLOWED_TYPES.has(type) || ('iframe' === type && isAdminScreenUrl(src))) {
		return null;
	}

	const item = { src, type, triggerEl: trigger };

	// Fancybox strips `{{…}}` from the caption before innerHTML, so braces are encoded to keep the sanitized markup intact.
	const caption = sanitizeItemCaption(trigger.getAttribute('data-caption') || '')
		.replace(/\{/g, '&#123;')
		.replace(/\}/g, '&#125;');
	if (caption) {
		item.caption = caption;
	}

	const thumbImage = trigger.querySelector('img:not([aria-hidden])');
	if (thumbImage) {
		item.thumbEl = thumbImage;
		const thumbSrc = resolveLightboxUrl(thumbImage.getAttribute('src'));
		if (thumbSrc) {
			item.thumbSrc = escapeLightboxAttr(thumbSrc);
		}
		const alt = sanitizeItemPlainText(thumbImage.getAttribute('alt') || '');
		if (alt) {
			item.alt = alt;
		}
	}

	const width = sanitizeCssSize(trigger.getAttribute('data-width'));
	const height = sanitizeCssSize(trigger.getAttribute('data-height'));
	if (width) {
		item.width = width;
	}
	if (height) {
		item.height = height;
	}
	if ('true' === trigger.getAttribute('data-autoplay')) {
		item.autoplay = true;
	}

	return item;
}

/**
 * Build slides for a list of triggers, opening at the clicked one.
 *
 * @param {Element[]} triggers Gallery triggers in order.
 * @param {Element}   current  Trigger to open at.
 * @return {{items: Object[], startIndex: number}} Slides; empty when `current` is unusable.
 */
export function buildLightboxItems(triggers, current) {
	const items = [];
	let startIndex = -1;

	triggers.forEach((node) => {
		const item = buildLightboxItem(node);
		if (!item) {
			return;
		}
		if (node === current) {
			startIndex = items.length;
		}
		items.push(item);
	});

	return -1 === startIndex ? { items: [], startIndex: 0 } : { items, startIndex };
}

/**
 * Build the slides for a click and the index to open at.
 *
 * @param {HTMLElement} blockRoot `.wpcp-block`.
 * @param {Element}     trigger   Clicked trigger.
 * @param {boolean}     rtl       Whether the lightbox carousel runs right-to-left.
 * @return {{items: Object[], startIndex: number}} Slides; empty when the trigger is unusable.
 */
export function buildLightboxGallery(blockRoot, trigger, rtl = false) {
	const { items, startIndex } = buildLightboxItems(collectGroupTriggers(blockRoot, trigger), trigger);

	if (rtl && items.length) {
		return { items: items.reverse(), startIndex: items.length - 1 - startIndex };
	}

	return { items, startIndex };
}
