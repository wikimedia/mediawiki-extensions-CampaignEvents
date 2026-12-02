'use strict';

/* global document, KeyboardEvent */

const { mount, flushPromises } = require( '@vue/test-utils' );
const BeforeYouGoPrompt = require( '../../../resources/ext.campaignEvents.beforeYouGo.prompt/BeforeYouGoPrompt.vue' );

describe( 'BeforeYouGoPrompt', () => {
	let onClose, wrapper;

	async function mountPrompt( listId = 42 ) {
		wrapper = mount( BeforeYouGoPrompt, {
			props: { listId, onClose },
			attachTo: document.body
		} );
		await flushPromises();
		return wrapper;
	}

	function panel() {
		return wrapper.find( '.cdx-popover' );
	}

	beforeEach( () => {
		onClose = jest.fn();
	} );

	afterEach( () => {
		wrapper.unmount();
	} );

	it( 'shows the title, the text with a link to the collection, and the actions', async () => {
		await mountPrompt();
		expect( wrapper.find( '.cdx-popover__header__title' ).text() )
			.toBe( '(campaignevents-beforeyougo-title)' );
		expect( wrapper.html() ).toContain( 'campaignevents-beforeyougo-text (Special:Saved/42)' );
		expect( wrapper.find( '.ext-campaignevents-beforeyougo-prompt__save' ).text() )
			.toBe( 'campaignevents-beforeyougo-save' );
		expect( wrapper.find( '.ext-campaignevents-beforeyougo-prompt__dismiss' ).text() )
			.toBe( 'campaignevents-beforeyougo-dismiss' );
	} );

	it( 'links to all the collections when the collection does not exist yet', async () => {
		await mountPrompt( null );
		expect( wrapper.html() ).toContain( 'campaignevents-beforeyougo-text (Special:Saved)' );
	} );

	it( 'shows as a bottom sheet without a backdrop', async () => {
		await mountPrompt();
		expect( panel().classes() ).toContain( 'cdx-popover--bottom-sheet' );
		expect( wrapper.find( '.cdx-popover__backdrop--no-backdrop' ).exists() ).toBe( true );
	} );

	it( 'closes as "save" with the primary action', async () => {
		await mountPrompt();
		await wrapper.find( '.ext-campaignevents-beforeyougo-prompt__save' ).trigger( 'click' );
		expect( onClose ).toHaveBeenCalledWith( 'save' );
		expect( panel().exists() ).toBe( false );
	} );

	it( 'closes as "dismissed" with the secondary action', async () => {
		await mountPrompt();
		await wrapper.find( '.ext-campaignevents-beforeyougo-prompt__dismiss' ).trigger( 'click' );
		expect( onClose ).toHaveBeenCalledWith( 'dismissed' );
	} );

	it( 'closes as "dismissed" with the close button', async () => {
		await mountPrompt();
		await wrapper.find( '.cdx-popover__header__close-button' ).trigger( 'click' );
		expect( onClose ).toHaveBeenCalledWith( 'dismissed' );
	} );

	it( 'closes as "dismissed" with Escape', async () => {
		await mountPrompt();
		document.dispatchEvent( new KeyboardEvent( 'keydown', { key: 'Escape' } ) );
		await flushPromises();
		expect( onClose ).toHaveBeenCalledWith( 'dismissed' );
	} );

	it( 'calls onClose only one time', async () => {
		await mountPrompt();
		await wrapper.find( '.ext-campaignevents-beforeyougo-prompt__save' ).trigger( 'click' );
		wrapper.findComponent( { name: 'CdxPopover' } ).vm.$emit( 'update:open', false );
		expect( onClose ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'is a labelled dialog, and takes the focus', async () => {
		await mountPrompt();
		const element = panel().element;
		expect( element.getAttribute( 'role' ) ).toBe( 'dialog' );
		expect( element.getAttribute( 'aria-label' ) ).toBe( '(campaignevents-beforeyougo-title)' );
		expect( element.contains( document.activeElement ) ).toBe( true );
	} );
} );
