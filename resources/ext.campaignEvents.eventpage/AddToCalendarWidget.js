( function () {
	'use strict';

	/**
	 * Widget that implements the "add to calendar" button on event pages.
	 *
	 * @extends OO.ui.ButtonMenuSelectWidget
	 *
	 * @param {Object[]} calendarLinks Array of objects containing the calendar links to be
	 *  displayed in the menu. Each object should have a `name` and a `url` property.
	 * @param {Object} [config] Configuration options
	 * @constructor
	 */
	function AddToCalendarWidget( calendarLinks, config ) {
		const getLink = function ( href ) {
			return $( '<a>' ).attr( 'href', href ).attr( 'target', '_blank' );
		};

		const items = calendarLinks.map(
			( calendar ) => new OO.ui.MenuOptionWidget( {
				$element: getLink( calendar.url ),
				data: 'edit',
				label: calendar.name
			} )
		);
		items.push(
			new OO.ui.MenuOptionWidget( {
				classes: [ 'ext-campaignevents-eventpage-add-to-calendar-btn-warning' ],
				label: mw.msg( 'campaignevents-calendars-warning' ),
				disabled: true
			} )
		);

		config = Object.assign(
			{
				label: mw.msg( 'campaignevents-eventpage-header-calendars' ),
				indicator: 'down',
				framed: false,
				flags: [ 'progressive' ],
				menu: {
					horizontalPosition: 'start',
					items
				}
			},
			config
		);

		AddToCalendarWidget.super.call( this, config );
		this.$element.addClass( 'ext-campaignevents-eventpage-add-to-calendar-btn' );
	}

	OO.inheritClass( AddToCalendarWidget, OO.ui.ButtonMenuSelectWidget );

	module.exports = AddToCalendarWidget;
}() );
