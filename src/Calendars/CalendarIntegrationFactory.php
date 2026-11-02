<?php

declare( strict_types=1 );

namespace MediaWiki\Extension\CampaignEvents\Calendars;

use MediaWiki\Config\Config;

class CalendarIntegrationFactory {
	public const SERVICE_NAME = 'CampaignEventsCalendarIntegrationFactory';

	public function __construct(
		private readonly Config $config,
	) {
	}

	/**
	 * Get all calendar integrations, including those added by extensions.
	 *
	 * @return ICalendarIntegration[] All calendar integrations, including those added by extensions
	 */
	public function getCalendarIntegrations(): array {
		return [
			// Built-in integrations
			new IcsCalendarIntegration( $this->config ),
			new GoogleCalendarIntegration()
		];
	}

}
