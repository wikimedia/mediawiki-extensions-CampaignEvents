<?php

declare( strict_types=1 );

namespace MediaWiki\Extension\CampaignEvents\Calendars;

use MediaWiki\Extension\CampaignEvents\Event\ExistingEventRegistration;
use MediaWiki\Extension\CampaignEvents\Formatters\EventFormatter;
use Wikimedia\Message\ITextFormatter;

/**
 * @internal
 */
interface ICalendarIntegration {

	/**
	 * @return string An ID for the calendar integration, to be used in messages, e.g.
	 * "google".
	 *
	 * Expect the following messages to be used:
	 *  - `campaignevents-calendar-integration-$id` for the integration name
	 */
	public function getCalendarName(): string;

	/**
	 * @return string Get a URL for a specific event in this integration.
	 * 	(e.g. "https://calendar.google.com/calendar/render")
	 *
	 * In most implementations, you will want to use the MessageFormatterFactory to localize
	 * text to be passed onto the calendar of choice. This includes labels for the meeting URL and
	 * chat group invite URL in the event description. The `$includePrivateData` parameter will also
	 * be used to indicate whether this URL should include public and private data, which can help
	 * decorate events within the user's calendar.
	 *
	 * @param ExistingEventRegistration $eventRegistration The event registration to get the URL for
	 * @param EventFormatter $eventFormatter An event formatter to use for formatting the event
	 * @param ITextFormatter $textFormatter A text formatter to use for formatting messages,
	 * 	labels in particular
	 * @param bool $includePrivateData Whether to include private data in the URL, if applicable
	 */
	public function getEventCalendarUrl(
		ExistingEventRegistration $eventRegistration,
		EventFormatter $eventFormatter,
		ITextFormatter $textFormatter,
		bool $includePrivateData = false,
	): string;

}
