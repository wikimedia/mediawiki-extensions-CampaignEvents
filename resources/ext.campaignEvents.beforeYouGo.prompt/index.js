'use strict';

const { createMwApp } = require( 'vue' );
const BeforeYouGoPrompt = require( './BeforeYouGoPrompt.vue' );
const {
	saveToEditLater,
	getStoredListId,
	recordDismissed
} = require( 'ext.campaignEvents.beforeYouGo' );

const NOTIFICATION_TAG = 'campaignevents-beforeyougo';

let current = null;

// The prompt closes before the save, so that the user cannot start the save two times.
async function save() {
	try {
		const listId = await saveToEditLater();
		const articleTitle = new mw.Title( mw.config.get( 'wgPageName' ) ).getPrefixedText();
		mw.notify(
			mw.message( 'campaignevents-beforeyougo-saved', articleTitle, 'Special:Saved/' + listId )
				.parseDom(),
			{ type: 'success', tag: NOTIFICATION_TAG }
		);
	} catch ( code ) {
		mw.log.warn( 'ext.campaignEvents.beforeYouGo: save failed', code );
		mw.notify(
			mw.msg( 'campaignevents-beforeyougo-failed' ),
			{ type: 'error', tag: NOTIFICATION_TAG }
		);
	}
}

function closePrompt() {
	if ( current ) {
		current.close();
	}
}

/**
 * @return {Promise<string>} Why the prompt closed: 'save' or 'dismissed' from the user, or
 *  'closed' when the code closed it
 */
function showPrompt() {
	closePrompt();
	const container = document.createElement( 'div' );
	document.body.appendChild( container );

	return new Promise( ( resolve ) => {
		const handle = {};
		const app = createMwApp( BeforeYouGoPrompt, {
			listId: getStoredListId(),
			onClose: ( reason ) => handle.close( reason )
		} );

		/**
		 * @param {string} [reason]
		 */
		handle.close = ( reason = 'closed' ) => {
			if ( current !== handle ) {
				return;
			}
			current = null;
			app.unmount();
			container.remove();
			if ( reason === 'dismissed' ) {
				recordDismissed( mw.config.get( 'wgPageName' ) );
			} else if ( reason === 'save' ) {
				save();
			}
			resolve( reason );
		};

		current = handle;
		app.mount( container );
	} );
}

module.exports = { showPrompt, closePrompt };
