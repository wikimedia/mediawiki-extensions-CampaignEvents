<?php

declare( strict_types=1 );

namespace MediaWiki\Extension\CampaignEvents\Calendars;

use MediaWiki\Config\Config;
use MediaWiki\Extension\CampaignEvents\Event\ExistingEventRegistration;
use MediaWiki\Extension\CampaignEvents\Formatters\EventFormatter;
use MediaWiki\MainConfigNames;
use Wikimedia\Message\ITextFormatter;

readonly class IcsCalendarIntegration implements ICalendarIntegration {

	public function __construct(
		private Config $config
	) {
	}

	/**
	 * @inheritDoc
	 */
	public function getCalendarName(): string {
		return "ics";
	}

	/**
	 * @inheritDoc
	 */
	public function getEventCalendarUrl(
		ExistingEventRegistration $eventRegistration,
		EventFormatter $eventFormatter,
		ITextFormatter $textFormatter,
		bool $includePrivateData = false,
	): string {
		return $this->config->get( MainConfigNames::CanonicalServer )
			. wfScript( 'rest' )
			. '/campaignevents/v0/event_registration/'
			. $eventRegistration->getID()
			. '/event.ics';
	}
}
