/**
 * Dashboard card: "Carousel Placements" — every place showing a WP Carousel
 * block, shortcode or saved template, plus those placed nowhere yet. The report
 * is stored server-side (Placements::report()) and kept current as posts are
 * saved; a first visit or Sync scans the whole site, one batch per request.
 */

import { __, sprintf } from '@wordpress/i18n';
import { useCallback, useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { toastErrorMsg } from '../../functions';
import {
	PAGE_SIZE,
	filterRows,
	formatDate,
	formatRelativeTime,
	sourceFilters,
	sourceLabel,
	splitLayouts,
} from './usageHelpers';
import './placements.scss';

const wpcpf = typeof window !== 'undefined' ? window.wpcpfDashboard : null;

const ExternalIcon = () => (
	<svg
		viewBox="0 0 24 24"
		width="12"
		height="12"
		fill="none"
		stroke="currentColor"
		strokeWidth="2"
		strokeLinecap="round"
		strokeLinejoin="round"
		aria-hidden="true"
		focusable="false"
	>
		<path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6" />
		<path d="M15 3h6v6" />
		<path d="M10 14L21 3" />
	</svg>
);

const SyncIcon = () => (
	<svg
		viewBox="0 0 24 24"
		width="16"
		height="16"
		fill="none"
		stroke="currentColor"
		strokeWidth="2"
		strokeLinecap="round"
		strokeLinejoin="round"
		aria-hidden="true"
		focusable="false"
	>
		<path d="M21 12a9 9 0 0 1-15.5 6.2L3 16" />
		<path d="M3 12a9 9 0 0 1 15.5-6.2L21 8" />
		<path d="M21 3v5h-5" />
		<path d="M3 21v-5h5" />
	</svg>
);

/**
 * Empty-state artwork: a browser window with three dashed slides.
 *
 * @return {JSX.Element} Artwork.
 */
const EmptyArtwork = () => (
	<svg
		className="wpcpf-placements__empty-art"
		viewBox="0 0 200 114"
		width="150"
		height="86"
		fill="none"
		aria-hidden="true"
		focusable="false"
	>
		<rect x="22" y="14" width="156" height="96" rx="10" fill="#fff" stroke="#dcdcde" />
		<path d="M22 24a10 10 0 0 1 10-10h136a10 10 0 0 1 10 10v8H22z" fill="#f6f7f7" />
		<line x1="22" y1="32" x2="178" y2="32" stroke="#dcdcde" />
		<circle cx="33" cy="23" r="2.5" fill="#dcdcde" />
		<circle cx="41" cy="23" r="2.5" fill="#dcdcde" />
		<circle cx="49" cy="23" r="2.5" fill="#dcdcde" />
		<rect x="34" y="52" width="38" height="5" rx="2.5" fill="#f2f3f4" />
		<rect
			x="44"
			y="66"
			width="30"
			height="24"
			rx="5"
			fill="#f3fbfb"
			stroke="#a9dde1"
			strokeDasharray="3 3"
		/>
		<rect
			x="85"
			y="66"
			width="30"
			height="24"
			rx="5"
			fill="#f3fbfb"
			stroke="#a9dde1"
			strokeDasharray="3 3"
		/>
		<rect
			x="126"
			y="66"
			width="30"
			height="24"
			rx="5"
			fill="#f3fbfb"
			stroke="#a9dde1"
			strokeDasharray="3 3"
		/>
		<path
			d="M36 74l-4 4 4 4"
			stroke="#c3c4c7"
			strokeWidth="1.6"
			strokeLinecap="round"
			strokeLinejoin="round"
		/>
		<path
			d="M164 74l4 4-4 4"
			stroke="#c3c4c7"
			strokeWidth="1.6"
			strokeLinecap="round"
			strokeLinejoin="round"
		/>
		<circle cx="92" cy="98" r="2" fill="#19949e" />
		<circle cx="100" cy="98" r="2" fill="#dcdcde" />
		<circle cx="108" cy="98" r="2" fill="#dcdcde" />
		<circle cx="168" cy="18" r="15" fill="#19949e" />
		<path d="M168 11v14M161 18h14" stroke="#fff" strokeWidth="2.4" strokeLinecap="round" />
	</svg>
);

/**
 * One request to the placements endpoint.
 *
 * @param {Object} [fields] Extra form fields: none for the stored report,
 *                          `{ scan: 'start' }` or `{ scan: 'next', token }` for a scan.
 * @return {Promise<Object>} The response's data.
 */
const requestPlacements = async (fields = {}) => {
	if (!wpcpf?.ajaxUrl || !wpcpf?.nonce) {
		throw new Error(__('The placements could not be loaded.', 'wp-carousel-free'));
	}

	const form = new FormData();
	form.append('action', 'wpcpf_placements');
	form.append('nonce', wpcpf.nonce);
	Object.entries(fields).forEach(([name, value]) => form.append(name, value));

	const response = await fetch(wpcpf.ajaxUrl, {
		method: 'POST',
		body: form,
		credentials: 'same-origin',
	});
	const json = await response.json();

	if (!json?.success) {
		const failure = new Error(json?.data?.message || '');
		// 409: the scan was replaced by another, or finished in another tab.
		failure.scanGone = 409 === response.status;
		throw failure;
	}

	return json.data;
};

/**
 * Scan the whole site, one batch per request, reporting progress after each.
 *
 * When another tab finishes the scan first, or replaces it, the report it
 * stored is the answer.
 *
 * @param {Function} onProgress  Called with `{ scanned, total }` after each batch.
 * @param {Function} isCancelled Whether to stop (the card went away).
 * @param {boolean}  resume      Join a scan already running instead of starting over.
 * @return {Promise<Object|null>} The new report, or null when cancelled.
 */
const scanSite = async (onProgress, isCancelled, resume) => {
	let progress = await requestPlacements({ scan: 'start', resume: resume ? '1' : '' });
	onProgress(progress);

	while (!progress.done) {
		if (isCancelled()) {
			return null;
		}
		try {
			progress = await requestPlacements({ scan: 'next', token: progress.token });
		} catch (stepError) {
			const stored = stepError.scanGone ? (await requestPlacements()).report : null;
			if (!stored) {
				throw stepError;
			}
			return stored;
		}
		onProgress(progress);
	}

	return progress.report;
};

/**
 * "Scanned 1,200 of 2,106" while a scan runs.
 *
 * @param {Object} progress Scan progress: scanned, total.
 * @return {string} Label.
 */
const progressLabel = (progress) =>
	sprintf(
		/* translators: 1: items scanned so far, 2: items to scan */
		__('Scanned %1$s of %2$s', 'wp-carousel-free'),
		Number(progress.scanned).toLocaleString(),
		Number(progress.total).toLocaleString()
	);

/**
 * The "Last synced …" label, kept current by its own timer so the table does
 * not re-render every tick.
 *
 * @param {number} timestamp Unix seconds of the last scan.
 * @return {string} Label.
 */
function useRelativeTime(timestamp) {
	const [label, setLabel] = useState(() => formatRelativeTime(timestamp));

	useEffect(() => {
		setLabel(formatRelativeTime(timestamp));

		if (!timestamp) {
			return undefined;
		}

		const timer = setInterval(() => setLabel(formatRelativeTime(timestamp)), 30000);

		return () => clearInterval(timer);
	}, [timestamp]);

	return label;
}

/**
 * Sync button: scans the site again. Its tooltip says when the report was
 * last built, or how far a running scan has got.
 *
 * @param {Object}      props
 * @param {boolean}     props.syncing   A scan is running.
 * @param {Object|null} props.progress  Running scan's progress: scanned, total.
 * @param {number}      props.scannedAt Unix seconds of the last scan.
 * @param {Function}    props.onSync    Start a scan.
 * @return {JSX.Element} Button with tooltip.
 */
function SyncButton({ syncing, progress, scannedAt, onSync }) {
	const ago = useRelativeTime(scannedAt);
	const title = syncing
		? __('Scanning your site…', 'wp-carousel-free')
		: __('Sync placements', 'wp-carousel-free');
	const scanningDetail = progress
		? progressLabel(progress)
		: __('Looking for blocks & shortcodes', 'wp-carousel-free');
	const detail = syncing
		? scanningDetail
		: sprintf(
				/* translators: %s: when the placements were last scanned, e.g. "2 minutes ago" or "just now" */
				__('Last synced %s', 'wp-carousel-free'),
				ago
		  );

	return (
		<span className="wpcpf-placements__tip-wrap">
			<button
				type="button"
				className={`wpcpf-placements__sync${syncing ? ' is-syncing' : ''}`}
				onClick={onSync}
				disabled={syncing}
				aria-label={title}
				aria-describedby="wpcpf-placements-sync-tip"
			>
				<SyncIcon />
			</button>
			<span className="wpcpf-placements__tip" id="wpcpf-placements-sync-tip" role="tooltip">
				{title}
				{(syncing || !!scannedAt) && <span className="wpcpf-placements__tip-sub">{detail}</span>}
			</span>
		</span>
	);
}

/**
 * "Used on" cell: where the placement is, with Edit / View on hover.
 *
 * @param {Object} props
 * @param {Object} props.row Report row.
 * @return {JSX.Element} Cell.
 */
function UsedOn({ row }) {
	const { location } = row;

	if (!location) {
		return (
			<div className="wpcpf-placements__where">
				<div className="wpcpf-placements__unused">{__('Not used yet', 'wp-carousel-free')}</div>
				<div className="wpcpf-placements__sub">
					<span
						className={`wpcpf-placements__meta wpcpf-placements__meta--unused${
							row.editUrl ? ' has-actions' : ''
						}`}
					>
						{__('Add it to a page or post', 'wp-carousel-free')}
					</span>
					{row.editUrl && (
						<span className="wpcpf-placements__actions">
							<a href={row.editUrl} className="wpcpf-placements__action">
								{__('Edit', 'wp-carousel-free')}
							</a>
						</span>
					)}
				</div>
			</div>
		);
	}

	const hasActions = location.editUrl || location.viewUrl;

	return (
		<div className="wpcpf-placements__where">
			<div className="wpcpf-placements__title-line">
				{location.editUrl ? (
					<a href={location.editUrl} className="wpcpf-placements__title">
						{location.title}
					</a>
				) : (
					<span className="wpcpf-placements__title">{location.title}</span>
				)}
				{location.statusLabel && (
					<span className="wpcpf-placements__status">{location.statusLabel}</span>
				)}
			</div>
			<div className="wpcpf-placements__sub">
				<span className={`wpcpf-placements__meta${hasActions ? ' has-actions' : ''}`}>
					{location.type}
				</span>
				{hasActions && (
					<span className="wpcpf-placements__actions">
						{location.editUrl && (
							<a href={location.editUrl} className="wpcpf-placements__action">
								{__('Edit', 'wp-carousel-free')}
							</a>
						)}
						{location.editUrl && location.viewUrl && (
							<span className="wpcpf-placements__sep" aria-hidden="true">
								|
							</span>
						)}
						{location.viewUrl && (
							<a
								href={location.viewUrl}
								className="wpcpf-placements__action"
								target="_blank"
								rel="noreferrer"
							>
								{__('View', 'wp-carousel-free')}
								<ExternalIcon />
							</a>
						)}
					</span>
				)}
			</div>
		</div>
	);
}

/**
 * "Type & Layouts" cell: the source, then its layouts, the tail folded into a
 * "+N" chip whose tooltip names the rest.
 *
 * @param {Object} props
 * @param {Object} props.row Report row.
 * @return {JSX.Element} Cell.
 */
function TypeAndLayouts({ row }) {
	const { shown, rest } = splitLayouts(row.layouts);
	const names = (row.names || []).filter(Boolean).join(', ');

	return (
		<div className="wpcpf-placements__layouts" title={names || undefined}>
			<span className={`wpcpf-placements__type wpcpf-placements__type--${row.source}`}>
				{sprintf(
					/* translators: %s: "Block", "Shortcode" or "Saved Template" */
					__('%s:', 'wp-carousel-free'),
					sourceLabel(row.source)
				)}
			</span>{' '}
			{shown.join(', ')}
			{rest.length > 0 && (
				<>
					{' '}
					<span className="wpcpf-placements__tip-wrap wpcpf-placements__more-wrap">
						<span className="wpcpf-placements__more" tabIndex={0}>
							{sprintf(
								/* translators: %d: number of hidden layouts */
								__('+%d', 'wp-carousel-free'),
								rest.length
							)}
						</span>
						<span className="wpcpf-placements__tip" role="tooltip">
							{rest.join(', ')}
						</span>
					</span>
				</>
			)}
		</div>
	);
}

/**
 * The card.
 *
 * @param {Object}   props
 * @param {string}   props.createUrl  Where "Add to a Page" goes, for the empty state.
 * @param {Function} [props.onReport] Called with each report loaded or synced.
 * @return {JSX.Element} Card.
 */
export default function Placements({ createUrl = '', onReport }) {
	const [report, setReport] = useState(null);
	const [loading, setLoading] = useState(true);
	const [error, setError] = useState('');
	const [source, setSource] = useState('all');
	const [query, setQuery] = useState('');
	const [limit, setLimit] = useState(PAGE_SIZE);
	const [syncing, setSyncing] = useState(false);
	const [progress, setProgress] = useState(null);

	// A scan stops between batches once the card is gone.
	const mountedRef = useRef(true);
	useEffect(
		() => () => {
			mountedRef.current = false;
		},
		[]
	);

	// Run a full scan and show its report. The progress shows in the Sync
	// tooltip, the foot of the table, or the loading state on a first visit.
	const runScan = useCallback(async (resume = false) => {
		setSyncing(true);
		setProgress(null);

		try {
			const scanned = await scanSite(
				(next) => mountedRef.current && setProgress(next),
				() => !mountedRef.current,
				resume
			);
			if (scanned && mountedRef.current) {
				setReport(scanned);
			}
		} finally {
			if (mountedRef.current) {
				setSyncing(false);
				setProgress(null);
			}
		}
	}, []);

	// Every visit shows the stored report, which saves keep current; only a
	// site never scanned (the very first visit) is scanned here.
	const load = useCallback(async () => {
		setLoading(true);
		setError('');

		try {
			const { report: stored } = await requestPlacements();
			if (stored) {
				setReport(stored);
			} else {
				// A first visit joins a scan another admin already started.
				await runScan(true);
			}
		} catch (loadError) {
			setError(loadError?.message || __('The placements could not be loaded.', 'wp-carousel-free'));
		} finally {
			setLoading(false);
		}
	}, [runScan]);

	useEffect(() => {
		load();
	}, [load]);

	// Sync: a fresh scan. The table stays up while it runs; a failed scan keeps
	// it and says so in a toast.
	const sync = useCallback(async () => {
		try {
			await runScan();
		} catch (syncError) {
			toastErrorMsg(
				syncError?.message || __('The placements could not be synced.', 'wp-carousel-free')
			);
		}
	}, [runScan]);

	// A ref, so an inline callback from the parent does not refire the effect.
	const onReportRef = useRef(onReport);
	onReportRef.current = onReport;

	useEffect(() => {
		if (report) {
			onReportRef.current?.(report);
		}
	}, [report]);

	const allRows = useMemo(() => (Array.isArray(report?.rows) ? report.rows : []), [report]);
	const filters = useMemo(() => sourceFilters(allRows), [allRows]);
	// A tab no longer offered (one type left after a sync) falls back to All.
	const activeSource = filters.some((filter) => filter.key === source) ? source : 'all';
	const rows = useMemo(
		() => filterRows(allRows, { source: activeSource, query }),
		[allRows, activeSource, query]
	);
	const visibleRows = rows.slice(0, limit);
	const isEmpty = !!report && !error && 0 === allRows.length;
	const isFilled = !!report && !error && allRows.length > 0;

	const pickSource = (key) => {
		setSource(key);
		setLimit(PAGE_SIZE);
	};

	return (
		<section className="wpcpf-placements" aria-busy={loading || syncing}>
			<div className="wpcpf-placements__head">
				<div>
					<h2 className="wpcpf-placements__heading">{__('Carousel Showcase', 'wp-carousel-free')}</h2>
					<p className="wpcpf-placements__intro">
						{__('Track every block, shortcode, and saved template across your site.', 'wp-carousel-free')}
					</p>
				</div>

				{isEmpty && (
					<div className="wpcpf-placements__tools">
						<SyncButton
							syncing={syncing}
							progress={progress}
							scannedAt={report.scannedAt}
							onSync={sync}
						/>
					</div>
				)}

				{isFilled && (
					<div className="wpcpf-placements__tools">
						{filters.length > 0 && (
							<div
								className="wpcpf-placements__filters"
								role="group"
								aria-label={__('Filter by type', 'wp-carousel-free')}
							>
								{filters.map((filter) => (
									<button
										key={filter.key}
										type="button"
										className={`wpcpf-placements__filter${activeSource === filter.key ? ' is-active' : ''}`}
										aria-pressed={activeSource === filter.key}
										onClick={() => pickSource(filter.key)}
									>
										{filter.label}
									</button>
								))}
							</div>
						)}
						<SyncButton
							syncing={syncing}
							progress={progress}
							scannedAt={report.scannedAt}
							onSync={sync}
						/>
						<label className="wpcpf-placements__search" htmlFor="wpcpf-placements-search">
							<span className="dashicons dashicons-search" aria-hidden="true" />
							<input
								id="wpcpf-placements-search"
								type="search"
								value={query}
								onChange={(event) => {
									setQuery(event.target.value);
									setLimit(PAGE_SIZE);
								}}
								placeholder={__('Search', 'wp-carousel-free')}
								aria-label={__('Search placements', 'wp-carousel-free')}
							/>
						</label>
					</div>
				)}
			</div>

			{error && (
				<div className="wpcpf-placements__state" role="alert">
					<p>{error}</p>
					<button type="button" className="wpcpf-placements__load-more" onClick={load}>
						{__('Try again', 'wp-carousel-free')}
					</button>
				</div>
			)}

			{!error && !report && (
				<div className="wpcpf-placements__skeleton">
					{[0, 1, 2].map((i) => (
						<span key={i} className="wpcpf-placements__skeleton-row" aria-hidden="true" />
					))}
					{progress && (
						<p className="wpcpf-placements__progress" role="status">
							{progressLabel(progress)}
						</p>
					)}
				</div>
			)}

			{isFilled && (
				<>
					<div className="wpcpf-placements__table" role="table">
						<div className="wpcpf-placements__row wpcpf-placements__row--head" role="row">
							<span role="columnheader">{__('Used on', 'wp-carousel-free')}</span>
							<span role="columnheader">{__('Type & Layouts', 'wp-carousel-free')}</span>
							<span role="columnheader">{__('Last updated', 'wp-carousel-free')}</span>
						</div>

						{visibleRows.map((row) => (
							<div key={row.key} className="wpcpf-placements__row" role="row">
								<div role="cell" className="wpcpf-placements__cell">
									<UsedOn row={row} />
								</div>
								<div role="cell" className="wpcpf-placements__cell">
									<TypeAndLayouts row={row} />
								</div>
								<div role="cell" className="wpcpf-placements__cell wpcpf-placements__date">
									{formatDate(row.modified)}
								</div>
							</div>
						))}

						{0 === rows.length && (
							<div className="wpcpf-placements__no-match">
								{__('Nothing matches your filter.', 'wp-carousel-free')}
							</div>
						)}
					</div>

					<div className="wpcpf-placements__foot">
						{rows.length > limit && (
							<button
								type="button"
								className="wpcpf-placements__load-more"
								onClick={() => setLimit((current) => current + PAGE_SIZE)}
							>
								{__('Load more', 'wp-carousel-free')}
								<span className="dashicons dashicons-arrow-down-alt2" aria-hidden="true" />
							</button>
						)}
						<span>
							{sprintf(
								/* translators: 1: rows shown, 2: rows matching */
								__('Showing %1$d of %2$d', 'wp-carousel-free'),
								visibleRows.length,
								rows.length
							)}
							{progress && (
								<span className="wpcpf-placements__progress" role="status">
									{' · '}
									{progressLabel(progress)}
								</span>
							)}
						</span>
					</div>
				</>
			)}

			{isEmpty && (
				<div className="wpcpf-placements__empty">
					<EmptyArtwork />
					<h3 className="wpcpf-placements__empty-title">{__('No Carousels Yet', 'wp-carousel-free')}</h3>
					<p className="wpcpf-placements__empty-text">
						{__(
							'Add a block, shortcode, or saved template to any page or post, and it will show up here.',
							'wp-carousel-free'
						)}
					</p>
					{createUrl && (
						<a className="wpcpf-placements__empty-link" href={createUrl}>
							{__('Add to a Page', 'wp-carousel-free')}
							<span className="dashicons dashicons-plus-alt2" aria-hidden="true" />
						</a>
					)}
				</div>
			)}
		</section>
	);
}
