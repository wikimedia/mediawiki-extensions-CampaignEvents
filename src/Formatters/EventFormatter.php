<?php

declare( strict_types=1 );
namespace MediaWiki\Extension\CampaignEvents\Formatters;

use MediaWiki\Extension\CampaignEvents\Address\Address;
use MediaWiki\Extension\CampaignEvents\Address\CountryProvider;
use MediaWiki\Extension\CampaignEvents\Event\EventRegistration;
use MediaWiki\Extension\CampaignEvents\MWEntity\WikiLookup;
use MediaWiki\Extension\CampaignEvents\Special\SpecialEventDetails;
use MediaWiki\Html\Html;
use MediaWiki\Language\Language;
use MediaWiki\Linker\LinkRenderer;
use MediaWiki\SpecialPage\SpecialPage;
use MediaWiki\WikiMap\WikiMap;
use OOUI\HtmlSnippet;
use Wikimedia\Message\ITextFormatter;
use Wikimedia\Message\MessageValue;

/**
 * To make UI code more DRY, all display formatting logic will be moved to this class.
 * For this patch, only wiki display code has been implemented here, but this will change in future patches.
 * TODO: Add formatting logic for Organizers, Timezones, Participants etc
 */
class EventFormatter {
	public const SERVICE_NAME = 'CampaignEventsEventFormatter';

	public const DISPLAYED_WIKI_COUNT = 3;

	public function __construct(
		private readonly CountryProvider $countryProvider,
	) {
	}

	public function formatWikis(
		EventRegistration $event,
		ITextFormatter $messageFormatter,
		WikiLookup $wikiLookup,
		Language $language,
		LinkRenderer $linkRenderer,
		string $allWikisMessage,
		string $moreWikisMessage
	): HtmlSnippet|string {
		$wikis = $event->getWikis();
		if ( $wikis === EventRegistration::ALL_WIKIS ) {
			return $messageFormatter->format( MessageValue::new( $allWikisMessage ) );
		}
		$currentWikiId = WikiMap::getCurrentWikiId();
		$curWikiKey = array_search( $currentWikiId, $wikis, true );
		if ( $curWikiKey !== false ) {
			unset( $wikis[$curWikiKey] );
			array_unshift( $wikis, $currentWikiId );
		}
		$displayedWikiNames = $wikiLookup->getLocalizedNames(
			array_slice( $wikis, 0, self::DISPLAYED_WIKI_COUNT )
		);
		$wikiCount = count( $wikis );
		$escapedWikiNames = [];
		foreach ( $displayedWikiNames as $name ) {
			$escapedWikiNames[] = htmlspecialchars( $name );
		}
		if ( $wikiCount > self::DISPLAYED_WIKI_COUNT ) {
			$escapedWikiNames[] = $linkRenderer->makeKnownLink(
				SpecialPage::getTitleFor( SpecialEventDetails::PAGE_NAME, (string)$event->getID() ),
				$messageFormatter->format( MessageValue::new( $moreWikisMessage )
					->numParams( $wikiCount - self::DISPLAYED_WIKI_COUNT )
				)
			);
		}
		return new HtmlSnippet( $language->listToText( $escapedWikiNames ) );
	}

	public function formatAddress(
		Address $address,
		string $languageCode,
		?string $noAddressMsg = null,
		string $separator = "\n"
	): string {
		$countryString = $this->countryProvider->getCountryName( $address->getCountryCode(), $languageCode );
		$addressWithoutCountry = $address->getAddressWithoutCountry();
		if ( $addressWithoutCountry === null || $addressWithoutCountry === '' ) {
			$output = $countryString;
			if ( $noAddressMsg ) {
				$output .= $separator . $noAddressMsg;
			}
		} else {
			// This is the best we can do without geocoding and letting the user enter the full
			// address (T309325).
			$addressLines = explode( "\n", $addressWithoutCountry );
			return implode( $separator, $addressLines ) . $separator . $countryString;
		}
		return $output;
	}

	/**
	 * Format a plaintext description with event details for use in calendar invites.
	 *
	 * @param string $meetingUrlLabel The label for the meeting URL
	 * @param string|null $meetingURL The meeting URL, if any
	 * @param string $chatUrlLabel The label for the chat URL
	 * @param string|null $chatURL The chat URL, if any
	 * @return string The formatted plaintext description
	 */
	public function formatPlaintextDescriptionForCalendar(
		string $meetingUrlLabel,
		?string $meetingURL,
		string $chatUrlLabel,
		?string $chatURL
	): string {
		$sections = [];

		if ( $meetingURL ) {
			$sections[] = $meetingUrlLabel . "\n" . $meetingURL;
		}
		if ( $chatURL ) {
			$sections[] = $chatUrlLabel . "\n" . $chatURL;
		}

		return implode( "\n\n", $sections );
	}

	/**
	 * Format an HTML description with event details for use in calendar invites.
	 *
	 * @param string $meetingUrlLabel The label for the meeting URL
	 * @param string|null $meetingURL The meeting URL, if any
	 * @param string $chatUrlLabel The label for the chat URL
	 * @param string|null $chatURL The chat URL, if any
	 * @return string The formatted HTML description
	 */
	public function formatHtmlDescriptionForCalendar(
		string $meetingUrlLabel,
		?string $meetingURL,
		string $chatUrlLabel,
		?string $chatURL
	): string {
		$sections = [];

		if ( $meetingURL ) {
			$sections[] = Html::element( 'b', [], $meetingUrlLabel )
				. '<br>'
				. Html::element( 'a', [ 'href' => $meetingURL, 'target' => "_blank" ], $meetingURL );
		}
		if ( $chatURL ) {
			$sections[] = Html::element( 'b', [], $chatUrlLabel )
				. '<br>'
				. Html::element( 'a', [ 'href' => $chatURL, 'target' => '_blank' ], $chatURL );
		}

		return implode( '<br><br>', $sections );
	}
}
