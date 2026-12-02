'use strict';

const {
	getBlockedReason,
	recordShown,
	recordDismissed
} = require( '../../../resources/ext.campaignEvents.beforeYouGo/frequencyRules.js' );

const HOUR_MS = 60 * 60 * 1000;
const DAY_MS = 24 * HOUR_MS;
const NOW = Date.UTC( 2026, 11, 2 );
const PAGE = 'Some_article';

describe( 'frequencyRules', () => {
	let stored, userId;

	beforeEach( () => {
		stored = {};
		userId = 7;
		mw.user.getId = jest.fn( () => userId );
		mw.storage = {
			getObject: jest.fn( ( key ) => stored[ key ] === undefined ?
				null :
				JSON.parse( stored[ key ] ) ),
			setObject: jest.fn( ( key, value ) => {
				stored[ key ] = JSON.stringify( value );
				return true;
			} )
		};
	} );

	it( 'does not block the first prompt', () => {
		expect( getBlockedReason( PAGE, NOW ) ).toBeNull();
	} );

	it.each( [
		[ 23 * HOUR_MS, '24h_cap' ],
		[ DAY_MS, null ]
	] )( 'after a prompt %d ms ago, gives %s', ( age, expected ) => {
		recordShown( NOW - age );
		expect( getBlockedReason( PAGE, NOW ) ).toBe( expected );
	} );

	it.each( [
		[ 6 * DAY_MS, '7d_cap' ],
		[ 7 * DAY_MS, null ]
	] )( 'when the older of 2 prompts is %d ms old, gives %s', ( age, expected ) => {
		recordShown( NOW - age );
		recordShown( NOW - 2 * DAY_MS );
		expect( getBlockedReason( PAGE, NOW ) ).toBe( expected );
	} );

	it.each( [
		[ 6 * DAY_MS, 'dismissed_7d' ],
		[ 7 * DAY_MS, null ]
	] )( 'after a dismissal %d ms ago on another page, gives %s', ( age, expected ) => {
		recordDismissed( 'Other_article', NOW - age );
		expect( getBlockedReason( PAGE, NOW ) ).toBe( expected );
	} );

	it.each( [
		[ 29 * DAY_MS, 'dismissed_article_30d' ],
		[ 30 * DAY_MS, null ]
	] )( 'after a dismissal %d ms ago on this page, gives %s', ( age, expected ) => {
		recordDismissed( PAGE, NOW - age );
		expect( getBlockedReason( PAGE, NOW ) ).toBe( expected );
	} );

	it( 'keeps the rules of each user apart', () => {
		recordShown( NOW - HOUR_MS );
		recordDismissed( PAGE, NOW - HOUR_MS );
		userId = 8;
		expect( getBlockedReason( PAGE, NOW ) ).toBeNull();
	} );

	it( 'gives the first rule that blocks the prompt', () => {
		recordShown( NOW - HOUR_MS );
		recordDismissed( PAGE, NOW - HOUR_MS );
		expect( getBlockedReason( PAGE, NOW ) ).toBe( '24h_cap' );
	} );

	it( 'keeps the data for 30 days, and removes data that no rule uses', () => {
		recordShown( NOW - 8 * DAY_MS );
		recordDismissed( 'Old_article', NOW - 31 * DAY_MS );
		recordDismissed( PAGE, NOW );
		expect( mw.storage.setObject ).toHaveBeenLastCalledWith(
			'campaignevents-beforeyougo-history-7',
			{
				shownAt: [],
				dismissedAt: NOW,
				dismissedPages: { [ PAGE ]: NOW }
			},
			30 * 24 * 60 * 60
		);
	} );

	it( 'does not block the prompt when the storage is not available', () => {
		mw.storage.getObject.mockReturnValue( false );
		mw.storage.setObject.mockReturnValue( false );
		recordShown( NOW );
		expect( getBlockedReason( PAGE, NOW ) ).toBeNull();
	} );

	it( 'ignores stored data that is not valid', () => {
		stored[ 'campaignevents-beforeyougo-history-7' ] = JSON.stringify( { shownAt: 'x' } );
		expect( getBlockedReason( PAGE, NOW ) ).toBeNull();
	} );
} );
