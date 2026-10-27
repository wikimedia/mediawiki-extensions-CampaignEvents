<?php

declare( strict_types=1 );

namespace MediaWiki\Extension\CampaignEvents\Tests\Unit\Rest;

use DateTimeZone;
use MediaWiki\Config\Config;
use MediaWiki\DAO\WikiAwareEntity;
use MediaWiki\Extension\CampaignEvents\Address\Address;
use MediaWiki\Extension\CampaignEvents\Event\EventRegistration;
use MediaWiki\Extension\CampaignEvents\Event\EventTypesRegistry;
use MediaWiki\Extension\CampaignEvents\Event\ExistingEventRegistration;
use MediaWiki\Extension\CampaignEvents\Event\Store\EventNotFoundException;
use MediaWiki\Extension\CampaignEvents\Event\Store\IEventLookup;
use MediaWiki\Extension\CampaignEvents\EventGoal\EventGoal;
use MediaWiki\Extension\CampaignEvents\EventGoal\EventGoalMetric;
use MediaWiki\Extension\CampaignEvents\EventGoal\EventGoalMetricType;
use MediaWiki\Extension\CampaignEvents\Formatters\EventFormatter;
use MediaWiki\Extension\CampaignEvents\MWEntity\CampaignsCentralUserLookup;
use MediaWiki\Extension\CampaignEvents\MWEntity\CentralUser;
use MediaWiki\Extension\CampaignEvents\MWEntity\MWPageProxy;
use MediaWiki\Extension\CampaignEvents\MWEntity\PageURLResolver;
use MediaWiki\Extension\CampaignEvents\MWEntity\UserNotGlobalException;
use MediaWiki\Extension\CampaignEvents\Organizers\Organizer;
use MediaWiki\Extension\CampaignEvents\Organizers\OrganizersStore;
use MediaWiki\Extension\CampaignEvents\Participants\ParticipantsStore;
use MediaWiki\Extension\CampaignEvents\Permissions\PermissionChecker;
use MediaWiki\Extension\CampaignEvents\Rest\GetEventRegistrationIcsHandler;
use MediaWiki\MainConfigNames;
use MediaWiki\Page\PageIdentityValue;
use MediaWiki\Rest\LocalizedHttpException;
use MediaWiki\Rest\RequestData;
use MediaWiki\Rest\ResponseInterface;
use MediaWiki\Tests\Rest\Handler\HandlerTestTrait;
use MediaWikiUnitTestCase;
use Wikimedia\Timestamp\TimestampFormat as TS;

/**
 * @group Test
 * @covers \MediaWiki\Extension\CampaignEvents\Rest\GetEventRegistrationIcsHandler
 * @covers \MediaWiki\Extension\CampaignEvents\Rest\EventIDParamTrait
 */
class GetEventRegistrationIcsHandlerTest extends MediaWikiUnitTestCase {
	use HandlerTestTrait;

	private const REQ_DATA = [
		'pathParams' => [ 'id' => 42 ]
	];

	private const SERVER_NAME = 'example.org';
	private const EVENT_PAGE_URL = 'https://example.org/wiki/Project:Some_name';
	private const MEETING_URL = 'https://meeting-url.example.org';
	private const CHAT_URL = 'https://some-chat.example.org';
	private const HTML_DESCRIPTION = '<b>Meeting URL</b><br><a href="' . self::MEETING_URL . '">Meeting URL</a>';
	private const PLAIN_DESCRIPTION = 'Meeting URL: ' . self::MEETING_URL;
	private const FORMATTED_ADDRESS = "My address 123\nFrance";

	private function newHandler(
		?Config $config = null,
		?IEventLookup $eventLookup = null,
		?PermissionChecker $permissionChecker = null,
		?CampaignsCentralUserLookup $centralUserLookup = null,
		?OrganizersStore $organizersStore = null,
		?ParticipantsStore $participantsStore = null,
		?EventFormatter $eventFormatter = null,
	): GetEventRegistrationIcsHandler {
		if ( !$config ) {
			$config = $this->createMock( Config::class );
			$config->method( 'get' )->willReturnCallback(
				function ( string $key ) {
					return match ( $key ) {
						MainConfigNames::ServerName => self::SERVER_NAME,
						default => $this->fail( "Unexpected config key: $key" ),
					};
				}
			);
		}
		if ( !$permissionChecker ) {
			$permissionChecker = $this->createMock( PermissionChecker::class );
			$permissionChecker->method( 'userCanViewSensitiveEventData' )->willReturn( true );
		}
		if ( !$centralUserLookup ) {
			$centralUserLookup = $this->createMock( CampaignsCentralUserLookup::class );
			$centralUserLookup->method( 'newFromAuthority' )->willReturn( new CentralUser( 234 ) );
		}
		if ( !$organizersStore ) {
			$organizersStore = $this->createMock( OrganizersStore::class );
			$organizersStore->method( 'getEventOrganizer' )->willReturn( $this->createMock( Organizer::class ) );
		}
		if ( !$eventFormatter ) {
			$eventFormatter = $this->createMock( EventFormatter::class );
			$eventFormatter->method( 'formatAddress' )->willReturn( self::FORMATTED_ADDRESS );
			$eventFormatter->method( 'formatHtmlDescriptionForCalendar' )->willReturn( self::HTML_DESCRIPTION );
			$eventFormatter->method( 'formatPlaintextDescriptionForCalendar' )->willReturn( self::PLAIN_DESCRIPTION );
		}
		$pageURLResolver = $this->createMock( PageURLResolver::class );
		$pageURLResolver->method( 'getCanonicalUrl' )->willReturn( self::EVENT_PAGE_URL );

		return new GetEventRegistrationIcsHandler(
			$config,
			$eventLookup ?? $this->createMock( IEventLookup::class ),
			$permissionChecker,
			$centralUserLookup,
			$organizersStore,
			$participantsStore ?? $this->createMock( ParticipantsStore::class ),
			$pageURLResolver,
			$eventFormatter,
		);
	}

