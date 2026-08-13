<?php

declare( strict_types=1 );

namespace MediaWiki\Extension\CampaignEvents\EventContribution;

use InvalidArgumentException;
use MediaWiki\Extension\CampaignEvents\MWEntity\CampaignsCentralUserLookup;
use MediaWiki\Extension\CampaignEvents\MWEntity\CentralUser;
use MediaWiki\Extension\CampaignEvents\MWEntity\CentralUserNotFoundException;
use MediaWiki\Extension\CampaignEvents\MWEntity\HiddenCentralUserException;
use MediaWiki\Page\PageLookup;
use MediaWiki\Page\ParserOutputAccess;
use MediaWiki\Parser\ParserOptions;
use MediaWiki\Parser\ParserOutput;
use MediaWiki\Parser\ParserOutputLinkTypes;
use MediaWiki\Revision\RevisionLookup;
use MediaWiki\Revision\RevisionRecord;
use MediaWiki\Title\TitleFormatter;
use MediaWiki\WikiMap\WikiMap;

/**
 * Computes edit metrics for associating edits with events. Note that this can perform expensive operation, and should
 * not be used synchronously.
 */
class EventContributionComputeMetrics {
	public const SERVICE_NAME = 'CampaignEventsEventContributionComputeMetrics';

	public function __construct(
		private readonly RevisionLookup $revisionLookup,
		private readonly TitleFormatter $titleFormatter,
		private readonly CampaignsCentralUserLookup $centralUserLookup,
		private readonly ParserOutputAccess $parserOutputAccess,
		private readonly PageLookup $pageLookup,
	) {
	}

	/**
	 * Compute edit metrics for a local revision and return a EventContribution object. The caller is responsible of
	 * validating all the IDs provided.
	 *
	 * @param int $revisionID The revision ID to compute metrics for. Must be a valid local revision ID.
	 * @param int $eventID The event ID to associate with. Must be a valid event ID.
	 * @param int $userID The user ID who made the edit. Must be a valid central ID and the user must not be deleted.
	 * @return EventContribution Complete contribution object
	 */
	public function computeEventContribution(
		int $revisionID,
		int $eventID,
		int $userID,
	): EventContribution {
		try {
			$userName = $this->centralUserLookup->getUserName( new CentralUser( $userID ) );
		} catch ( CentralUserNotFoundException | HiddenCentralUserException ) {
			// XXX: Should this be an error instead?
			$userName = null;
		}

		$currentRevision = $this->revisionLookup->getRevisionById( $revisionID );
		if ( !$currentRevision ) {
			throw new InvalidArgumentException( "Revision $revisionID not found" );
		}

		$parentRevID = $currentRevision->getParentId();
		$parentRevision = $parentRevID !== null ? $this->revisionLookup->getRevisionById( $parentRevID ) : null;

		$currentSize = $currentRevision->getSize();
		$parentSize = $parentRevision ? $parentRevision->getSize() : 0;
		$bytesDelta = $currentSize - $parentSize;

		// Determine edited type
		// 0 = edited, 1 = created
		$editedType = $parentRevision ? 0 : 1;

		$currentParserOutput = $this->renderRevisionToParserOutput( $currentRevision );
		$parentParserOutput = $parentRevision
			? $this->renderRevisionToParserOutput( $parentRevision )
			: null;

		$linksDelta = $this->getInternalLinksDelta( $currentParserOutput, $parentParserOutput );

		// Get page information
		$page = $currentRevision->getPage();
		$pageID = $page->getId();

		$pagePrefixedtext = $this->titleFormatter->getPrefixedText( $page );

		// Get timestamp directly from RevisionRecord
		$timestamp = $currentRevision->getTimestamp();

		return new EventContribution(
			$eventID,
			$userID,
			$userName,
			WikiMap::getCurrentWikiId(),
			$pagePrefixedtext,
			$pageID,
			$revisionID,
			$editedType,
			$bytesDelta,
			$linksDelta,
			null,
			$timestamp,
			$currentRevision->getVisibility() !== 0
		);
	}

	/**
	 * Render a revision via ParserOutputAccess. Returns null when the page can't be looked up,
	 * or when the parse fails.
	 */
	private function renderRevisionToParserOutput( RevisionRecord $revision ): ?ParserOutput {
		$page = $this->pageLookup->getPageByReference( $revision->getPage() );
		if ( !$page ) {
			return null;
		}

		$parserOptions = ParserOptions::newFromAnon();
		$parserOptions->setRenderReason( 'EventContributionComputeMetrics' );

		$status = $this->parserOutputAccess->getParserOutput(
			$page,
			$parserOptions,
			$revision,
			// Match the previous RevisionRecord::RAW audience, so that links in deleted
			// revisions are still counted.
			[ ParserOutputAccess::OPT_NO_AUDIENCE_CHECK => true ]
		);
		if ( !$status->isOK() ) {
			return null;
		}
		return $status->getValue();
	}

	/**
	 * @return int Positive for added links, negative for removed links
	 */
	private function getInternalLinksDelta(
		?ParserOutput $currentParserOutput,
		?ParserOutput $parentParserOutput
	): int {
		$current = $currentParserOutput
			? count( $currentParserOutput->getLinkList( ParserOutputLinkTypes::LOCAL ) )
			: 0;
		$parent = $parentParserOutput
			? count( $parentParserOutput->getLinkList( ParserOutputLinkTypes::LOCAL ) )
			: 0;
		return $current - $parent;
	}
}
