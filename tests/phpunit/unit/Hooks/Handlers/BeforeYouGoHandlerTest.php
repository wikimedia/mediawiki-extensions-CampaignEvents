<?php

declare( strict_types=1 );

namespace MediaWiki\Extension\CampaignEvents\Tests\Unit\Hooks\Handlers;

use Generator;
use MediaWiki\Config\HashConfig;
use MediaWiki\Extension\CampaignEvents\Hooks\Handlers\BeforeYouGoHandler;
use MediaWiki\Extension\CampaignEvents\MWEntity\GlobalEditCountLookup;
use MediaWiki\Extension\VisualEditor\Services\VisualEditorAvailabilityLookup;
use MediaWiki\Output\OutputPage;
use MediaWiki\Permissions\Authority;
use MediaWiki\Registration\ExtensionRegistry;
use MediaWiki\Request\FauxRequest;
use MediaWiki\Skin\Skin;
use MediaWiki\Title\Title;
use MediaWiki\User\User;
use MediaWikiUnitTestCase;

/**
 * @covers \MediaWiki\Extension\CampaignEvents\Hooks\Handlers\BeforeYouGoHandler
 */
class BeforeYouGoHandlerTest extends MediaWikiUnitTestCase {
	private const ELIGIBLE = [
		'flagEnabled' => true,
		'visualEditorInstalled' => true,
		'readingListsInstalled' => true,
		'readingListsEnabled' => true,
		'isArticle' => true,
		'action' => 'view',
		'isContentPage' => true,
		'exists' => true,
		'isRevisionCurrent' => true,
		'isDiff' => false,
		'isNamed' => true,
		'visualEditorAvailable' => true,
		'canEdit' => true,
		'globalEditCount' => 10,
	];

	/**
	 * @dataProvider provideOnBeforePageDisplay
	 */
	public function testOnBeforePageDisplay( array $changes, bool $expectsModule ): void {
		if ( !class_exists( VisualEditorAvailabilityLookup::class ) ) {
			$this->markTestSkipped( 'VisualEditor is not available' );
		}
		$case = $changes + self::ELIGIBLE;

		$title = $this->createMock( Title::class );
		$title->method( 'isContentPage' )->willReturn( $case['isContentPage'] );
		$title->method( 'exists' )->willReturn( $case['exists'] );

		$user = $this->createMock( User::class );
		$user->method( 'isNamed' )->willReturn( $case['isNamed'] );

		$request = new FauxRequest( $case['isDiff'] ? [ 'diff' => 'cur', 'oldid' => '1' ] : [] );

		$authority = $this->createMock( Authority::class );
		$authority->method( 'probablyCan' )->with( 'edit', $title )->willReturn( $case['canEdit'] );

		$out = $this->createMock( OutputPage::class );
		$out->method( 'getTitle' )->willReturn( $title );
		$out->method( 'isArticle' )->willReturn( $case['isArticle'] );
		$out->method( 'getActionName' )->willReturn( $case['action'] );
		$out->method( 'isRevisionCurrent' )->willReturn( $case['isRevisionCurrent'] );
		$out->method( 'getUser' )->willReturn( $user );
		$out->method( 'getAuthority' )->willReturn( $authority );
		$out->method( 'getRequest' )->willReturn( $request );
		$out->expects( $expectsModule ? $this->once() : $this->never() )
			->method( 'addModules' )
			->with( BeforeYouGoHandler::MODULE_NAME );

		$extensionRegistry = $this->createMock( ExtensionRegistry::class );
		$extensionRegistry->method( 'isLoaded' )
			->willReturnCallback( static fn ( $name ) => $name === 'ReadingLists' && $case['readingListsInstalled'] );

		$editCountLookup = $this->createMock( GlobalEditCountLookup::class );
		$editCountLookup->method( 'getGlobalEditCount' )->with( $user )->willReturn( $case['globalEditCount'] );

		$visualEditorLookup = null;
		if ( $case['visualEditorInstalled'] ) {
			$visualEditorLookup = $this->createMock( VisualEditorAvailabilityLookup::class );
			$visualEditorLookup->method( 'isAvailable' )
				->with( $title, $request, $user )
				->willReturn( $case['visualEditorAvailable'] );
		}

		$handler = new BeforeYouGoHandler(
			new HashConfig( [
				'CampaignEventsEnableBeforeYouGoPrompt' => $case['flagEnabled'],
				'ReadingListsEnabled' => $case['readingListsEnabled'],
			] ),
			$extensionRegistry,
			$editCountLookup,
			$visualEditorLookup
		);
		$handler->onBeforePageDisplay( $out, $this->createMock( Skin::class ) );
	}

	public static function provideOnBeforePageDisplay(): Generator {
		yield 'Eligible' => [ [], true ];
		yield 'Flag off' => [ [ 'flagEnabled' => false ], false ];
		yield 'VisualEditor not installed' => [ [ 'visualEditorInstalled' => false ], false ];
		yield 'ReadingLists not installed' => [ [ 'readingListsInstalled' => false ], false ];
		yield 'ReadingLists disabled' => [ [ 'readingListsEnabled' => false ], false ];
		yield 'Not an article view' => [ [ 'isArticle' => false ], false ];
		yield 'Action is not view' => [ [ 'action' => 'history' ], false ];
		yield 'Not a content page' => [ [ 'isContentPage' => false ], false ];
		yield 'Page does not exist' => [ [ 'exists' => false ], false ];
		yield 'Old revision' => [ [ 'isRevisionCurrent' => false ], false ];
		yield 'Diff view with the current revision below' => [ [ 'isDiff' => true ], false ];
		yield 'Not named (anonymous or temporary user)' => [ [ 'isNamed' => false ], false ];
		yield 'VisualEditor not available for the user and page' => [ [ 'visualEditorAvailable' => false ], false ];
		yield 'User cannot edit the page' => [ [ 'canEdit' => false ], false ];
		yield 'No edits' => [ [ 'globalEditCount' => 0 ], false ];
		yield 'One edit less than the minimum' => [
			[ 'globalEditCount' => BeforeYouGoHandler::MIN_GLOBAL_EDITS - 1 ], false
		];
		yield 'Exactly the minimum' => [ [ 'globalEditCount' => BeforeYouGoHandler::MIN_GLOBAL_EDITS ], true ];
		yield 'Exactly the maximum' => [ [ 'globalEditCount' => BeforeYouGoHandler::MAX_GLOBAL_EDITS ], true ];
		yield 'One edit more than the maximum' => [
			[ 'globalEditCount' => BeforeYouGoHandler::MAX_GLOBAL_EDITS + 1 ], false
		];
	}
}
