'use strict';

/* global document */

const { flushPromises } = require( '@vue/test-utils' );

const mockMain = {
	saveToEditLater: jest.fn(),
	getStoredListId: jest.fn(),
	recordDismissed: jest.fn()
};
jest.mock( 'ext.campaignEvents.beforeYouGo', () => mockMain, { virtual: true } );
jest.mock( '../../../resources/ext.campaignEvents.beforeYouGo.prompt/BeforeYouGoPrompt.vue', () => ( {} ) );

let mockApp;
jest.mock( 'vue', () => ( {
	createMwApp: jest.fn( ( component, props ) => {
		mockApp = { props, mount: jest.fn(), unmount: jest.fn() };
		return mockApp;
	} )
} ) );

const { showPrompt, closePrompt } = require( '../../../resources/ext.campaignEvents.beforeYouGo.prompt/index.js' );

describe( 'ext.campaignEvents.beforeYouGo.prompt', () => {
	let parsedMessage;

	beforeEach( () => {
		mw.config.get.mockImplementation( ( key ) => ( { wgPageName: 'Some_article' }[ key ] ) );
		mw.Title = jest.fn( ( name ) => ( { getPrefixedText: () => name.replace( /_/g, ' ' ) } ) );
		parsedMessage = {};
		mw.message = jest.fn( () => ( { parseDom: () => parsedMessage } ) );
		mw.notify.mockClear();
		mw.log = { warn: jest.fn() };
		mockMain.saveToEditLater.mockReset().mockResolvedValue( 42 );
		mockMain.getStoredListId.mockReset().mockReturnValue( 42 );
		mockMain.recordDismissed.mockReset();
	} );

	afterEach( () => {
		closePrompt();
	} );

	it( 'mounts the prompt with the ID of the collection', () => {
		showPrompt();
		expect( mockApp.mount ).toHaveBeenCalled();
		expect( mockApp.props.listId ).toBe( 42 );
	} );

	it( 'records a dismissal for the page', async () => {
		const closed = showPrompt();
		mockApp.props.onClose( 'dismissed' );
		await expect( closed ).resolves.toBe( 'dismissed' );
		expect( mockMain.recordDismissed ).toHaveBeenCalledWith( 'Some_article' );
		expect( mockMain.saveToEditLater ).not.toHaveBeenCalled();
	} );

	it( 'does not record a dismissal when the code closes the prompt', async () => {
		const closed = showPrompt();
		closePrompt();
		await expect( closed ).resolves.toBe( 'closed' );
		expect( mockMain.recordDismissed ).not.toHaveBeenCalled();
		expect( mockMain.saveToEditLater ).not.toHaveBeenCalled();
	} );

	describe( 'save', () => {
		it( 'removes the prompt, saves, and shows a success notification', async () => {
			const closed = showPrompt();
			mockApp.props.onClose( 'save' );
			await expect( closed ).resolves.toBe( 'save' );
			expect( mockApp.unmount ).toHaveBeenCalled();
			expect( mockMain.saveToEditLater ).toHaveBeenCalledTimes( 1 );
			await flushPromises();
			expect( mw.message ).toHaveBeenCalledWith(
				'campaignevents-beforeyougo-saved', 'Some article', 'Special:Saved/42'
			);
			expect( mw.notify ).toHaveBeenCalledWith( parsedMessage, expect.objectContaining( { type: 'success' } ) );
			// Like the notifications of ReadingLists, it hides after the default time.
			expect( mw.notify.mock.calls[ 0 ][ 1 ] ).not.toHaveProperty( 'autoHide' );
			expect( mockMain.recordDismissed ).not.toHaveBeenCalled();
		} );

		it( 'links to the collection that received the article', async () => {
			mockMain.getStoredListId.mockReturnValue( null );
			mockMain.saveToEditLater.mockResolvedValue( 7 );
			showPrompt();
			mockApp.props.onClose( 'save' );
			await flushPromises();
			expect( mw.message ).toHaveBeenCalledWith(
				'campaignevents-beforeyougo-saved', 'Some article', 'Special:Saved/7'
			);
		} );

		it( 'shows an error notification when the save fails, and records no dismissal', async () => {
			mockMain.saveToEditLater.mockRejectedValue( 'readinglists-db-error-list-limit' );
			showPrompt();
			mockApp.props.onClose( 'save' );
			await flushPromises();
			expect( mw.notify ).toHaveBeenCalledWith(
				'(campaignevents-beforeyougo-failed)',
				expect.objectContaining( { type: 'error' } )
			);
			expect( mockMain.recordDismissed ).not.toHaveBeenCalled();
		} );
	} );

	it( 'removes the prompt when it closes', async () => {
		const closed = showPrompt();
		closePrompt();
		await expect( closed ).resolves.toBe( 'closed' );
		expect( mockApp.unmount ).toHaveBeenCalled();
		expect( document.body.children ).toHaveLength( 0 );
	} );

	it( 'closes an open prompt before it shows a new one', async () => {
		const first = showPrompt();
		showPrompt();
		await expect( first ).resolves.toBe( 'closed' );
	} );
} );
