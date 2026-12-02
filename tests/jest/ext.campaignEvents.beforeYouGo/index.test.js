'use strict';

/* global global, document, location, window, HashChangeEvent */

const INDEX = '../../../resources/ext.campaignEvents.beforeYouGo/index.js';
const RESULT_HOOK = 'campaignEvents.beforeYouGo.eligibleExit';
const MIN_MS_IN_EDITOR = 3000;
const PROMPT_DELAY_MS = 1000;

describe( 'ext.campaignEvents.beforeYouGo', () => {
	let apiGet, resultListener, prompt;

	function setTarget( { mode = 'visual', fromEditedState = false } = {} ) {
		const listeners = {};
		const model = {
			hasBeenModified: jest.fn( () => false ),
			canRedo: jest.fn( () => false ),
			on: jest.fn( ( event, callback ) => {
				( listeners[ event ] = listeners[ event ] || [] ).push( callback );
			} ),
			emit: ( event ) => ( listeners[ event ] || [] ).forEach( ( callback ) => callback() )
		};
		global.ve = {
			init: {
				target: {
					fromEditedState,
					getSurface: () => ( { getMode: () => mode, getModel: () => model } )
				}
			}
		};
		return model;
	}

	function openEditor( options ) {
		const model = setTarget( options );
		mw.hook( 've.activationComplete' ).fire();
		return model;
	}

	function closeEditor( edited = false ) {
		mw.hook( 've.deactivationComplete' ).fire( edited );
	}

	function loadModule() {
		let exported;
		jest.isolateModules( () => {
			exported = require( INDEX );
		} );
		return exported;
	}

	async function useEditorAndWait( timeInEditor = MIN_MS_IN_EDITOR ) {
		openEditor();
		jest.advanceTimersByTime( timeInEditor );
		closeEditor();
		await jest.advanceTimersByTimeAsync( PROMPT_DELAY_MS );
	}

	function expectNoPrompt() {
		expect( prompt.showPrompt ).not.toHaveBeenCalled();
	}

	beforeEach( () => {
		jest.useFakeTimers();
		mw.hook.mockHooks = {};
		mw.log = jest.fn();
		mw.config.get.mockImplementation( ( key ) => ( {
			wgPageName: 'Help:Some_article'
		}[ key ] ) );
		mw.Title = jest.fn( ( name ) => ( { getPrefixedText: () => name.replace( /_/g, ' ' ) } ) );
		apiGet = jest.fn().mockResolvedValue( { query: { readinglists: [] } } );
		mw.Api = jest.fn( () => ( { get: apiGet } ) );
		resultListener = jest.fn();
		mw.hook( RESULT_HOOK ).add( resultListener );
		const stored = {};
		mw.storage = {
			getObject: jest.fn( ( key ) => stored[ key ] || null ),
			setObject: jest.fn( ( key, value ) => {
				stored[ key ] = value;
			} )
		};
		mw.user.getId = jest.fn( () => 7 );
		prompt = { showPrompt: jest.fn(), closePrompt: jest.fn() };
		mw.loader = {
			load: jest.fn(),
			using: jest.fn().mockResolvedValue( () => prompt ),
			getState: jest.fn( () => 'ready' ),
			require: jest.fn( () => prompt )
		};
		loadModule();
	} );

	afterEach( () => {
		jest.useRealTimers();
		delete global.ve;
		document.documentElement.className = '';
		document.body.innerHTML = '';
		location.hash = '';
	} );

	describe( 'eligible exit', () => {
		it( 'shows the placeholder and gives the result', async () => {
			await useEditorAndWait();
			expect( mw.loader.load ).toHaveBeenCalledWith( 'ext.campaignEvents.beforeYouGo.prompt' );
			expect( prompt.showPrompt ).toHaveBeenCalled();
			expect( resultListener ).toHaveBeenCalledWith( { shown: true } );
		} );

		it( 'waits for the delay before it shows the placeholder', async () => {
			openEditor();
			jest.advanceTimersByTime( MIN_MS_IN_EDITOR );
			closeEditor();
			await jest.advanceTimersByTimeAsync( PROMPT_DELAY_MS - 1 );
			expectNoPrompt();
		} );

		it( 'checks whether the current article is saved', async () => {
			await useEditorAndWait();
			expect( apiGet ).toHaveBeenCalledWith( expect.objectContaining( {
				meta: 'readinglists',
				rlproject: '@local',
				rltitle: 'Help:Some_article'
			} ) );
		} );

		it( 'counts a user who never saved an article as not saved', async () => {
			apiGet.mockRejectedValue( 'readinglists-db-error-not-set-up' );
			await useEditorAndWait();
			expect( resultListener ).toHaveBeenCalledWith( { shown: true } );
		} );

		it( 'keeps the session when the user switches the editor mode', async () => {
			openEditor();
			jest.advanceTimersByTime( MIN_MS_IN_EDITOR - 1000 );
			// The switch fires the hook again, without a deactivation.
			openEditor();
			jest.advanceTimersByTime( 1000 );
			closeEditor();
			await jest.advanceTimersByTimeAsync( PROMPT_DELAY_MS );
			expect( resultListener ).toHaveBeenCalledWith( { shown: true } );
		} );

		it( 'counts a mobile editor that closes without a switch', async () => {
			openEditor();
			jest.advanceTimersByTime( MIN_MS_IN_EDITOR );
			mw.hook( 'mobileFrontend.editorClosed' ).fire( false, false );
			closeEditor();
			await jest.advanceTimersByTimeAsync( PROMPT_DELAY_MS );
			expect( resultListener ).toHaveBeenCalledWith( { shown: true } );
		} );

		it( 'ignores a mobile editor switch from before the session', async () => {
			mw.hook( 'mobileFrontend.editorClosed' ).fire( true, false );
			await useEditorAndWait();
			expect( resultListener ).toHaveBeenCalledWith( { shown: true } );
		} );
	} );

	describe( 'exit that is not eligible', () => {
		afterEach( () => {
			expectNoPrompt();
			expect( resultListener ).not.toHaveBeenCalled();
		} );

		it( 'when the user was in the editor for less than the minimum', async () => {
			await useEditorAndWait( MIN_MS_IN_EDITOR - 1 );
		} );

		it( 'when the editor had changes when it closed', async () => {
			openEditor();
			jest.advanceTimersByTime( MIN_MS_IN_EDITOR );
			closeEditor( true );
			await jest.advanceTimersByTimeAsync( PROMPT_DELAY_MS );
		} );

		it( 'when the user made a change and undid it', async () => {
			const model = openEditor();
			model.canRedo.mockReturnValue( true );
			model.emit( 'history' );
			jest.advanceTimersByTime( MIN_MS_IN_EDITOR );
			closeEditor();
			await jest.advanceTimersByTimeAsync( PROMPT_DELAY_MS );
		} );

		it( 'when the editor started with changes', async () => {
			openEditor( { fromEditedState: true } );
			jest.advanceTimersByTime( MIN_MS_IN_EDITOR );
			closeEditor();
			await jest.advanceTimersByTimeAsync( PROMPT_DELAY_MS );
		} );

		it( 'when the user switched to source editing', async () => {
			openEditor();
			jest.advanceTimersByTime( 1000 );
			openEditor( { mode: 'source' } );
			jest.advanceTimersByTime( MIN_MS_IN_EDITOR );
			closeEditor();
			await jest.advanceTimersByTimeAsync( PROMPT_DELAY_MS );
		} );

		it( 'when the user switched to source editing on mobile', async () => {
			openEditor();
			mw.hook( 'mobileFrontend.editorClosed' ).fire( true, false );
			jest.advanceTimersByTime( MIN_MS_IN_EDITOR );
			closeEditor();
			await jest.advanceTimersByTimeAsync( PROMPT_DELAY_MS );
		} );

		it( 'when the user opens the editor again during the delay', async () => {
			openEditor();
			jest.advanceTimersByTime( MIN_MS_IN_EDITOR );
			closeEditor();
			mw.hook( 've.activationStart' ).fire();
			await jest.advanceTimersByTimeAsync( PROMPT_DELAY_MS );
		} );

		it( 'when the mobile editor is open at the end of the delay', async () => {
			openEditor();
			jest.advanceTimersByTime( MIN_MS_IN_EDITOR );
			closeEditor();
			location.hash = '#/editor/0';
			await jest.advanceTimersByTimeAsync( PROMPT_DELAY_MS );
		} );

		it( 'when the check for saved articles fails', async () => {
			apiGet.mockRejectedValue( 'http' );
			await useEditorAndWait();
		} );

		it( 'when the prompt module does not load', async () => {
			mw.loader.using.mockRejectedValue( new Error( 'load' ) );
			await useEditorAndWait();
		} );

		it( 'when the user opens the editor again while the prompt module loads', async () => {
			mw.loader.using.mockImplementation( async () => {
				location.hash = '#/editor/0';
				return () => prompt;
			} );
			await useEditorAndWait();
		} );
	} );

	describe( 'suppressed prompt', () => {
		afterEach( () => {
			expectNoPrompt();
		} );

		it( 'when the article is already saved', async () => {
			apiGet.mockResolvedValue( { query: { readinglists: [ { id: 1 } ] } } );
			await useEditorAndWait();
			expect( resultListener ).toHaveBeenCalledWith( { shown: false, reason: 'already_saved' } );
		} );

		it( 'when a frequency rule blocks it, and does not load the prompt module', async () => {
			await useEditorAndWait();
			prompt.showPrompt.mockClear();
			mw.loader.load.mockClear();
			mw.loader.using.mockClear();
			await useEditorAndWait();
			expect( resultListener ).toHaveBeenLastCalledWith( { shown: false, reason: '24h_cap' } );
			expect( mw.loader.load ).not.toHaveBeenCalled();
			expect( mw.loader.using ).not.toHaveBeenCalled();
		} );

		it( 'when the user dismissed it', async () => {
			loadModule().recordDismissed( 'Some_article' );
			await useEditorAndWait();
			expect( resultListener ).toHaveBeenCalledWith( { shown: false, reason: 'dismissed_7d' } );
		} );

		it.each( [
			[ 'a Codex dialog', () => {
				document.body.innerHTML = '<div role="dialog" aria-modal="true"></div>';
			} ],
			[ 'an OOUI modal window', () => {
				document.body.classList.add( 'oo-ui-windowManager-modal-active' );
			} ],
			[ 'a MobileFrontend overlay', () => {
				document.documentElement.classList.add( 'overlay-enabled' );
			} ]
		] )( 'when %s is open', async ( name, openDialog ) => {
			openDialog();
			await useEditorAndWait();
			expect( resultListener ).toHaveBeenCalledWith( { shown: false, reason: 'other_dialog' } );
			// A prompt that did not show does not count for the frequency caps.
			expect( mw.storage.setObject ).not.toHaveBeenCalled();
			document.body.className = '';
		} );
	} );

	describe( 'closes the prompt', () => {
		it.each( [ 've.activationStart', 've.activationComplete' ] )( 'on %s', ( hook ) => {
			setTarget();
			mw.hook( hook ).fire();
			expect( prompt.closePrompt ).toHaveBeenCalled();
		} );

		it( 'when the mobile editor opens', () => {
			location.hash = '#/editor/0';
			window.dispatchEvent( new HashChangeEvent( 'hashchange' ) );
			expect( prompt.closePrompt ).toHaveBeenCalled();
		} );

		it( 'only when the prompt module is ready', () => {
			mw.loader.getState.mockReturnValue( 'registered' );
			mw.hook( 've.activationStart' ).fire();
			expect( mw.loader.require ).not.toHaveBeenCalled();
		} );
	} );

	it( 'exports the functions for the prompt', () => {
		expect( loadModule() ).toEqual( expect.objectContaining( {
			saveToEditLater: expect.any( Function ),
			recordDismissed: expect.any( Function )
		} ) );
	} );
} );
