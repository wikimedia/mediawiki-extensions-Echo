<?php

namespace MediaWiki\Extension\Notifications\Test\Integration;

use MediaWiki\Extension\Notifications\AttributeManager;
use MediaWiki\Extension\Notifications\DbDomains;
use MediaWiki\Extension\Notifications\ForeignNotifications;
use MediaWiki\Extension\Notifications\UnreadWikis;
use MediaWiki\MainConfigNames;
use MediaWiki\User\CentralId\CentralIdLookup;
use MediaWiki\Utils\MWTimestamp;
use MediaWikiIntegrationTestCase;

/**
 * @group Database
 * @covers \MediaWiki\Extension\Notifications\ForeignNotifications
 */
class ForeignNotificationsTest extends MediaWikiIntegrationTestCase {
	use EchoSchemaOverridesTrait;

	protected function setUp(): void {
		parent::setUp();
		// Make the shared virtual domain "configured"; it resolves to the
		// local test database.
		$this->overrideConfigValue( MainConfigNames::VirtualDomainsMapping, [
			DbDomains::VIRTUAL_SHARED_DOMAIN => [ 'db' => false ],
		] );
		// Mock for compatibility with CentralAuth
		$centralIdLookup = $this->createMock( CentralIdLookup::class );
		$centralIdLookup->method( 'centralIdFromLocalUser' )->willReturn( 42 );
		$this->setService( 'CentralIdLookup', $centralIdLookup );
	}

	public function testWikiWithUnreadNotificationsButNoTimestamp() {
		$user = $this->getTestUser()->getUserIdentity();
		// A wiki can count unread alerts without storing their time, when the
		// newest of them cannot be loaded (T388253)
		UnreadWikis::newFromUser( $user )->updateCount(
			'otherwiki',
			2,
			false,
			1,
			new MWTimestamp( '20250307161346' )
		);

		$foreign = new ForeignNotifications( $user, true );
		$this->assertSame( 2, $foreign->getCount( AttributeManager::ALERT ) );
		$this->assertSame( [ 'otherwiki' ], $foreign->getWikis( AttributeManager::ALERT ) );
		$this->assertFalse( $foreign->getTimestamp( AttributeManager::ALERT ) );
		$this->assertFalse( $foreign->getWikiTimestamp( 'otherwiki', AttributeManager::ALERT ) );
		$this->assertSame(
			'20250307161346',
			$foreign->getTimestamp( AttributeManager::MESSAGE )->getTimestamp( TS_MW )
		);
		$this->assertSame(
			'20250307161346',
			$foreign->getTimestamp( AttributeManager::ALL )->getTimestamp( TS_MW )
		);
	}
}