	private function newRegistration(
		?string $meetingURL = self::MEETING_URL,
		?string $chatURL = self::CHAT_URL,
		int $participationOptions = EventRegistration::PARTICIPATION_OPTION_ONLINE
			| EventRegistration::PARTICIPATION_OPTION_IN_PERSON,
	): ExistingEventRegistration {
		$eventPageStr = 'Project:Some name';
		$eventPage = new MWPageProxy(
			new PageIdentityValue( 1, NS_PROJECT, 'Some_name', WikiAwareEntity::LOCAL ),
			$eventPageStr
		);
		return new ExistingEventRegistration(
			42,
			'Some name',
			$eventPage,
			EventRegistration::STATUS_OPEN,
			new DateTimeZone( 'UTC' ),
			wfTimestamp( TS::MW, '20220220200220' ),
			wfTimestamp( TS::MW, '20220220200222' ),
			[ EventTypesRegistry::EVENT_TYPE_OTHER ],
			[ 'awiki', 'bwiki' ],
			[ 'atopic', 'btopic' ],
			$participationOptions,
			$meetingURL,
			new Address( 'My address 123', 'FR' ),
			$chatURL,
			false,
			true,
			new EventGoal(
				EventGoal::OPERATOR_AND,
				[ new EventGoalMetric( EventGoalMetricType::from( 'total_edits' ), 500 ) ]
			),
			[],
			[],
			'1646000000',
			'1646000000',
			null
		);
	}

	/**
	 * Executes the handler and returns the ICS body, with RFC 5545 line folding undone so that
	 * property lines can be matched as a whole.
	 */
	private function executeHandlerAndGetIcs( GetEventRegistrationIcsHandler $handler ): string {
		$response = $this->executeHandler( $handler, new RequestData( self::REQ_DATA ) );
		$this->assertHeaders( $response );
		$this->assertSame( 200, $response->getStatusCode() );
		return str_replace( "\r\n ", '', (string)$response->getBody() );
	}

	private function assertHeaders( ResponseInterface $response ) {
		$this->assertSame(
			'text/calendar; charset=utf-8',
			$response->getHeaderLine( 'Content-Type' ) );
		$this->assertSame(
			'Sun, 27 Feb 2022 22:13:20 GMT',
			$response->getHeaderLine( 'Last-Modified' ) );
		// Quotes are part of the ETag value
		// https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/ETag
		$this->assertSame(
			'"' . hash(
				'sha256',
				<<<EOL
				42
				4
				Some_name
				1646000000
				EOL
			) . '"',
			$response->getHeaderLine( 'ETag' ) );
		$this->assertSame(
			'attachment; filename="'
			. self::SERVER_NAME
			. '-event-42.ics"; filename*=UTF-8\'\''
			// colon gets substituted with an underscore for filename sanitization
			. rawurlencode( self::SERVER_NAME . " - Some name.ics" )
			. ';',
			$response->getHeaderLine( 'Content-Disposition' )
		);
	}

