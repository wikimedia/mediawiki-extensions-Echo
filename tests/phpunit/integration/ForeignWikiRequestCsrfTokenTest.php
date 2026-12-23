<?php

namespace MediaWiki\Extension\Notifications\Test\Integration;

use MediaWiki\Extension\Notifications\ForeignWikiRequest;
use MediaWiki\User\User;
use MediaWikiIntegrationTestCase;
use TestLogger;
use Wikimedia\TestingAccessWrapper;

/**
 * @covers \MediaWiki\Extension\Notifications\ForeignWikiRequest
 */
class ForeignWikiRequestCsrfTokenTest extends MediaWikiIntegrationTestCase {

	public function testGetCsrfTokenLogsTheWikiThatGaveNoToken() {
		$request = $this->getMockBuilder( ForeignWikiRequest::class )
			->setConstructorArgs( [ $this->createMock( User::class ), [], [ 'goodwiki', 'badwiki' ], null, 'csrf' ] )
			->onlyMethods( [ 'getRequestParams', 'doRequests' ] )
			->getMock();
		$request->method( 'getRequestParams' )->willReturn( [] );
		$request->method( 'doRequests' )->willReturn( [
			'goodwiki' => [ 'query' => [ 'tokens' => [ 'csrftoken' => 'good+\\' ] ] ],
			'badwiki' => [ 'error' => [ 'code' => 'badtoken' ] ],
		] );

		$logger = new TestLogger( true, null, true );
		$this->setLogger( 'Echo', $logger );

		$request = TestingAccessWrapper::newFromObject( $request );
		$this->assertSame( 'good+\\', $request->getCsrfToken( 'goodwiki', null ) );
		$this->assertSame( '', $request->getCsrfToken( 'badwiki', null ) );

		$buffer = $logger->getBuffer();
		$this->assertCount( 1, $buffer );
		[ $level, $message, $context ] = $buffer[0];
		$this->assertSame( 'warning', $level );
		$this->assertStringEndsWith( ': Unexpected CSRF token API response from {wiki}', $message );
		$this->assertSame( 'badwiki', $context['wiki'] );
		$this->assertSame( [ 'error' => [ 'code' => 'badtoken' ] ], $context['response'] );
	}
}
