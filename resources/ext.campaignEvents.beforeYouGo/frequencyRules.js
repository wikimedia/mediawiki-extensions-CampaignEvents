'use strict';

// The rules apply per browser (T445494). This is sufficient for the experiment. The key includes
// the user ID, because users who share a browser must not share the rules.
const STORAGE_KEY_PREFIX = 'campaignevents-beforeyougo-history-';
const DAY_MS = 24 * 60 * 60 * 1000;
const WEEK_MS = 7 * DAY_MS;
const ARTICLE_DISMISSAL_MS = 30 * DAY_MS;
const MAX_PROMPTS_IN_WEEK = 2;

/**
 * @typedef {Object} History
 * @property {number[]} shownAt Times of the prompts in the last 7 days
 * @property {number|null} dismissedAt Time of the last dismissal
 * @property {Object<string, number>} dismissedPages Time of the last dismissal for each page
 */

/**
 * @return {string}
 */
function getStorageKey() {
	return STORAGE_KEY_PREFIX + mw.user.getId();
}

/**
 * @param {number} now
 * @return {History}
 */
function getHistory( now ) {
	const stored = mw.storage.getObject( getStorageKey() ) || {};
	return {
		shownAt: Array.isArray( stored.shownAt ) ?
			stored.shownAt.filter( ( time ) => now - time < WEEK_MS ) :
			[],
		dismissedAt: stored.dismissedAt || null,
		dismissedPages: stored.dismissedPages || {}
	};
}

/**
 * @param {History} history
 * @param {number} now
 */
function setHistory( history, now ) {
	for ( const page in history.dismissedPages ) {
		if ( now - history.dismissedPages[ page ] >= ARTICLE_DISMISSAL_MS ) {
			delete history.dismissedPages[ page ];
		}
	}
	// No rule uses data older than 30 days.
	mw.storage.setObject( getStorageKey(), history, ARTICLE_DISMISSAL_MS / 1000 );
}

/**
 * @param {string} pageName
 * @param {number} [now]
 * @return {string|null} The first rule that blocks the prompt, or null
 */
function getBlockedReason( pageName, now = Date.now() ) {
	const history = getHistory( now );
	if ( history.shownAt.some( ( time ) => now - time < DAY_MS ) ) {
		return '24h_cap';
	}
	if ( history.shownAt.length >= MAX_PROMPTS_IN_WEEK ) {
		return '7d_cap';
	}
	if ( history.dismissedAt !== null && now - history.dismissedAt < WEEK_MS ) {
		return 'dismissed_7d';
	}
	const pageDismissedAt = history.dismissedPages[ pageName ];
	if ( pageDismissedAt !== undefined && now - pageDismissedAt < ARTICLE_DISMISSAL_MS ) {
		return 'dismissed_article_30d';
	}
	return null;
}

/**
 * @param {number} [now]
 */
function recordShown( now = Date.now() ) {
	const history = getHistory( now );
	history.shownAt.push( now );
	setHistory( history, now );
}

/**
 * Record that the user dismissed the prompt.
 *
 * @param {string} pageName The page where the prompt showed, as in wgPageName
 * @param {number} [now]
 */
function recordDismissed( pageName, now = Date.now() ) {
	const history = getHistory( now );
	history.dismissedAt = now;
	history.dismissedPages[ pageName ] = now;
	setHistory( history, now );
}

module.exports = {
	getBlockedReason,
	recordShown,
	recordDismissed
};
