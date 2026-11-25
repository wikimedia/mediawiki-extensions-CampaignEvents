'use strict';

const PREFERENCE_NAME = 'campaignevents-edit-later-list';
const LIST_NAME_MSG = '(campaignevents-beforeyougo-edit-later-name)';

const mockRlApi = {
	setup: jest.fn(),
	createList: jest.fn(),
	getListsAll: jest.fn(),
	createEntry: jest.fn()
};
jest.mock( 'ext.readingLists.api', () => mockRlApi, { virtual: true } );

const {
	getStoredListId,
	saveToEditLater
} = require( '../../../resources/ext.campaignEvents.beforeYouGo/editLater.js' );

describe( 'editLater', () => {
	let userOptions, mockSaveOption;

	beforeEach( () => {
		userOptions = {};
		mw.user.options = {
			get: jest.fn( ( key ) => userOptions[ key ] ),
			set: jest.fn( ( key, value ) => {
				userOptions[ key ] = value;
			} )
		};
		mockSaveOption = jest.fn().mockResolvedValue( {} );
		mw.Api = jest.fn( () => ( { saveOption: mockSaveOption } ) );
		mw.loader = { using: jest.fn().mockResolvedValue() };
		mw.log = Object.assign( jest.fn(), { warn: jest.fn() } );
		mw.config.get.mockImplementation( ( key ) => key === 'wgPageName' ? 'Current_page' : null );
		mw.hook.mockHooks = {};

		mockRlApi.setup.mockReset().mockResolvedValue( {} );
		// The API gives create.id as a string.
		mockRlApi.createList.mockReset().mockResolvedValue( { create: { id: '42' } } );
		mockRlApi.getListsAll.mockReset().mockResolvedValue( [] );
		mockRlApi.createEntry.mockReset().mockResolvedValue( {} );
	} );

	/**
	 * @param {string} hookName
	 * @return {jest.Mock} A listener that is added to the hook
	 */
	function listenTo( hookName ) {
		const listener = jest.fn();
		mw.hook( hookName ).add( listener );
		return listener;
	}

	/**
	 * A promise that rejects like an mw.Api promise: jQuery gives more than one value to the
	 * rejection handlers.
	 *
	 * @param {string} errorCode
	 * @return {Object} A thenable
	 */
	function apiRejection( errorCode ) {
		return {
			then: ( onResolve, onReject ) => onReject(
				errorCode, { error: { code: errorCode } }, { error: { code: errorCode } }, {}
			)
		};
	}

	describe( 'getStoredListId', () => {
		it.each( [
			[ 'a positive number', '17', 17 ],
			[ 'the default value', 0, null ],
			[ 'no value', undefined, null ],
			[ 'a value that is not a number', 'abc', null ]
		] )( 'returns the right ID for %s', ( _, storedValue, expectedId ) => {
			userOptions[ PREFERENCE_NAME ] = storedValue;
			expect( getStoredListId() ).toBe( expectedId );
		} );
	} );

	it( 'saves to the stored list and does not change the preference', async () => {
		userOptions[ PREFERENCE_NAME ] = '17';

		await expect( saveToEditLater() )
			.resolves.toBe( 17 );

		expect( mw.loader.using ).toHaveBeenCalledWith( 'ext.readingLists.api' );
		expect( mockRlApi.createList ).not.toHaveBeenCalled();
		expect( mockRlApi.createEntry ).toHaveBeenCalledWith( 17, 'Current_page' );
		expect( mockSaveOption ).not.toHaveBeenCalled();
	} );

	it( 'creates the list and stores its ID as a global preference', async () => {
		await expect( saveToEditLater() )
			.resolves.toBe( 42 );

		expect( mockRlApi.createList ).toHaveBeenCalledWith( LIST_NAME_MSG );
		expect( mockRlApi.createEntry ).toHaveBeenCalledWith( 42, 'Current_page' );
		expect( mockSaveOption ).toHaveBeenCalledWith(
			PREFERENCE_NAME, '42', { global: 'create' }
		);
		expect( userOptions[ PREFERENCE_NAME ] ).toBe( '42' );
	} );

	it( 'sets up reading lists for a user who did not use them before', async () => {
		mockRlApi.createList
			.mockRejectedValueOnce( 'readinglists-db-error-not-set-up' )
			.mockResolvedValueOnce( { create: { id: '42' } } );

		await expect( saveToEditLater() )
			.resolves.toBe( 42 );

		expect( mockRlApi.setup ).toHaveBeenCalledTimes( 1 );
		expect( mockRlApi.createList ).toHaveBeenCalledTimes( 2 );
		expect( mockRlApi.createEntry ).toHaveBeenCalledWith( 42, 'Current_page' );
	} );

	it( 'does not run the setup two times', async () => {
		mockRlApi.createList.mockRejectedValue( 'readinglists-db-error-not-set-up' );

		await expect( saveToEditLater() )
			.rejects.toBe( 'readinglists-db-error-not-set-up' );

		expect( mockRlApi.setup ).toHaveBeenCalledTimes( 1 );
		expect( mockRlApi.createEntry ).not.toHaveBeenCalled();
	} );

	it( 'uses an existing list with the same name', async () => {
		mockRlApi.createList.mockRejectedValue( 'readinglists-db-error-duplicate-list' );
		mockRlApi.getListsAll.mockResolvedValue( [
			{ id: 5, name: 'Other list' },
			{ id: 8, name: LIST_NAME_MSG }
		] );

		await expect( saveToEditLater() )
			.resolves.toBe( 8 );

		expect( mockRlApi.getListsAll ).toHaveBeenCalledWith( { skipCache: true } );
		expect( mockRlApi.createEntry ).toHaveBeenCalledWith( 8, 'Current_page' );
		expect( userOptions[ PREFERENCE_NAME ] ).toBe( '8' );
	} );

	it( 'fails when the duplicate list is not found by name', async () => {
		mockRlApi.createList.mockRejectedValue( 'readinglists-db-error-duplicate-list' );
		mockRlApi.getListsAll.mockResolvedValue( [ { id: 5, name: 'Other list' } ] );

		await expect( saveToEditLater() )
			.rejects.toBe( 'readinglists-db-error-duplicate-list' );
		expect( mockRlApi.createEntry ).not.toHaveBeenCalled();
	} );

	it( 'fails when the list cannot be created', async () => {
		mockRlApi.createList.mockRejectedValue( 'readinglists-db-error-list-limit' );

		await expect( saveToEditLater() )
			.rejects.toBe( 'readinglists-db-error-list-limit' );
		expect( mockRlApi.createEntry ).not.toHaveBeenCalled();
		expect( mockSaveOption ).not.toHaveBeenCalled();
	} );

	it.each( [
		'readinglists-db-error-no-such-list',
		'readinglists-db-error-list-deleted',
		'readinglists-db-error-not-own-list'
	] )( 'creates a new list when the stored list gives %s', async ( errorCode ) => {
		userOptions[ PREFERENCE_NAME ] = '17';
		mockRlApi.createEntry
			.mockRejectedValueOnce( errorCode )
			.mockResolvedValueOnce( {} );

		await expect( saveToEditLater() )
			.resolves.toBe( 42 );

		expect( mockRlApi.createEntry ).toHaveBeenNthCalledWith( 1, 17, 'Current_page' );
		expect( mockRlApi.createEntry ).toHaveBeenNthCalledWith( 2, 42, 'Current_page' );
		expect( userOptions[ PREFERENCE_NAME ] ).toBe( '42' );
	} );

	it( 'gets the error code from an mw.Api rejection', async () => {
		userOptions[ PREFERENCE_NAME ] = '17';
		mockRlApi.createEntry
			.mockReturnValueOnce( apiRejection( 'readinglists-db-error-list-deleted' ) )
			.mockResolvedValueOnce( {} );

		await expect( saveToEditLater() ).resolves.toBe( 42 );
		expect( mockRlApi.createList ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'fails on other errors from the stored list, and keeps the preference', async () => {
		userOptions[ PREFERENCE_NAME ] = '17';
		mockRlApi.createEntry.mockRejectedValue( 'readinglists-db-error-entry-limit' );

		await expect( saveToEditLater() )
			.rejects.toBe( 'readinglists-db-error-entry-limit' );

		expect( mockRlApi.createList ).not.toHaveBeenCalled();
		expect( mockSaveOption ).not.toHaveBeenCalled();
	} );

	it( 'does not store the ID when the article cannot be saved', async () => {
		mockRlApi.createEntry.mockRejectedValue( 'http' );

		await expect( saveToEditLater() ).rejects.toBe( 'http' );
		expect( mockSaveOption ).not.toHaveBeenCalled();
	} );

	it( 'fails when ext.readingLists.api does not load', async () => {
		const loadError = new Error( 'Module not loaded' );
		mw.loader.using.mockRejectedValue( loadError );

		await expect( saveToEditLater() ).rejects.toBe( loadError );
		expect( mockRlApi.createEntry ).not.toHaveBeenCalled();
	} );

	it.each( [
		[ 'the API request fails', () => mockSaveOption.mockRejectedValue( 'http' ) ],
		[
			'the API does not accept the value',
			() => mockSaveOption.mockResolvedValue( { warnings: { options: 'Bad value' } } )
		]
	] )( 'saves the article when %s for the preference', async ( _, setUpFailure ) => {
		setUpFailure();

		await expect( saveToEditLater() )
			.resolves.toBe( 42 );

		expect( mw.log.warn ).toHaveBeenCalled();
		expect( mw.user.options.set ).not.toHaveBeenCalled();
	} );

	it( 'fires the \'edit\' hook, and not the \'change\' hook', async () => {
		userOptions[ PREFERENCE_NAME ] = '17';
		const editListener = listenTo( 'readingLists.bookmark.edit' );
		const changeListener = listenTo( 'readingLists.bookmark.change' );

		await saveToEditLater();

		expect( editListener ).toHaveBeenCalledWith( true );
		// The 'change' hook sends an analytics event. See the TODO in editLater.js.
		expect( changeListener ).not.toHaveBeenCalled();
	} );

	it( 'does not fire the \'edit\' hook when the save fails', async () => {
		mockRlApi.createEntry.mockRejectedValue( 'http' );
		const editListener = listenTo( 'readingLists.bookmark.edit' );

		await expect( saveToEditLater() ).rejects.toBe( 'http' );

		expect( editListener ).not.toHaveBeenCalled();
	} );
} );
