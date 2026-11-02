<?php

declare( strict_types=1 );

namespace MediaWiki\Extension\CampaignEvents\Tests\Unit\Calendars;

use DateTimeZone;
use Generator;
use InvalidArgumentException;
use MediaWiki\Extension\CampaignEvents\Address\Address;
use MediaWiki\Extension\CampaignEvents\Address\CountryProvider;
use MediaWiki\Extension\CampaignEvents\Calendars\GoogleCalendarIntegration;
use MediaWiki\Extension\CampaignEvents\Event\EventRegistration;
use MediaWiki\Extension\CampaignEvents\Event\EventTypesRegistry;
use MediaWiki\Extension\CampaignEvents\Event\ExistingEventRegistration;
use MediaWiki\Extension\CampaignEvents\Formatters\EventFormatter;
use MediaWiki\Extension\CampaignEvents\MWEntity\MWPageProxy;
use MediaWiki\Page\PageIdentityValue;
use MediaWikiUnitTestCase;
use Wikimedia\Message\ITextFormatter;
use Wikimedia\Message\MessageSpecifier;

/**
 * @covers \MediaWiki\Extension\CampaignEvents\Calendars\GoogleCalendarIntegration
 */
class GoogleCalendarIntegrationTest extends MediaWikiUnitTestCase {
	private const URL_BASE = 'https://calendar.google.com/calendar/render';
	private const MEETING_URL = 'https://meet.example.org';
	private const CHAT_URL = 'https://chat.example.org';
	private const MESSAGES = [
		'campaignevents-calendar-meeting-url-label' => 'Meeting URL:',
		'campaignevents-calendar-chat-url-label' => 'Chat URL:',
		'comma-separator' => ', ',
	];

	private function getIntegration(): GoogleCalendarIntegration {
		return new GoogleCalendarIntegration();
	}

	private function getEventFormatter(): EventFormatter {
		$countryProvider = $this->createMock( CountryProvider::class );
		$countryProvider->method( 'getCountryName' )
			->willReturnCallback( static function ( string $countryCode, string $languageCode ) {
				return [ 'en' => [ 'FR' => 'France' ] ][$languageCode][$countryCode] ??
					throw new InvalidArgumentException( "Invalid codes: $languageCode, $countryCode" );
			} );
		return new EventFormatter( $countryProvider );
	}

	private function getTextFormatter(): ITextFormatter {
		$textFormatter = $this->createMock( ITextFormatter::class );
		$textFormatter->method( 'getLangCode' )->willReturn( 'en' );
		$textFormatter->method( 'format' )
			->willReturnCallback( static function ( MessageSpecifier $message ): string {
				return self::MESSAGES[$message->getKey()] ??
					throw new InvalidArgumentException( "Unknown message: {$message->getKey()}" );
			} );
		return $textFormatter;
	}

	private static function newRegistration(
		DateTimeZone $timezone = new DateTimeZone( 'UTC' ),
		string $startLocalTimestamp = '20220815120000',
		string $endLocalTimestamp = '20220815130000',
		int $participationOptions = EventRegistration::PARTICIPATION_OPTION_IN_PERSON,
		?string $meetingUrl = null,
		?Address $address = null,
		?string $chatURL = null,
	): ExistingEventRegistration {
		$eventPage = new MWPageProxy(
			new PageIdentityValue( 42, NS_PROJECT, 'Name', PageIdentityValue::LOCAL ),
			'Project:Name'
		);
		if ( $participationOptions & EventRegistration::PARTICIPATION_OPTION_IN_PERSON ) {
			$address ??= new Address( 'My address 123', 'FR' );
		}
		if ( $participationOptions & EventRegistration::PARTICIPATION_OPTION_ONLINE ) {
			$meetingUrl ??= self::MEETING_URL;
		}
		return new ExistingEventRegistration(
			42,
			'Event name',
			$eventPage,
			EventRegistration::STATUS_OPEN,
			$timezone,
			$startLocalTimestamp,
			$endLocalTimestamp,
			[ EventTypesRegistry::EVENT_TYPE_OTHER ],
			[ 'awiki' ],
			[],
			$participationOptions,
			$meetingUrl,
			$address,
			$chatURL,
			false,
			false,
			null,
			[],
			[],
			'1650000000',
			'1651000000',
			null
		);
	}

	/**
	 * @return array<string,string> The query parameters of the URL, decoded
	 */
	private function getQueryParams( string $url ): array {
		$this->assertSame( self::URL_BASE, strtok( $url, '?' ), 'base URL' );
		parse_str( (string)parse_url( $url, PHP_URL_QUERY ), $params );
		return $params;
	}

