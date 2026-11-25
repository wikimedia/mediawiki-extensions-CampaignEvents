'use strict';

// Save an article to the "Edit later" Collection of the user (T445412).
//
// A hidden user preference keeps the ID of the Edit later list. Reading lists are global (one set
// of lists for each central user). For this reason, the preference is saved as a global preference.
//
// Known limit: the list name comes from a message in the interface language of the user. When
// the preference is empty and a list with the name exists, the code finds that list by name. This
// works only when the interface language is the same as when the list was created.

/**
 * The hidden preference with the ID of the Edit later list. Keep this the same as
 * GetPreferencesHandler::EDIT_LATER_LIST_PREFERENCE.
 */
const EDIT_LATER_LIST_PREFERENCE = 'campaignevents-edit-later-list';

/**
 * API errors that tell that the stored list cannot be used, for example because the user
 * deleted it.
 */
const LIST_MISSING_ERRORS = [
	'readinglists-db-error-no-such-list',
	'readinglists-db-error-list-deleted',
	'readinglists-db-error-not-own-list'
];

/**
 * @return {number|null} The ID of the Edit later list from the preference, or null
 */
function getStoredListId() {
	const id = Number( mw.user.options.get( EDIT_LATER_LIST_PREFERENCE ) );
	return id > 0 ? id : null;
}

/**
 * Store the list ID in the global preference. A failure does not stop the save: the article is
 * already in the list, and the next save finds the list by name.
 *
 * @param {number} id
 * @return {Promise<void>}
 */
async function storeListId( id ) {
	try {
		const response = await new mw.Api().saveOption(
			EDIT_LATER_LIST_PREFERENCE, String( id ), { global: 'create' }
		);
		// The API gives a warning, not an error, when it does not accept the value.
		if ( response && response.warnings ) {
			mw.log.warn( 'ext.campaignEvents.beforeYouGo: preference not stored', response.warnings );
			return;
		}
		mw.user.options.set( EDIT_LATER_LIST_PREFERENCE, String( id ) );
	} catch ( code ) {
		mw.log.warn( 'ext.campaignEvents.beforeYouGo: preference not stored', code );
	}
}

/**
 * Create the Edit later list. When the user already has a list with the same name, use that
 * list. This occurs, for example, when the preference is not stored on this wiki.
 *
 * @param {Object} rlApi The ext.readingLists.api module
 * @param {boolean} [setupDone]
 * @return {Promise<number>} The ID of the list
 */
async function createEditLaterList( rlApi, setupDone = false ) {
	const listName = mw.msg( 'campaignevents-beforeyougo-edit-later-name' );
	try {
		const response = await rlApi.createList( listName );
		// The API gives this ID as a string.
		return Number( response.create.id );
	} catch ( code ) {
		if ( code === 'readinglists-db-error-not-set-up' && !setupDone ) {
			// The user did not use reading lists before. The setup creates the default list.
			await rlApi.setup();
			return createEditLaterList( rlApi, true );
		}
		if ( code !== 'readinglists-db-error-duplicate-list' ) {
			throw code;
		}
		const userLists = await rlApi.getListsAll( { skipCache: true } );
		const existingList = userLists.find( ( list ) => list.name === listName );
		if ( !existingList ) {
			throw code;
		}
		return existingList.id;
	}
}

/**
 * Show the saved state on the bookmark buttons of the page, without a reload.
 */
function updateBookmarks() {
	// The bookmark button listens only to the deprecated 'edit' hook. It uses only the first
	// parameter. The event source is for instrumentation, so this call does not give it.
	mw.hook( 'readingLists.bookmark.edit' ).fire( true );
	// TODO: Decide if this flow fires the 'change' hook in the instrumentation task of the
	// "Before you go" prompt (T441905). At the moment, only instrumentation listens to this hook.
	// The Reader Experience baseline instrument (WikimediaEvents readingListBaseline.js) records
	// each 'change' as a save, with the event source as its source. Agree this with Reader
	// Experience before you fire the hook here.
	// mw.hook( 'readingLists.bookmark.change' ).fire( true, 'beforeyougo' );
}

/**
 * Save the current page to the Edit later list of the current user.
 *
 * The createentry command is idempotent: an article that is already in the list counts as
 * success. The function saves only the current page, because the bookmark hook does not tell
 * which page changed.
 *
 * @return {Promise<number>} The ID of the list that received the article (the destination, for
 *  the instrumentation). When the save fails, the promise is rejected, usually with the API error
 *  code. It can also be rejected with an Error, for example when a module does not load.
 */
async function saveToEditLater() {
	const title = mw.config.get( 'wgPageName' );
	await mw.loader.using( 'ext.readingLists.api' );
	const rlApi = require( 'ext.readingLists.api' );

	const storedListId = getStoredListId();
	let listId = storedListId !== null ? storedListId : await createEditLaterList( rlApi );

	try {
		await rlApi.createEntry( listId, title );
	} catch ( code ) {
		if ( storedListId === null || !LIST_MISSING_ERRORS.includes( code ) ) {
			throw code;
		}
		// The preference has a list ID, but the API cannot add the article to that list.
		// For example, the user deleted the list, or the preference has an incorrect value.
		// Create the list again (or find a list with the same name) and add the article to it.
		listId = await createEditLaterList( rlApi );
		await rlApi.createEntry( listId, title );
	}

	// Store the ID only after the article is in the list.
	if ( listId !== storedListId ) {
		await storeListId( listId );
	}

	updateBookmarks();
	return listId;
}

module.exports = {
	getStoredListId,
	saveToEditLater
};