	public function testRun() {
		$eventLookup = $this->createMock( IEventLookup::class );
		$eventLookup->expects( $this->exactly( 3 ) )
			->method( 'getEventByID' )
			->willReturn( $this->newRegistration() );

		$eventFormatter = $this->createMock( EventFormatter::class );
		$eventFormatter->expects( $this->once() )
			->method( 'formatHtmlDescriptionForCalendar' )
			->with( $this->anything(), self::MEETING_URL, $this->anything(), self::CHAT_URL )
			->willReturn( self::HTML_DESCRIPTION );
		$eventFormatter->expects( $this->once() )
			->method( 'formatPlaintextDescriptionForCalendar' )
			->with( $this->anything(), self::MEETING_URL, $this->anything(), self::CHAT_URL )
			->willReturn( self::PLAIN_DESCRIPTION );

		$handler = $this->newHandler(
			eventLookup: $eventLookup,
			eventFormatter: $eventFormatter
		);
		$ics = $this->executeHandlerAndGetIcs( $handler );

		$this->assertStringContainsString( 'DESCRIPTION;ALTREP=', $ics );
		$this->assertStringContainsString( '":' . self::PLAIN_DESCRIPTION . "\r\n", $ics );
		$this->assertStringContainsString( 'BEGIN:VCALENDAR', $ics );
		$this->assertStringContainsString( 'PRODID:-//MediaWiki//NONSGML CampaignEvents//EN', $ics );
		$this->assertStringContainsString( 'BEGIN:VEVENT', $ics );
		$this->assertStringContainsString( 'UID:mw-campaign-events-42@example.org', $ics );
		$this->assertStringContainsString( 'SUMMARY:Some name', $ics );
		$this->assertStringContainsString( 'URL:' . self::EVENT_PAGE_URL, $ics );
		$this->assertStringContainsString( 'DTSTART', $ics );
		$this->assertStringContainsString( '20220220T200220', $ics );
		$this->assertStringContainsString( 'DTEND', $ics );
		$this->assertStringContainsString( '20220220T200222', $ics );
		$this->assertStringContainsString( 'END:VEVENT', $ics );
		$this->assertStringContainsString( 'END:VCALENDAR', $ics );
	}

	public function testRun__invalidEvent() {
		$eventLookup = $this->createMock( IEventLookup::class );
		$eventLookup->expects( $this->once() )
			->method( 'getEventByID' )
			->willThrowException( $this->createMock( EventNotFoundException::class ) );
		$handler = $this->newHandler( eventLookup: $eventLookup );
		try {
			$this->executeHandler( $handler, new RequestData( self::REQ_DATA ) );
			$this->fail( 'No exception thrown' );
		} catch ( LocalizedHttpException $e ) {
			$this->assertSame(
				'campaignevents-rest-event-not-found',
				$e->getMessageValue()->getKey()
			);
			$this->assertSame( 404, $e->getCode() );
		}
	}

	public function testRun__deletedEvent() {
		$deletedEvent = $this->createMock( ExistingEventRegistration::class );
		$deletedEvent->method( 'getDeletionTimestamp' )->willReturn( '1654000000' );
		$eventLookup = $this->createMock( IEventLookup::class );
		$eventLookup->expects( $this->once() )->method( 'getEventByID' )->willReturn( $deletedEvent );
		$handler = $this->newHandler( eventLookup: $eventLookup );
		try {
			$this->executeHandler( $handler, new RequestData( self::REQ_DATA ) );
			$this->fail( 'No exception thrown' );
		} catch ( LocalizedHttpException $e ) {
			$this->assertSame(
				'campaignevents-rest-get-registration-deleted',
				$e->getMessageValue()->getKey()
			);
			$this->assertSame( 404, $e->getCode() );
		}
	}

	/** @dataProvider provideRunLocation */
	public function testRun__location(
		int $participationOptions,
		?string $formattedAddress,
		?string $expectedLocation,
	) {
		$eventLookup = $this->createMock( IEventLookup::class );
		$eventLookup->expects( $this->exactly( 3 ) )
			->method( 'getEventByID' )
			->willReturn( $this->newRegistration( participationOptions: $participationOptions ) );

		$isInPerson = (bool)( $participationOptions & EventRegistration::PARTICIPATION_OPTION_IN_PERSON );
		$eventFormatter = $this->createMock( EventFormatter::class );
		$eventFormatter->expects( $isInPerson ? $this->once() : $this->never() )
			->method( 'formatAddress' )
			->with( $this->isInstanceOf( Address::class ) )
			->willReturn( $formattedAddress ?? '' );

		$handler = $this->newHandler(
			eventLookup: $eventLookup,
			eventFormatter: $eventFormatter
		);
		$ics = $this->executeHandlerAndGetIcs( $handler );

		if ( $expectedLocation === null ) {
			$this->assertStringNotContainsString( 'LOCATION', $ics );
		} else {
			$this->assertStringContainsString( 'LOCATION:' . $expectedLocation, $ics );
		}
	}

	public static function provideRunLocation() {
		yield 'Online only' => [
			EventRegistration::PARTICIPATION_OPTION_ONLINE,
			null,
			null,
		];
		yield 'In person with formatted address' => [
			EventRegistration::PARTICIPATION_OPTION_IN_PERSON,
			"My address 123\nFrance",
			'My address 123\nFrance',
		];
		yield 'In person, formatter returns no address' => [
			EventRegistration::PARTICIPATION_OPTION_IN_PERSON,
			'',
			null,
		];
	}

