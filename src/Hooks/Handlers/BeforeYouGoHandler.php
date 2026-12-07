<?php

declare( strict_types=1 );

namespace MediaWiki\Extension\CampaignEvents\Hooks\Handlers;

use MediaWiki\Config\Config;
use MediaWiki\Extension\CampaignEvents\MWEntity\GlobalEditCountLookup;
use MediaWiki\Extension\VisualEditor\Services\VisualEditorAvailabilityLookup;
use MediaWiki\Output\Hook\BeforePageDisplayHook;
use MediaWiki\Registration\ExtensionRegistry;

/**
 * Adds the module of the "Before you go" prompt to page views where the prompt can be shown. The
 * prompt asks a user to save an article after they leave VisualEditor without changes (T441905).
 *
 * The checks go from the cheapest to the most expensive. Checks that need the browser, for example
 * what the user does in the editor, are in the module.
 */
class BeforeYouGoHandler implements BeforePageDisplayHook {
	public const MODULE_NAME = 'ext.campaignEvents.beforeYouGo';
	public const MIN_GLOBAL_EDITS = 3;
	public const MAX_GLOBAL_EDITS = 100;

	public function __construct(
		private readonly Config $config,
		private readonly ExtensionRegistry $extensionRegistry,
		private readonly GlobalEditCountLookup $globalEditCountLookup,
		private readonly ?VisualEditorAvailabilityLookup $visualEditorAvailabilityLookup,
	) {
	}

	/**
	 * @inheritDoc
	 */
	public function onBeforePageDisplay( $out, $skin ): void {
		if (
			!$this->config->get( 'CampaignEventsEnableBeforeYouGoPrompt' ) ||
			// The lookup is null when VisualEditor is not installed.
			!$this->visualEditorAvailabilityLookup ||
			!$this->extensionRegistry->isLoaded( 'ReadingLists' ) ||
			!$this->config->get( 'ReadingListsEnabled' )
		) {
			return;
		}

		$title = $out->getTitle();
		if (
			!$out->isArticle() ||
			$out->getActionName() !== 'view' ||
			!$title->isContentPage() ||
			!$title->exists() ||
			!$out->isRevisionCurrent() ||
			// From a diff view, VisualEditor opens with a new page load (the same check as in
			// ve.init.mw.DesktopArticleTarget.init.js). For this reason, the prompt cannot show there.
			$out->getRequest()->getCheck( 'diff' )
		) {
			return;
		}

		$user = $out->getUser();
		// Use isNamed(), not isRegistered(): temporary users are registered, but not named.
		if ( !$user->isNamed() ) {
			return;
		}

		if ( !$this->visualEditorAvailabilityLookup->isAvailable( $title, $out->getRequest(), $user ) ) {
			return;
		}

		if ( !$out->getAuthority()->probablyCan( 'edit', $title ) ) {
			return;
		}

		$globalEditCount = $this->globalEditCountLookup->getGlobalEditCount( $user );
		if ( $globalEditCount < self::MIN_GLOBAL_EDITS || $globalEditCount > self::MAX_GLOBAL_EDITS ) {
			return;
		}

		$out->addModules( self::MODULE_NAME );
	}
}
