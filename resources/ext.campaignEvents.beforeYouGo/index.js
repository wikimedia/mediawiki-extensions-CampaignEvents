/* global ve */
'use strict';

const { getBlockedReason, recordShown, recordDismissed } = require( './frequencyRules.js' );

// Most people who leave in less time than this opened the editor by accident (T441905).
const MIN_MS_IN_EDITOR = 3000;
// Gives the user time to open the editor again before the prompt shows.
const PROMPT_DELAY_MS = 1000;
// Only one dialog shows at a time: Codex dialogs, OOUI modal windows, MobileFrontend overlays.
const OTHER_DIALOG_SELECTOR = '[aria-modal="true"], .oo-ui-windowManager-modal-active, .overlay-enabled';
const ELIGIBLE_EXIT_HOOK = 'campaignEvents.beforeYouGo.eligibleExit';
// A different module, so that only eligible exits load Vue and Codex.
const PROMPT_MODULE = 'ext.campaignEvents.beforeYouGo.prompt';

/** @type {{openedAt: number, changed: boolean, usedSourceMode: boolean}|null} */
let session = null;
let promptTimeout = null;

function isEditorOpen() {
	const classes = document.documentElement.classList;
	// ve-activated is added before ve-activating, so this also finds an editor that loads now.
	return session !== null ||
		[ 've-activated', 've-activating', 've-active' ].some( ( name ) => classes.contains( name ) ) ||
		location.hash.startsWith( '#/editor/' );
}

async function loadPrompt() {
	const req = await mw.loader.using( PROMPT_MODULE );
	return req( PROMPT_MODULE );
}

// The prompt must not show in the editor.
function closePrompt() {
	if ( mw.loader.getState( PROMPT_MODULE ) === 'ready' ) {
		mw.loader.require( PROMPT_MODULE ).closePrompt();
	}
}

// Not ext.readingLists.api: that module would then load on each eligible page view.
async function isArticleSaved() {
	try {
		const response = await new mw.Api().get( {
			action: 'query',
			meta: 'readinglists',
			rlproject: '@local',
			rltitle: mw.config.get( 'wgPageName' ),
			rllimit: 1,
			formatversion: 2
		} );
		return response.query.readinglists.length > 0;
	} catch ( code ) {
		// ReadingLists sets up the lists of a user only when they first save a page.
		if ( code === 'readinglists-db-error-not-set-up' ) {
			return false;
		}
		throw code;
	}
}

function reportResult( suppressedReason ) {
	mw.hook( ELIGIBLE_EXIT_HOOK ).fire(
		suppressedReason === null ? { shown: true } : { shown: false, reason: suppressedReason }
	);
}

async function maybeShowPrompt() {
	if ( isEditorOpen() ) {
		return;
	}

	let isSaved;
	try {
		isSaved = await isArticleSaved();
	} catch ( code ) {
		mw.log( 'ext.campaignEvents.beforeYouGo: no prompt, the check failed', code );
		return;
	}
	// The user can open the editor again while the request runs.
	if ( isEditorOpen() ) {
		return;
	}

	if ( isSaved ) {
		reportResult( 'already_saved' );
		return;
	}
	const blockedReason = getBlockedReason( mw.config.get( 'wgPageName' ) );
	if ( blockedReason !== null ) {
		reportResult( blockedReason );
		return;
	}
	if ( document.querySelector( OTHER_DIALOG_SELECTOR ) ) {
		reportResult( 'other_dialog' );
		return;
	}

	let prompt;
	try {
		prompt = await loadPrompt();
	} catch ( error ) {
		mw.log( 'ext.campaignEvents.beforeYouGo: no prompt, the module failed', error );
		return;
	}
	if ( isEditorOpen() ) {
		return;
	}
	prompt.showPrompt();
	recordShown();
	reportResult( null );
}

function getIneligibleReason( finished, edited, timeInEditor ) {
	if ( edited || finished.changed ) {
		return 'changed';
	}
	if ( finished.usedSourceMode ) {
		return 'source_mode';
	}
	if ( timeInEditor < MIN_MS_IN_EDITOR ) {
		return 'too_short';
	}
	return null;
}

function onModelUpdate( model ) {
	// A change that was undone still counts, but hasBeenModified() forgets it. The redo stack
	// keeps it.
	if ( session !== null && ( model.hasBeenModified() || model.canRedo() ) ) {
		session.changed = true;
	}
}

// The editor can take longer than PROMPT_DELAY_MS to load. Only desktop fires this hook;
// isEditorOpen() covers mobile.
function onActivationStart() {
	clearTimeout( promptTimeout );
	closePrompt();
}

function onActivationComplete() {
	clearTimeout( promptTimeout );
	closePrompt();
	const target = ve.init.target;
	const surface = target.getSurface();

	// A switch between visual and source mode fires this hook again without a deactivation.
	if ( session === null ) {
		session = {
			openedAt: Date.now(),
			// Changes restored from autosave are not in this flag. They come through the
			// `edited` argument of ve.deactivationComplete.
			changed: !!target.fromEditedState,
			usedSourceMode: false
		};
	}
	if ( surface.getMode() === 'source' ) {
		session.usedSourceMode = true;
	}

	const model = surface.getModel();
	model.on( 'history', () => onModelUpdate( model ) );
	model.on( 'documentUpdate', () => onModelUpdate( model ) );
}

function onDeactivationComplete( edited ) {
	if ( session === null ) {
		return;
	}
	const finished = session;
	session = null;
	const timeInEditor = Date.now() - finished.openedAt;

	const reason = getIneligibleReason( finished, edited, timeInEditor );
	if ( reason !== null ) {
		mw.log( 'ext.campaignEvents.beforeYouGo: exit not eligible', { reason, timeInEditor } );
		return;
	}
	// Load the prompt UI during the delay, so that the prompt can show at once. When a frequency
	// rule blocks the prompt, the UI is not necessary.
	if ( getBlockedReason( mw.config.get( 'wgPageName' ) ) === null ) {
		mw.loader.load( PROMPT_MODULE );
	}
	promptTimeout = setTimeout( maybeShowPrompt, PROMPT_DELAY_MS );
}

// On mobile, a switch to source editing closes VisualEditor instead of changing the surface
// mode. MobileFrontend fires this hook before VisualEditor closes.
function onMobileEditorClosed( switching ) {
	if ( session !== null && switching ) {
		session.usedSourceMode = true;
	}
}

// Add this before the VisualEditor hooks. mw.hook() gives the last old event to a new handler at
// once, and a VisualEditor hook can start a session at once (?veaction=edit). Old events must not
// change it.
mw.hook( 'mobileFrontend.editorClosed' ).add( onMobileEditorClosed );
mw.hook( 've.activationStart' ).add( onActivationStart );
mw.hook( 've.activationComplete' ).add( onActivationComplete );
mw.hook( 've.deactivationComplete' ).add( onDeactivationComplete );
// MobileFrontend opens the editor at #/editor/<section>, maybe before ve.activationComplete.
window.addEventListener( 'hashchange', () => {
	if ( isEditorOpen() ) {
		closePrompt();
	}
} );

module.exports = Object.assign( {}, require( './editLater.js' ), { recordDismissed } );
