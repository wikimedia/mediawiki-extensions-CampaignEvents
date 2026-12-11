<?php

declare( strict_types=1 );

namespace MediaWiki\Extension\CampaignEvents\Tests\Unit\Calendars;

use DateTimeZone;
use MediaWiki\Config\HashConfig;
use MediaWiki\Config\ServiceOptions;
use MediaWiki\Extension\CampaignEvents\Address\Address;
use MediaWiki\Extension\CampaignEvents\Calendars\IcsCalendarIntegration;
use MediaWiki\Extension\CampaignEvents\Event\EventRegistration;
use MediaWiki\Extension\CampaignEvents\Event\EventTypesRegistry;
use MediaWiki\Extension\CampaignEvents\Event\ExistingEventRegistration;
use MediaWiki\Extension\CampaignEvents\Formatters\EventFormatter;
use MediaWiki\Extension\CampaignEvents\MWEntity\MWPageProxy;
use MediaWiki\MainConfigNames;
use MediaWiki\Page\PageIdentityValue;
use MediaWikiUnitTestCase;
use Wikimedia\Message\ITextFormatter;

/**
 * @covers \MediaWiki\Extension\CampaignEvents\Calendars\IcsCalendarIntegration
 */
class IcsCalendarIntegrationTest extends MediaWikiUnitTestCase {
	private const SERVER = 'https://wiki.example.org';
	private const REST_PATH = '/w/rest.php';

	private function getIntegration(): IcsCalendarIntegration {
		return new IcsCalendarIntegration(
			new ServiceOptions(
				IcsCalendarIntegration::CONSTRUCTOR_OPTIONS,
				new HashConfig( [
					MainConfigNames::CanonicalServer => self::SERVER,
					MainConfigNames::RestPath => self::REST_PATH,
				] )
			)
		);
	}

	private static function makeEvent( int $id = 42 ): ExistingEventRegistration {
		return new ExistingEventRegistration(
			$id,
			'Event name',
			new MWPageProxy(
				new PageIdentityValue( 42, NS_PROJECT, 'Name', PageIdentityValue::LOCAL ),
				'Project:Name'
			),
			EventRegistration::STATUS_OPEN,
			new DateTimeZone( 'UTC' ),
			'20220815120000',
			'20220815130000',
			[ EventTypesRegistry::EVENT_TYPE_OTHER ],
			[ 'awiki' ],
			[],
			EventRegistration::PARTICIPATION_OPTION_ONLINE_AND_IN_PERSON,
			'https://meeting-url.example.org',
			new Address( 'My address 123', 'FR' ),
			null,
			false,
			false,
			null,
			[],
			[],
			'1650000000',
			'1651000000',
			null,
		);
	}

	public function testGetCalendarName() {
		$this->assertSame( 'ics', $this->getIntegration()->getCalendarName() );
	}

	/**
	 * The URL points to the REST endpoint for the event and does not depend on whether private data
	 * is requested, since the ICS file is generated server-side.
	 *
	 * @dataProvider provideEventCalendarUrl
	 */
	public function testGetEventCalendarUrl( int $eventID, bool $includePrivateData ) {
		$this->assertSame(
			self::SERVER . self::REST_PATH . "/campaignevents/v0/event_registration/$eventID/event.ics",
			$this->getIntegration()->getEventCalendarUrl(
				self::makeEvent( $eventID ),
				$this->createMock( EventFormatter::class ),
				$this->createMock( ITextFormatter::class ),
				$includePrivateData
			)
		);
	}

	public static function provideEventCalendarUrl(): array {
		return [
			'Public data only' => [ 42, false ],
			'Private data included' => [ 42, true ],
			'Different event ID' => [ 7, false ],
		];
	}
}
