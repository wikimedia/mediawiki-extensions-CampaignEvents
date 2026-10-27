<?php

declare( strict_types=1 );

namespace MediaWiki\Extension\CampaignEvents\Rest;

use DateTime;
use MediaWiki\Config\Config;
use MediaWiki\Extension\CampaignEvents\Event\EventRegistration;
use MediaWiki\Extension\CampaignEvents\Event\ExistingEventRegistration;
use MediaWiki\Extension\CampaignEvents\Event\Store\EventNotFoundException;
use MediaWiki\Extension\CampaignEvents\Event\Store\IEventLookup;
use MediaWiki\Extension\CampaignEvents\Formatters\EventFormatter;
use MediaWiki\Extension\CampaignEvents\MWEntity\CampaignsCentralUserLookup;
use MediaWiki\Extension\CampaignEvents\MWEntity\PageURLResolver;
use MediaWiki\Extension\CampaignEvents\MWEntity\UserNotGlobalException;
use MediaWiki\Extension\CampaignEvents\Organizers\OrganizersStore;
use MediaWiki\Extension\CampaignEvents\Participants\ParticipantsStore;
use MediaWiki\Extension\CampaignEvents\Permissions\PermissionChecker;
use MediaWiki\Rest\LocalizedHttpException;
use MediaWiki\Rest\Response;
use MediaWiki\Rest\ResponseHeaders;
use MediaWiki\Rest\SimpleHandler;
use MediaWiki\Rest\StringStream;
use Spatie\IcalendarGenerator\Components\Calendar;
use Spatie\IcalendarGenerator\Components\Event;
use Spatie\IcalendarGenerator\Properties\Parameter;
use Spatie\IcalendarGenerator\Properties\TextProperty;
use Wikimedia\Message\MessageValue;
use Wikimedia\ParamValidator\ParamValidator;

class GetEventRegistrationIcsHandler extends SimpleHandler {
	use EventIDParamTrait;

	private const PRODUCT_IDENTIFIER = '-//MediaWiki//NONSGML CampaignEvents//EN';
	private const HEADER_CONTENT_DISPOSITION = 'Content-Disposition';

	/**
	 * @inheritDoc
	 */
	public function getParamSettings() {
		return [
			'id' => [
				self::PARAM_SOURCE => 'path',
				ParamValidator::PARAM_TYPE => 'integer'
			]
		];
	}

	/**
	 * @return array|array[]
	 * @codeCoverageIgnore Used in OpenAPI spec generation
	 */
	public function getResponseHeaderSettings(): array {
		return array_merge(
			parent::getResponseHeaderSettings(),
			[
				ResponseHeaders::CONTENT_DISPOSITION => ResponseHeaders::RESPONSE_HEADER_DEFINITIONS[
					ResponseHeaders::CONTENT_DISPOSITION
				],
				ResponseHeaders::CONTENT_TYPE => ResponseHeaders::RESPONSE_HEADER_DEFINITIONS[
					ResponseHeaders::CONTENT_TYPE
				],
				ResponseHeaders::LAST_MODIFIED => ResponseHeaders::RESPONSE_HEADER_DEFINITIONS[
					ResponseHeaders::LAST_MODIFIED
				],
				ResponseHeaders::ETAG => ResponseHeaders::RESPONSE_HEADER_DEFINITIONS[
					ResponseHeaders::ETAG
				]
			]
		);
	}

	public function __construct(
		private readonly Config $config,
		private readonly IEventLookup $eventLookup,
		private readonly PermissionChecker $permissionChecker,
		private readonly CampaignsCentralUserLookup $centralUserLookup,
		private readonly OrganizersStore $organizersStore,
		private readonly ParticipantsStore $participantsStore,
		private readonly PageURLResolver $pageURLResolver,
		private readonly EventFormatter $eventFormatter,
	) {
	}