	/** @dataProvider provideRunSensitiveData */
	public function testRun__sensitiveData(
		bool $canViewSensitiveData,
		bool $hasGlobalAccount,
		bool $isOrganizer,
		bool $isParticipant,
		bool $hasURLs,
		bool $expectsConferenceProperties,
	) {
		$event = $this->newRegistration(
			meetingURL: $hasURLs ? self::MEETING_URL : null,
			chatURL: $hasURLs ? self::CHAT_URL : null,
		);
		$eventLookup = $this->createMock( IEventLookup::class );
		$eventLookup->expects( $this->atLeastOnce() )->method( 'getEventByID' )->willReturn( $event );

		$permissionChecker = $this->createMock( PermissionChecker::class );
		$permissionChecker->method( 'userCanViewSensitiveEventData' )->willReturn( $canViewSensitiveData );

		$centralUserLookup = $this->createMock( CampaignsCentralUserLookup::class );
		if ( $hasGlobalAccount ) {
			$centralUserLookup->method( 'newFromAuthority' )->willReturn( new CentralUser( 234 ) );
		} else {
			$centralUserLookup->method( 'newFromAuthority' )->willThrowException( new UserNotGlobalException( 234 ) );
		}

		$organizersStore = $this->createMock( OrganizersStore::class );
		$organizersStore->method( 'getEventOrganizer' )
			->willReturn( $isOrganizer ? $this->createMock( Organizer::class ) : null );

		$participantsStore = $this->createMock( ParticipantsStore::class );
		$participantsStore->method( 'userParticipatesInEvent' )->willReturn( $isParticipant );

		$eventFormatter = $this->createMock( EventFormatter::class );
		$eventFormatter->expects( $expectsConferenceProperties ? $this->once() : $this->never() )
			->method( 'formatHtmlDescriptionForCalendar' )
			->willReturn( self::HTML_DESCRIPTION );
		$eventFormatter->expects( $expectsConferenceProperties ? $this->once() : $this->never() )
			->method( 'formatPlaintextDescriptionForCalendar' )
			->willReturn( self::PLAIN_DESCRIPTION );

		$handler = $this->newHandler(
			null,
			$eventLookup,
			$permissionChecker,
			$centralUserLookup,
			$organizersStore,
			$participantsStore,
			$eventFormatter
		);
		$ics = $this->executeHandlerAndGetIcs( $handler );

		if ( $expectsConferenceProperties ) {
			$this->assertStringContainsString( 'CONFERENCE;VALUE=URI;LABEL=', $ics );
			$this->assertStringContainsString( self::MEETING_URL, $ics, 'Meeting URL' );
			$this->assertStringContainsString( self::CHAT_URL, $ics, 'Chat URL' );
		} else {
			$this->assertStringNotContainsString( 'CONFERENCE', $ics );
			$this->assertStringNotContainsString( self::MEETING_URL, $ics );
			$this->assertStringNotContainsString( self::CHAT_URL, $ics );
		}
	}

	public static function provideRunSensitiveData() {
		$canViewSensitiveData = $hasGlobalAccount = true;
		$cannotViewSensitiveData = $doesNotHaveGlobalAccount = false;
		$isOrganizer = $isParticipant = true;
		$isNotOrganizer = $isNotParticipant = false;
		$hasURLs = true;
		$hasNoURLs = false;

		yield 'User cannot view sensitive data' => [
			$cannotViewSensitiveData,
			$hasGlobalAccount,
			$isOrganizer,
			$isParticipant,
			$hasURLs,
			false
		];
		yield 'User does not have global account' => [
			$canViewSensitiveData,
			$doesNotHaveGlobalAccount,
			$isOrganizer,
			$isParticipant,
			$hasURLs,
			false
		];
		yield 'User is neither participant nor organizer' => [
			$canViewSensitiveData,
			$hasGlobalAccount,
			$isNotOrganizer,
			$isNotParticipant,
			$hasURLs,
			false
		];
		yield 'User is participant but not organizer' => [
			$canViewSensitiveData,
			$hasGlobalAccount,
			$isNotOrganizer,
			$isParticipant,
			$hasURLs,
			true
		];
		yield 'User is organizer but not participant' => [
			$canViewSensitiveData,
			$hasGlobalAccount,
			$isOrganizer,
			$isNotParticipant,
			$hasURLs,
			true
		];
		yield 'User is participant and organizer' => [
			$canViewSensitiveData,
			$hasGlobalAccount,
			$isOrganizer,
			$isParticipant,
			$hasURLs,
			true
		];
		yield 'User is participant and organizer, no URLs set' => [
			$canViewSensitiveData,
			$hasGlobalAccount,
			$isOrganizer,
			$isParticipant,
			$hasNoURLs,
			false
		];
	}
}
