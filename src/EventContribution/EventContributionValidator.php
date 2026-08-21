<?php

declare( strict_types=1 );

namespace MediaWiki\Extension\CampaignEvents\EventContribution;

use MediaWiki\Extension\CampaignEvents\Event\EventRegistration;
use MediaWiki\Extension\CampaignEvents\Event\ExistingEventRegistration;
use MediaWiki\Extension\CampaignEvents\MWEntity\CampaignsCentralUserLookup;
use MediaWiki\Extension\CampaignEvents\MWEntity\CentralUser;
use MediaWiki\Extension\CampaignEvents\MWEntity\UserNotGlobalException;
use MediaWiki\Extension\CampaignEvents\Permissions\PermissionChecker;
use MediaWiki\Extension\CampaignEvents\Rest\FailStatusUtilTrait;
use MediaWiki\JobQueue\JobQueueGroupFactory;
use MediaWiki\Permissions\Authority;
use MediaWiki\Rest\LocalizedHttpException;
use MediaWiki\Revision\RevisionStoreFactory;
use Wikimedia\Message\MessageValue;

class EventContributionValidator {
	use FailStatusUtilTrait;

	public const SERVICE_NAME = 'CampaignEventsEventContributionValidator';

	public function __construct(
		private readonly CampaignsCentralUserLookup $centralUserLookup,
		private readonly JobQueueGroupFactory $jobQueueGroupFactory,
		private readonly RevisionStoreFactory $revisionStoreFactory,
		private readonly EventContributionStore $eventContributionStore,
		private readonly PermissionChecker $permissionChecker,
	) {
	}

	/**
	 * Validate and schedule event contribution
	 *
	 * @return bool False if the event was already associated with this event, true otherwise. Either way, the
	 * association is valid. Validation errors are reported by throwing exceptions.
	 * @throws LocalizedHttpException
	 */
	public function validateAndSchedule(
		ExistingEventRegistration $event,
		int $revisionID,
		string $wikiID,
		Authority $performer
	): bool {
		try {
			$this->centralUserLookup->newFromAuthority( $performer );
		} catch ( UserNotGlobalException ) {
			throw new LocalizedHttpException(
				MessageValue::new( 'campaignevents-event-contribution-user-not-global' ),
				403
			);
		}

		$eventID = $event->getID();
		// Acquire the lock immediately, so concurrent requests will see it ASAP.
		$previousEventID = $this->eventContributionStore->tryAcquireInsertionLock( $wikiID, $revisionID, $eventID );
		if ( $previousEventID === $eventID ) {
			// Already associated with this event, nothing to do.
			return false;
		} elseif ( $previousEventID !== null ) {
			throw new LocalizedHttpException(
				MessageValue::new( 'campaignevents-event-contribution-already-associated' ),
				400
			);
		}

		try {
			$revisionAuthor = $this->validateRevisionAndEvent( $event, $revisionID, $wikiID, $performer );
		} catch ( LocalizedHttpException $e ) {
			// If validation failed, clear the lock for other requests.
			$this->eventContributionStore->clearInsertionLock( $wikiID, $revisionID );
			throw $e;
		}

		$this->scheduleAssociationJob( $revisionID, $wikiID, $eventID, $revisionAuthor->getCentralID() );
		return true;
	}

	/**
	 * Build and enqueue the job that associates a revision with an event, potentially in a foreign job queue.
	 *
	 * Callers that have already established the association is valid (e.g. the post-edit
	 * auto-association path) can use this directly to avoid re-running validation.
	 */
	public function scheduleAssociationJob(
		int $revisionID,
		string $wikiID,
		int $eventID,
		int $userID
	): void {
		$jobQueueGroup = $this->jobQueueGroupFactory->makeJobQueueGroup( $wikiID );
		$jobQueueGroup->push( new EventContributionJob( [
			'revisionId' => $revisionID,
			'eventId' => $eventID,
			'userId' => $userID,
		] ) );
	}

	/**
	 * Validates a revision and event for insertion, returning the revision author when successful.
	 *
	 * @throws LocalizedHttpException
	 */
	private function validateRevisionAndEvent(
		ExistingEventRegistration $event,
		int $revisionID,
		string $wikiID,
		Authority $performer
	): CentralUser {
		// Check if event has contribution tracking enabled
		if ( !$event->hasContributionTracking() ) {
			throw new LocalizedHttpException(
				MessageValue::new( 'campaignevents-event-contribution-tracking-disabled' ),
				400
			);
		}

		// Check if event is deleted
		if ( $event->getDeletionTimestamp() !== null ) {
			throw new LocalizedHttpException(
				MessageValue::new( 'campaignevents-event-contribution-event-deleted' ),
				404
			);
		}

		if ( !$event->isOngoing() ) {
			throw new LocalizedHttpException(
				MessageValue::new( 'campaignevents-event-contribution-event-not-active' ),
				400
			);
		}

		// Check is wiki is a target for this event
		$wikiIsTarget =
			( is_array( $event->getWikis() ) && in_array( $wikiID, $event->getWikis(), true ) )
			|| $event->getWikis() === EventRegistration::ALL_WIKIS;
		if ( !$wikiIsTarget ) {
			throw new LocalizedHttpException(
				MessageValue::new( 'campaignevents-event-contribution-not-target-wiki' ),
				400
			);
		}

		// Get revision store for the specific wiki
		$revisionStore = $this->revisionStoreFactory->getRevisionStore( $wikiID );

		// Get revision details
		$revision = $revisionStore->getRevisionById( $revisionID );
		if ( !$revision ) {
			throw new LocalizedHttpException(
				MessageValue::new( 'campaignevents-event-contribution-revision-not-found' ),
				404
			);
		}

		// Verify that the edit was made by the user making this API request, or the event organiser
		$revisionAuthor = $revision->getUser();

		if ( !$revisionAuthor ) {
			// Deleted user, see T412063
			throw new LocalizedHttpException(
				MessageValue::new( 'campaignevents-event-contribution-edit-deleted' ),
				404
			);
		}

		try {
			$revisionAuthorCentralUser = $this->centralUserLookup->newFromUserIdentity( $revisionAuthor );
		} catch ( UserNotGlobalException ) {
			// If the author does not have a global account, they cannot be a participant.
			// So, we can reuse this error message.
			throw new LocalizedHttpException(
				MessageValue::new( 'campaignevents-event-contribution-not-participant' ),
				403
			);
		}

		// Verify that the edit was made by the user making this API request, or an organizer
		$userCanAddContribution = $this->permissionChecker->userCanAddContribution(
			$performer,
			$event,
			$revisionAuthorCentralUser
		);
		if ( !$userCanAddContribution->isOK() ) {
			$this->exitWithStatus( $userCanAddContribution, 403 );
		}

		return $revisionAuthorCentralUser;
	}
}
