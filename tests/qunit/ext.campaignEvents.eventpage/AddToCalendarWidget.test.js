'use strict';

const AddToCalendarWidget = require( '../../../resources/ext.campaignEvents.eventpage/AddToCalendarWidget.js' );

QUnit.module( 'ext.campaignEvents.eventpage/AddToCalendarWidget.js', QUnit.newMwEnvironment() );

QUnit.test( 'choosing a calendar opens its URL in a new tab', function ( assert ) {
	const openStub = this.sandbox.stub( window, 'open' );
	const widget = new AddToCalendarWidget( [
		{ name: 'Download calendar invite (.ics)', url: 'https://example.org/event.ics' },
		{ name: 'Google calendar', url: 'https://calendar.google.com/calendar/render?action=TEMPLATE' }
	] );
	const menu = widget.getMenu();
	const items = menu.getItems();

	menu.chooseItem( items[ 1 ] );

	assert.true( openStub.calledOnce, 'window.open is called once' );
	assert.deepEqual(
		openStub.firstCall.args,
		[ 'https://calendar.google.com/calendar/render?action=TEMPLATE', '_blank', 'noopener' ],
		'the chosen calendar URL is opened in a new tab'
	);
	assert.false( menu.isVisible(), 'the menu closes after choosing' );
} );

QUnit.test( 'the privacy warning item cannot be chosen', function ( assert ) {
	const openStub = this.sandbox.stub( window, 'open' );
	const widget = new AddToCalendarWidget( [
		{ name: 'Google calendar', url: 'https://calendar.google.com/' }
	] );
	const items = widget.getMenu().getItems();

	assert.strictEqual( items.length, 2, 'one calendar item plus the warning' );
	assert.true( items[ 1 ].isDisabled(), 'the warning item is disabled' );
	assert.false( openStub.called, 'nothing is opened without a choice' );
} );
