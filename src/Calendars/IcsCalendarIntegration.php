<?php

declare( strict_types=1 );

namespace MediaWiki\Extension\CampaignEvents\Calendars;

use MediaWiki\Config\ServiceOptions;
use MediaWiki\Extension\CampaignEvents\Event\ExistingEventRegistration;
use MediaWiki\Extension\CampaignEvents\Formatters\EventFormatter;
use MediaWiki\MainConfigNames;
use Wikimedia\Message\ITextFormatter;

readonly class IcsCalendarIntegration implements ICalendarIntegration {
	public const CONSTRUCTOR_OPTIONS = [
		MainConfigNames::CanonicalServer,
		MainConfigNames::RestPath,
	];

	public function __construct(
		private ServiceOptions $options
	) {
		$options->assertRequiredOptions( self::CONSTRUCTOR_OPTIONS );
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
		return $this->options->get( MainConfigNames::CanonicalServer )
			. $this->options->get( MainConfigNames::RestPath )
			. '/campaignevents/v0/event_registration/'
			. $eventRegistration->getID()
			. '/event.ics';
	}
}
