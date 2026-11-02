<?php

declare( strict_types=1 );

namespace MediaWiki\Extension\CampaignEvents\Tests\Unit\Formatters;

use Generator;
use InvalidArgumentException;
use MediaWiki\Extension\CampaignEvents\Address\Address;
use MediaWiki\Extension\CampaignEvents\Address\CountryProvider;
use MediaWiki\Extension\CampaignEvents\Formatters\EventFormatter;
use MediaWikiUnitTestCase;

/**
 * @covers \MediaWiki\Extension\CampaignEvents\Formatters\EventFormatter
 */
class EventFormatterTest extends MediaWikiUnitTestCase {
	private const NO_ADDRESS_MESSAGE_KEY = 'campaignevents-event-details-venue-not-available';
	private const TEST_COUNTRY_NAMES = [
		'en' => [
			'FR' => 'France',
		],
		'it' => [
			'FR' => 'Francia',
		],
	];

	private function getFormatter(): EventFormatter {
		$countryProvider = $this->createMock( CountryProvider::class );
		$countryProvider->method( 'getCountryName' )
			->willReturnCallback( static function ( string $countryCode, string $languageCode ) {
				return self::TEST_COUNTRY_NAMES[$languageCode][$countryCode] ??
					throw new InvalidArgumentException( "Invalid codes: $languageCode, $countryCode" );
			} );
		return new EventFormatter( $countryProvider );
	}

	/** @dataProvider provideFormatAddress */
	public function testFormatAddress(
		Address $address,
		string $expected,
		?string $messageKey = null,
		string $languageCode = 'en',
		string $separator = "\n",
	) {
		$formatter = $this->getFormatter();
		$this->assertSame(
			$expected,
			$formatter->formatAddress(
				$address,
				$languageCode,
				$messageKey,
				$separator
			)
		);
	}

	public static function provideFormatAddress(): Generator {
		$address = 'Some address';
		$countryCode = 'FR';
		$countryEnglish = self::TEST_COUNTRY_NAMES['en'][$countryCode];
		$countryItalian = self::TEST_COUNTRY_NAMES['it'][$countryCode];
		$noAddressMessageKey = self::NO_ADDRESS_MESSAGE_KEY;

		yield 'Country code, no address' => [
			new Address( null, $countryCode ),
			"$countryEnglish\n$noAddressMessageKey",
			$noAddressMessageKey
		];
		yield 'Address and country code' => [
			new Address( $address, $countryCode ),
			"$address\n$countryEnglish",
		];

		yield 'Full address, different language' => [
			new Address( $address, $countryCode ),
			"$address\n$countryItalian",
			$noAddressMessageKey,
			'it',
		];

		yield 'Country code, no address, no fallback' => [
			new Address( null, $countryCode ),
			"$countryEnglish",
		];

		yield 'Multi-line address and country code' => [
			new Address( "Line 1\nLine 2", $countryCode ),
			"Line 1\nLine 2\n$countryEnglish",
		];

		yield 'Address and country code, custom separator' => [
			new Address( $address, $countryCode ),
			"$address, $countryEnglish",
			null,
			'en',
			', ',
		];

		yield 'Multi-line address and country code, custom separator' => [
			new Address( "Line 1\nLine 2", $countryCode ),
			"Line 1, Line 2, $countryEnglish",
			null,
			'en',
			', ',
		];

		yield 'Country code, no address, custom separator' => [
			new Address( null, $countryCode ),
			"$countryEnglish | $noAddressMessageKey",
			$noAddressMessageKey,
			'en',
			' | ',
		];
	}

	/** @dataProvider provideFormatPlaintextDescriptionForCalendar */
	public function testFormatPlaintextDescriptionForCalendar(
		?string $meetingURL,
		?string $chatURL,
		string $expected
	) {
		$formatter = $this->getFormatter();
		$this->assertSame(
			$expected,
			$formatter->formatPlaintextDescriptionForCalendar(
				'Meeting URL:',
				$meetingURL,
				'Chat URL:',
				$chatURL
			)
		);
	}

	public static function provideFormatPlaintextDescriptionForCalendar(): Generator {
		yield 'Both URLs' => [
			'https://meeting.example',
			'https://chat.example',
			"Meeting URL:\nhttps://meeting.example\n\nChat URL:\nhttps://chat.example",
		];
		yield 'Meeting URL only' => [
			'https://meeting.example',
			null,
			"Meeting URL:\nhttps://meeting.example",
		];
		yield 'Chat URL only' => [
			null,
			'https://chat.example',
			"Chat URL:\nhttps://chat.example",
		];
		yield 'No URLs' => [
			null,
			null,
			'',
		];
	}

	/** @dataProvider provideFormatHtmlDescriptionForCalendar */
	public function testFormatHtmlDescriptionForCalendar(
		?string $meetingURL,
		?string $chatURL,
		string $expected
	) {
		$formatter = $this->getFormatter();
		$this->assertSame(
			$expected,
			$formatter->formatHtmlDescriptionForCalendar(
				'Meeting URL:',
				$meetingURL,
				'Chat URL:',
				$chatURL
			)
		);
	}

	public static function provideFormatHtmlDescriptionForCalendar(): Generator {
		yield 'Both URLs' => [
			'https://meeting.example',
			'https://chat.example',
			'<b>Meeting URL:</b><br><a href="https://meeting.example" target="_blank">https://meeting.example</a>'
				. '<br><br>'
				. '<b>Chat URL:</b><br><a href="https://chat.example" target="_blank">https://chat.example</a>',
		];
		yield 'Meeting URL only' => [
			'https://meeting.example',
			null,
			'<b>Meeting URL:</b><br><a href="https://meeting.example" target="_blank">https://meeting.example</a>',
		];
		yield 'Chat URL only' => [
			null,
			'https://chat.example',
			'<b>Chat URL:</b><br><a href="https://chat.example" target="_blank">https://chat.example</a>',
		];
		yield 'No URLs' => [
			null,
			null,
			'',
		];
		yield 'URL with special characters is escaped' => [
			'https://meeting.example/?a=1&b="2"',
			null,
			'<b>Meeting URL:</b><br><a href="https://meeting.example/?a=1&amp;b=&quot;2&quot;" target="_blank">'
				. 'https://meeting.example/?a=1&amp;b="2"</a>',
		];
	}
}