	protected function run( int $eventID ): Response {
		$registration = $this->getRegistrationOrThrow( $this->eventLookup, $eventID );
		if ( $registration->getDeletionTimestamp() !== null ) {
			throw new LocalizedHttpException(
				MessageValue::new( 'campaignevents-rest-get-registration-deleted' ),
				404
			);
		}

		$page = $registration->getPage();
		$address = $registration->getAddress();
		$participationOptions = $registration->getParticipationOptions();
		$pageUrl = $this->pageURLResolver->getCanonicalUrl( $page );

		// Get the server name to use in the UID. Per RFC5545 3.8.4.7.
		$host = parse_url( $pageUrl, PHP_URL_HOST );

		$calendarName = $this->getJsonLocalizer()->getFormattedMessage(
			new MessageValue(
				'campaignevents-rest-calendar-name',
				[ $host ]
			)
		);

		$id = $registration->getID();
		$uid = "mw-campaign-events-$id@$host";
		$createdAt = DateTime::createFromFormat( 'U', $registration->getCreationTimestamp() );
		$startDateTime = new DateTime(
			$registration->getStartLocalTimestamp(),
			$registration->getTimezone()
		);
		$endDateTime = new DateTime(
			$registration->getEndLocalTimestamp(),
			$registration->getTimezone()
		);

		$icsEvent = Event::create( $registration->getName() )
			->uniqueIdentifier( $uid )
			->startsAt( $startDateTime )
			->endsAt( $endDateTime )
			->createdAt( $createdAt )
			->url( $pageUrl );

		if ( $participationOptions & EventRegistration::PARTICIPATION_OPTION_IN_PERSON && $address ) {
			$inPersonAddress = $this->eventFormatter->formatAddress(
				$address,
				$this->getJsonLocalizer()->getLangCode()
			);
			if ( $inPersonAddress ) {
				$icsEvent->address( $inPersonAddress );
			}
		}

		// Browsers should be sanitizing the filename in the Content-Disposition header, but it's
		// not a requirement. We'll do this sanitization ourselves to be safe.
		$sanitizedTitle = preg_replace(
			'#[<>:"|?*\\\\/]#', '_', $registration->getName()
		);
		$escapedFilename = rawurlencode( $host . " - " . $sanitizedTitle . ".ics" );
		// We'll provide a fallback filename for browsers that don't support the RFC 5987 encoding.
		// We also want to avoid any issues with non-ASCII characters in the filename, so we'll
		// use a simple format for the fallback.
		// https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/Content-Disposition
		$safeFilename = $host . "-event-" . $id . ".ics";

		$response = $this->getResponseFactory()->create();
		$response->addHeader( ResponseHeaders::CONTENT_TYPE, 'text/calendar; charset=utf-8' );
		$response->addHeader(
			self::HEADER_CONTENT_DISPOSITION,
			"attachment; filename=\"$safeFilename\"; filename*=UTF-8''$escapedFilename;"
		);
		$response->setStatus( 200 );
		$response->setBody(
			new StringStream(
				Calendar::create( $calendarName )
					->productIdentifier( self::PRODUCT_IDENTIFIER )
					->event(
						$this->maybeAddSensitiveDataToEvent(
							$registration,
							$icsEvent
						)
					)
					->get()
			)
		);
		return $response;
	}

