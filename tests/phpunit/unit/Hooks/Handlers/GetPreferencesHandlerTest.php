<?php

declare( strict_types=1 );

namespace MediaWiki\Extension\CampaignEvents\Tests\Unit\Hooks\Handlers;

use MediaWiki\Extension\CampaignEvents\Hooks\Handlers\GetPreferencesHandler;
use MediaWiki\User\User;
use MediaWikiUnitTestCase;

/**
 * @covers \MediaWiki\Extension\CampaignEvents\Hooks\Handlers\GetPreferencesHandler
 */
class GetPreferencesHandlerTest extends MediaWikiUnitTestCase {
	public function testOnGetPreferences(): void {
		$preferences = [];
		( new GetPreferencesHandler() )->onGetPreferences( $this->createMock( User::class ), $preferences );

		$this->assertSame(
			[
				GetPreferencesHandler::ALLOW_INVITATIONS_PREFERENCE,
				GetPreferencesHandler::OPT_OUT_EVENT_DISCOVERY_PREFERENCE,
				GetPreferencesHandler::EDIT_LATER_LIST_PREFERENCE,
			],
			array_keys( $preferences )
		);
		$this->assertSame(
			[ 'type' => 'api' ],
			$preferences[GetPreferencesHandler::EDIT_LATER_LIST_PREFERENCE],
			'The Edit later list preference must be hidden'
		);
	}
}
