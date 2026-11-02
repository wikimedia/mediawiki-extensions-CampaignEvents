<?php

declare( strict_types=1 );

namespace MediaWiki\Extension\CampaignEvents\Calendars;

use MediaWiki\Extension\CampaignEvents\Event\ExistingEventRegistration;
use MediaWiki\Extension\CampaignEvents\Formatters\EventFormatter;
use MediaWiki\Extension\CampaignEvents\Utils;
use MediaWiki\User\UserTimeCorrection;
use Wikimedia\Message\ITextFormatter;
use Wikimedia\Message\MessageValue;
use Wikimedia\Timestamp\ConvertibleTimestamp;
use Wikimedia\Timestamp\TimestampFormat as TS;

readonly class GoogleCalendarIntegration implements ICalendarIntegration {

	/**
	 * @inheritDoc
	 */
	public function getCalendarName(): string {
		return "google";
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
		$url = "https://calendar.google.com/calendar/render";

		$address = $eventRegistration->getAddress();

		$startDate = ConvertibleTimestamp::convert(
			TS::ISO_8601_BASIC,
			$eventRegistration->getStartUTCTimestamp()
		);
		$endDate = ConvertibleTimestamp::convert(
			TS::ISO_8601_BASIC,
			$eventRegistration->getEndUTCTimestamp()
		);
		$tz = Utils::timezoneToUserTimeCorrection( $eventRegistration->getTimezone() );

		$description = null;
		if ( $includePrivateData ) {
			$meetingURL = $eventRegistration->getMeetingURL();
			$chatURL = $eventRegistration->getChatURL();

			$meetingUrlLabel = $textFormatter->format(
				new MessageValue( 'campaignevents-calendar-meeting-url-label' )
			);
			$chatUrlLabel = $textFormatter->format(
				new MessageValue( 'campaignevents-calendar-chat-url-label' )
			);

			$description = $eventFormatter->formatHtmlDescriptionForCalendar(
				$meetingUrlLabel, $meetingURL, $chatUrlLabel, $chatURL
			);
		}

		$query = [
			'action' => 'TEMPLATE',
			'text' => $eventRegistration->getName(),
			'dates' => $startDate . '/' . $endDate,
		];

		if ( $description ) {
			$query['details'] = $description;
		}
		if ( $tz->getCorrectionType() === UserTimeCorrection::ZONEINFO ) {
			$query['ctz'] = $tz->getTimeZone()->getName();
		}
		if ( $address ) {
			$query['location'] = $eventFormatter->formatAddress(
				$address,
				$textFormatter->getLangCode(),
				null,
				$textFormatter->format(
					new MessageValue( 'comma-separator' )
				)
			);
		}

		return $url . "?" . http_build_query( $query );
	}
}