	public function testGetCalendarName() {
		$this->assertSame( 'google', $this->getIntegration()->getCalendarName() );
	}

	/**
	 * @dataProvider provideEventCalendarUrl
	 */
	public function testGetEventCalendarUrl(
		ExistingEventRegistration $event,
		bool $includePrivateData,
		array $expectedQuery
	) {
		$url = $this->getIntegration()->getEventCalendarUrl(
			$event,
			$this->getEventFormatter(),
			$this->getTextFormatter(),
			$includePrivateData
		);
		$this->assertArrayEquals( $expectedQuery, $this->getQueryParams( $url ) );
	}

	public static function provideEventCalendarUrl(): Generator {
		$baseQuery = [
			'action' => 'TEMPLATE',
			'text' => 'Event name',
			'dates' => '20220815T120000Z/20220815T130000Z'
		];
		$meetingHtml = '<b>Meeting URL:</b><br><a href="' . self::MEETING_URL . '" target="_blank">'
			. self::MEETING_URL . '</a>';
		$chatHtml = '<b>Chat URL:</b><br><a href="' . self::CHAT_URL . '" target="_blank">'
			. self::CHAT_URL . '</a>';

		yield 'Public data, named timezone is passed as ctz' => [
			self::newRegistration(
				timezone: new DateTimeZone( 'Europe/Rome' ),
				// Local times are UTC+2 in summer, so these are 12:00 and 13:00 UTC.
				startLocalTimestamp: '20220815140000',
				endLocalTimestamp: '20220815150000',
			),
			false,
			$baseQuery + [ 'location' => 'My address 123, France', 'ctz' => 'Europe/Rome' ],
		];

		yield 'Public data, fixed offset timezone is not passed as ctz' => [
			self::newRegistration(
				timezone: new DateTimeZone( '+02:00' ),
				startLocalTimestamp: '20220815140000',
				endLocalTimestamp: '20220815150000',
			),
			false,
			$baseQuery + [ 'location' => 'My address 123, France' ],
		];

		yield 'Public data, single-line address' => [
			self::newRegistration(
				address: new Address( 'Some address', 'FR' )
			),
			false,
			$baseQuery + [ 'location' => 'Some address, France' ],
		];

		yield 'Public data, multi-line address' => [
			self::newRegistration(
				address: new Address( "Line 1\nLine 2", 'FR' )
			),
			false,
			$baseQuery + [ 'location' => 'Line 1, Line 2, France' ],
		];

		yield 'Public data, country only' => [
			self::newRegistration(
				address: new Address( null, 'FR' )
			),
			false,
			$baseQuery + [ 'location' => 'France' ],
		];

		yield 'Private data, meeting and chat URLs' => [
			self::newRegistration(
				participationOptions: EventRegistration::PARTICIPATION_OPTION_ONLINE,
				meetingUrl: self::MEETING_URL,
				address: null,
				chatURL: self::CHAT_URL
			),
			true,
			$baseQuery + [ 'details' => "$meetingHtml<br><br>$chatHtml" ],
		];

		yield 'Private data, meeting URL only' => [
			self::newRegistration(
				participationOptions: EventRegistration::PARTICIPATION_OPTION_ONLINE,
				meetingUrl: self::MEETING_URL
			),
			true,
			$baseQuery + [ 'details' => $meetingHtml ],
		];

		yield 'Private data, chat URL only' => [
			self::newRegistration(
				chatURL: self::CHAT_URL
			),
			true,
			$baseQuery + [ 'location' => 'My address 123, France', 'details' => $chatHtml ],
		];

		yield 'Private data, no URLs' => [
			self::newRegistration(),
			true,
			$baseQuery + [ 'location' => 'My address 123, France' ],
		];

		yield 'Public data hides meeting and chat URLs' => [
			self::newRegistration(
				participationOptions: EventRegistration::PARTICIPATION_OPTION_ONLINE_AND_IN_PERSON,
				meetingUrl: self::MEETING_URL,
				chatURL: self::CHAT_URL
			),
			false,
			$baseQuery + [ 'location' => 'My address 123, France' ],
		];

		yield 'Private data, everything combined' => [
			self::newRegistration(
				timezone: new DateTimeZone( 'Europe/Rome' ),
				startLocalTimestamp: '20220815140000',
				endLocalTimestamp: '20220815150000',
				participationOptions: 1,
				meetingUrl: self::MEETING_URL,
				address: new Address( 'Some address', 'FR' ),
				chatURL: self::CHAT_URL,
			),
			true,
			$baseQuery + [
				'ctz' => 'Europe/Rome',
				'location' => 'Some address, France',
				'details' => "$meetingHtml<br><br>$chatHtml",
			],
		];
	}
}
