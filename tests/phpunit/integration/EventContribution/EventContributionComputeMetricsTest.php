<?php

declare( strict_types=1 );

namespace MediaWiki\Extension\CampaignEvents\Tests\Integration\EventContribution;

use InvalidArgumentException;
use MediaWiki\Content\Content;
use MediaWiki\DAO\WikiAwareEntity;
use MediaWiki\Extension\CampaignEvents\CampaignEventsServices;
use MediaWiki\Extension\CampaignEvents\EventContribution\EventContribution;
use MediaWiki\Extension\CampaignEvents\EventContribution\EventContributionComputeMetrics;
use MediaWiki\Extension\CampaignEvents\MWEntity\CampaignsCentralUserLookup;
use MediaWiki\MainConfigNames;
use MediaWiki\Page\ExistingPageRecord;
use MediaWiki\Page\PageIdentity;
use MediaWiki\Page\PageIdentityValue;
use MediaWiki\Page\PageRecord;
use MediaWiki\Page\PageStore;
use MediaWiki\Page\ParserOutputAccess;
use MediaWiki\Parser\ParserOptions;
use MediaWiki\Parser\ParserOutput;
use MediaWiki\Revision\RevisionLookup;
use MediaWiki\Revision\RevisionRecord;
use MediaWiki\Status\Status;
use MediaWiki\Title\TitleFormatter;
use MediaWiki\Title\TitleValue;
use MediaWikiIntegrationTestCase;
use PHPUnit\Framework\MockObject\MockObject;

/**
 * This would ideally be a unit test, but can't due to some global state usages.
 *
 * @group Test
 * @covers \MediaWiki\Extension\CampaignEvents\EventContribution\EventContributionComputeMetrics
 */
class EventContributionComputeMetricsTest extends MediaWikiIntegrationTestCase {
	private function getComputeMetrics(
		RevisionLookup $revisionLookup,
		TitleFormatter $titleFormatter,
		array $linkCountsByRevID = [],
	): EventContributionComputeMetrics {
		$centralUserLookup = $this->createMock( CampaignsCentralUserLookup::class );
		$centralUserLookup->method( 'getUserName' )->willReturn( 'Test username' );

		// Mock the services
		$this->setService( 'RevisionLookup', $revisionLookup );
		$this->setService( 'TitleFormatter', $titleFormatter );
		$this->setService( CampaignsCentralUserLookup::SERVICE_NAME, $centralUserLookup );
		// Mocked so that the test doesn't need actual pages and revisions. This also keeps the real
		// PageStore from using the TitleFormatter mock above for its LinkCache lookups.
		$this->setService( 'PageStore', $this->getMockPageStore() );
		$this->setService( 'ParserOutputAccess', $this->getMockParserOutputAccess( $linkCountsByRevID ) );

		return CampaignEventsServices::getEventContributionComputeMetrics();
	}

	private function getMockPageStore(): PageStore {
		$pageStore = $this->createMock( PageStore::class );
		$pageStore->method( 'getPageByReference' )
			->willReturn( $this->createMock( ExistingPageRecord::class ) );
		return $pageStore;
	}

	/**
	 * @param array<int,int> $linkCountsByRevID Number of local links that the ParserOutput of each
	 *  revision should have, keyed by revision ID.
	 */
	private function getMockParserOutputAccess( array $linkCountsByRevID ): ParserOutputAccess {
		$parserOutputAccess = $this->createMock( ParserOutputAccess::class );
		$parserOutputAccess->method( 'getParserOutput' )->willReturnCallback(
			static function (
				PageRecord $page,
				ParserOptions $parserOptions,
				?RevisionRecord $revision = null,
				$options = []
			) use ( $linkCountsByRevID ): Status {
				$parserOutput = new ParserOutput();
				$linkCount = $revision ? ( $linkCountsByRevID[$revision->getId()] ?? 0 ) : 0;
				for ( $i = 1; $i <= $linkCount; $i++ ) {
					// Pass an explicit page ID to avoid a database lookup.
					$parserOutput->addLink( new TitleValue( NS_MAIN, "Link $i" ), $i );
				}
				return Status::newGood( $parserOutput );
			}
		);
		return $parserOutputAccess;
	}

	/**
	 * @dataProvider provideComputeEventContribution
	 */
	public function testComputeEventContribution(
		int $revisionId,
		?int $parentId,
		int $revisionSize,
		?int $parentSize,
		int $expectedBytesDelta,
		int $expectedEditedType,
		int $expectedLinksDelta,
		array $linkCountsByRevID = [],
		bool $shouldThrow = false,
		string $expectedExceptionMessage = ''
	) {
		if ( $shouldThrow ) {
			$this->expectException( InvalidArgumentException::class );
			$this->expectExceptionMessage( $expectedExceptionMessage );
		}

		// Create mock revision
		$revision = $this->createMockRevision( $revisionId, $revisionSize, $parentId );
		$parentRevision = $parentSize !== null ? $this->createMockRevision( $parentId, $parentSize, null ) : null;

		$revisionLookup = $this->createMock( RevisionLookup::class );
		if ( $shouldThrow ) {
			$revisionLookup->expects( $this->once() )
				->method( 'getRevisionById' )
				->with( $revisionId )
				->willReturn( null );
		} else {
			$revisionLookup->expects( $this->exactly( $parentRevision ? 2 : 1 ) )
				->method( 'getRevisionById' )
				->willReturnMap( [
					[ $revisionId, 0, null, $revision ],
					[ $parentId, 0, null, $parentRevision ]
				] );
		}

		$titleFormatter = $this->createMock( TitleFormatter::class );
		// Mocking needed because there is no return type declaration on `getPrefixedText`.
		$titleFormatter->method( 'getPrefixedText' )->willReturn( 'Some string' );
		$computeMetrics = $this->getComputeMetrics( $revisionLookup, $titleFormatter, $linkCountsByRevID );
		$result = $computeMetrics->computeEventContribution(
			$revisionId,
			123,
			456,
		);

		if ( !$shouldThrow ) {
			$this->assertInstanceOf( EventContribution::class, $result );
			$this->assertEquals( $expectedBytesDelta, $result->getBytesDelta() );
			$this->assertSame( $expectedEditedType, $result->getEditFlags() );
			$this->assertSame( $expectedLinksDelta, $result->getLinksDelta() );
		}
	}

