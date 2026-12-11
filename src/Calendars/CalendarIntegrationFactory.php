<?php

declare( strict_types=1 );

namespace MediaWiki\Extension\CampaignEvents\Calendars;

use MediaWiki\Config\ServiceOptions;

class CalendarIntegrationFactory {
	public const SERVICE_NAME = 'CampaignEventsCalendarIntegrationFactory';

	public const CONSTRUCTOR_OPTIONS = IcsCalendarIntegration::CONSTRUCTOR_OPTIONS;

	public function __construct(
		private readonly ServiceOptions $options,
	) {
		$options->assertRequiredOptions( self::CONSTRUCTOR_OPTIONS );
	}

	/**
	 * Get all available calendar integrations
	 *
	 * @return ICalendarIntegration[]
	 */
	public function getCalendarIntegrations(): array {
		return [
			new IcsCalendarIntegration( $this->options ),
			new GoogleCalendarIntegration()
		];
	}

}