	/**
	 * Conditionally adds sensitive data (URLs) to the response, same as in the UI (see
	 * {@link EventDetailsModule::getInfoColumn})
	 */
	private function maybeAddSensitiveDataToEvent(
		ExistingEventRegistration $registration,
		Event $icsEvent,
	): Event {
		$performer = $this->getAuthority();
		if ( !$this->permissionChecker->userCanViewSensitiveEventData( $performer ) ) {
			return $icsEvent;
		}

		try {
			$centralUser = $this->centralUserLookup->newFromAuthority( $this->getAuthority() );
		} catch ( UserNotGlobalException ) {
			return $icsEvent;
		}

		$eventID = $registration->getID();
		if (
			!$this->participantsStore->userParticipatesInEvent( $eventID, $centralUser, true ) &&
			$this->organizersStore->getEventOrganizer( $eventID, $centralUser ) === null
		) {
			return $icsEvent;
		}

		$meetingURL = $registration->getMeetingURL();
		$chatURL = $registration->getChatURL();

		if ( !$meetingURL && !$chatURL ) {
			return $icsEvent;
		}

		$meetingUrlLabel = $this->getJsonLocalizer()->getFormattedMessage(
			new MessageValue( 'campaignevents-calendar-meeting-url-label' )
		);
		$chatUrlLabel = $this->getJsonLocalizer()->getFormattedMessage(
			new MessageValue( 'campaignevents-calendar-chat-url-label' )
		);

		if ( $meetingURL ) {
			$icsEvent->appendProperty(
				TextProperty::create( 'CONFERENCE', $meetingURL )
					->addParameters( [
						Parameter::create( 'VALUE', 'URI' ),
						Parameter::create( 'LABEL', $this->getJsonLocalizer()->getFormattedMessage(
							new MessageValue( 'campaignevents-calendar-meeting-url-label' )
						) )
					] )
			);
		}
		if ( $chatURL ) {
			$icsEvent->appendProperty(
				TextProperty::create( 'CONFERENCE', $chatURL )
					->addParameters( [
						Parameter::create( 'VALUE', 'URI' ),
						Parameter::create( 'LABEL', $this->getJsonLocalizer()->getFormattedMessage(
							new MessageValue( 'campaignevents-calendar-chat-url-label' )
						) )
					] )
			);
		}

		$description = $this->eventFormatter->formatHtmlDescriptionForCalendar(
			$meetingUrlLabel, $meetingURL, $chatUrlLabel, $chatURL
		);
		$plainDescription = $this->eventFormatter->formatPlaintextDescriptionForCalendar(
			$meetingUrlLabel, $meetingURL, $chatUrlLabel, $chatURL
		);

		// Can't use `->description` here since it doesn't support providing an alternate
		// representation of the description (`text/html`).
		$icsEvent->appendProperty(
			TextProperty::create( 'DESCRIPTION', $plainDescription )
				->addParameter(
					Parameter::create(
						'ALTREP',
						'"data:text/html,' . rawurlencode( $description ) . '"',
						// Disable escaping otherwise the percent signs will be double-encoded.
						true
					)
				)
		);

		return $icsEvent;
	}

	/**
	 * Provide a Last-Modified header based on the last edit timestamp of the event registration.
	 * This allows browser-level caching.
	 */
	protected function getLastModified(): ?string {
		$eventId = $this->getValidatedParams()[ 'id' ];
		try {
			$registration = $this->eventLookup->getEventByID( $eventId );
			return $registration->getLastEditTimestamp();
		} catch ( EventNotFoundException ) {
			return null;
		}
	}

	/**
	 * Provide a Last-Modified header based on the last edit timestamp of the event registration.
	 * This allows browser-level caching.
	 */
	protected function getETag(): ?string {
		$eventId = $this->getValidatedParams()[ 'id' ];
		try {
			$registration = $this->eventLookup->getEventByID( $eventId );
			return '"' . hash(
				'sha256',
					$registration->getID()
					. "\n"
					. $registration->getPage()->getNamespace()
					. "\n"
					. $registration->getPage()->getDBkey()
					. "\n"
					. $registration->getLastEditTimestamp()
				) . '"';
		} catch ( EventNotFoundException ) {
			return null;
		}
	}

	/**
	 * @inheritDoc
	 * @return array<string, mixed>
	 * @codeCoverageIgnore Used in OpenAPI spec generation
	 */
	protected function generateResponseSpec( string $method ): array {
		$spec = parent::generateResponseSpec( $method );
		$spec['404'] = [ 'description' => $this->getJsonLocalizer()->getFormattedMessage(
			new MessageValue( 'campaignevents-rest-response-registration-not-found' )
		) ];
		return $spec;
	}
}
