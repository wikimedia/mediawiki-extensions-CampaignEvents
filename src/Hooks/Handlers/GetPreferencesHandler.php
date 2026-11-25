<?php
declare( strict_types=1 );
namespace MediaWiki\Extension\CampaignEvents\Hooks\Handlers;

use MediaWiki\Preferences\Hook\GetPreferencesHook;
use MediaWiki\User\User;

class GetPreferencesHandler implements GetPreferencesHook {
	public const ALLOW_INVITATIONS_PREFERENCE = 'campaignevents-allow-invitations';
	public const OPT_OUT_EVENT_DISCOVERY_PREFERENCE = 'campaignevents-opt-out-event-discovery';
	/**
	 * The ID of the "Edit later" reading list of the user (T445412). The preference is hidden. The
	 * client saves it as a global preference, because reading lists are the same on all the wikis.
	 * Keep this the same as EDIT_LATER_LIST_PREFERENCE in
	 * resources/ext.campaignEvents.beforeYouGo/editLater.js.
	 */
	public const EDIT_LATER_LIST_PREFERENCE = 'campaignevents-edit-later-list';

	/**
	 * @param User $user
	 * @param array<string,array<string,mixed>> &$preferences
	 */
	public function onGetPreferences( $user, &$preferences ): void {
		$preferences[self::ALLOW_INVITATIONS_PREFERENCE] = [
			'type' => 'toggle',
			'label-message' => 'campaignevents-invitationlist-preference',
			// Message: prefs-campaignevents-event-discovery
			'section' => 'personal/campaignevents-event-discovery'
		];
		$preferences[self::OPT_OUT_EVENT_DISCOVERY_PREFERENCE] = [
			'type' => 'toggle',
			'label-message' => 'campaignevents-eventdiscovery-preference-label',
			// Message: prefs-campaignevents-event-discovery
			'section' => 'personal/campaignevents-event-discovery'
		];
		$preferences[self::EDIT_LATER_LIST_PREFERENCE] = [
			'type' => 'api',
		];
	}
}