	public static function provideComputeEventContribution(): array {
		$testData = [
			'Revision not found' => [
				'revisionId' => 123,
				'parentId' => null,
				'revisionSize' => 0,
				'parentSize' => null,
				'expectedBytesDelta' => 0,
				'expectedEditedType' => 0,
				'expectedLinksDelta' => 0,
				'linkCountsByRevID' => [],
				'shouldThrow' => true,
				'expectedExceptionMessage' => 'Revision 123 not found'
			],
			'Valid revision with parent (edit)' => [
				'revisionId' => 123,
				'parentId' => 122,
				'revisionSize' => 1000,
				'parentSize' => 800,
				// 1000 - 800
				'expectedBytesDelta' => 200,
				// edited (has parent)
				'expectedEditedType' => 0,
				// 5 - 2
				'expectedLinksDelta' => 3,
				'linkCountsByRevID' => [ 123 => 5, 122 => 2 ]
			],
			'Links removed' => [
				'revisionId' => 123,
				'parentId' => 122,
				'revisionSize' => 1000,
				'parentSize' => 800,
				'expectedBytesDelta' => 200,
				'expectedEditedType' => 0,
				// 1 - 4
				'expectedLinksDelta' => -3,
				'linkCountsByRevID' => [ 123 => 1, 122 => 4 ]
			],
			'Valid revision without parent (creation)' => [
				'revisionId' => 123,
				'parentId' => null,
				'revisionSize' => 1000,
				'parentSize' => null,
				// 1000 - 0
				'expectedBytesDelta' => 1000,
				// created (no parent)
				'expectedEditedType' => 1,
				// 2 - 0 (no parent revision)
				'expectedLinksDelta' => 2,
				'linkCountsByRevID' => [ 123 => 2 ]
			],
			'Bytes delta negative (content removed)' => [
				'revisionId' => 123,
				'parentId' => 122,
				'revisionSize' => 500,
				'parentSize' => 800,
				// 500 - 800
				'expectedBytesDelta' => -300,
				// edited
				'expectedEditedType' => 0,
				'expectedLinksDelta' => 0
			],
			'No content in revision' => [
				'revisionId' => 123,
				'parentId' => 122,
				'revisionSize' => 0,
				'parentSize' => 0,
				// 0 - 0
				'expectedBytesDelta' => 0,
				// edited
				'expectedEditedType' => 0,
				'expectedLinksDelta' => 0
			]
		];

		// Convert associative arrays to positional arrays for PHPUnit
		$result = [];
		foreach ( $testData as $name => $data ) {
			$result[$name] = [
				$data['revisionId'],
				$data['parentId'],
				$data['revisionSize'],
				$data['parentSize'],
				$data['expectedBytesDelta'],
				$data['expectedEditedType'],
				$data['expectedLinksDelta'],
				$data['linkCountsByRevID'] ?? [],
				$data['shouldThrow'] ?? false,
				$data['expectedExceptionMessage'] ?? ''
			];
		}
		return $result;
	}

	/**
	 * Helper method to create a simple mock revision
	 */
	private function createMockRevision(
		int $id,
		int $size,
		?int $parentId,
		?PageIdentity $page = null
	): MockObject&RevisionRecord {
		$revision = $this->createMock( RevisionRecord::class );

		$revision->method( 'getId' )->willReturn( $id );
		$revision->method( 'getParentId' )->willReturn( $parentId );
		$revision->method( 'getSize' )->willReturn( $size );
		$revision->method( 'getWikiId' )->willReturn( false );
		$revision->method( 'getTimestamp' )->willReturn( '20240101120000' );

		$content = $this->createMock( Content::class );
		$content->method( 'getSize' )->willReturn( $size );
		$revision->method( 'getContent' )->willReturn( $content );

		$page ??= new PageIdentityValue( 123, NS_MAIN, 'TestPage', WikiAwareEntity::LOCAL );
		$revision->method( 'getPage' )->willReturn( $page );

		return $revision;
	}

	public function testGetPagePrefixedText__local() {
		$this->overrideConfigValue( MainConfigNames::LanguageCode, 'en' );
		$revID = 987;
		$localPage = new PageIdentityValue( 123, NS_HELP, 'I need somebody', WikiAwareEntity::LOCAL );
		$prefixedText = 'Help:I need somebody';

		$revisionLookup = $this->createMock( RevisionLookup::class );
		$revisionLookup->method( 'getRevisionById' )
			->with( $revID )
			->willReturn( $this->createMockRevision( $revID, 1000, null, $localPage ) );
		$titleFormatter = $this->createMock( TitleFormatter::class );
		$titleFormatter->expects( $this->atLeastOnce() )
			->method( 'getPrefixedText' )
			->with( $localPage )
			->willReturn( $prefixedText );
		$computeMetrics = $this->getComputeMetrics( $revisionLookup, $titleFormatter );

		$contrib = $computeMetrics->computeEventContribution( $revID, 456, 789 );
		$this->assertSame( $prefixedText, $contrib->getPagePrefixedtext() );
	}
}
