<?php

namespace MediaWiki\Extension\Notifications\Test\Integration;

use MediaWiki\Extension\Notifications\ForeignWikiRequest;
use MediaWiki\Http\HttpRequestFactory;
use MediaWiki\User\User;
use MediaWikiIntegrationTestCase;
use TestLogger;
use Wikimedia\Http\MultiHttpClient;
use Wikimedia\TestingAccessWrapper;

/**
 * @covers \MediaWiki\Extension\Notifications\ForeignWikiRequest
 */
class ForeignWikiRequestTest extends MediaWikiIntegrationTestCase {

	public static function provideFailedResponses() {
		return [
			'HTTP error status' => [
				[ 'code' => 503, 'reason' => 'Service Unavailable', 'body' => '', 'error' => '' ],
				'HTTP status 503',
			],
			'Body that is not JSON' => [
				[ 'code' => 200, 'reason' => 'OK', 'body' => '<html>', 'error' => '' ],
				'Empty or invalid JSON in the response body',
			],
			'Transport error' => [
				[ 'code' => 0, 'reason' => '', 'body' => '', 'error' => '(curl error: 28) Timeout was reached' ],
				'(curl error: 28) Timeout was reached',
			],
		];
	}

	/**
	 * @dataProvider provideFailedResponses
	 */
	public function testDoRequestsLogsTheReasonOfAFailure( array $response, string $expectedError ) {
		$multiClient = $this->createMock( MultiHttpClient::class );
		$multiClient->method( 'runMulti' )
			->willReturn( [ 'otherwiki' => [ 'response' => $response ] ] );
		$requestFactory = $this->createMock( HttpRequestFactory::class );
		$requestFactory->method( 'createMultiClient' )->willReturn( $multiClient );
		$this->setService( 'HttpRequestFactory', $requestFactory );

		$logger = new TestLogger( true, null, true );
		$this->setLogger( 'Echo', $logger );

		$request = TestingAccessWrapper::newFromObject(
			new ForeignWikiRequest( $this->createMock( User::class ), [], [ 'otherwiki' ] )
		);
		$results = $request->doRequests( [ 'otherwiki' => [ 'method' => 'GET', 'url' => 'https://example.org' ] ] );

		$this->assertSame( [], $results );
		$buffer = $logger->getBuffer();
		$this->assertCount( 1, $buffer );
		[ $level, $message, $context ] = $buffer[0];
		$this->assertSame( 'warning', $level );
		$this->assertSame( 'Failed to fetch API response from {wiki}. Error: {error}', $message );
		$this->assertSame( 'otherwiki', $context['wiki'] );
		$this->assertSame( $expectedError, $context['error'] );
	}

	public function testDoRequestsReturnsParsedResponses() {
		$multiClient = $this->createMock( MultiHttpClient::class );
		$multiClient->method( 'runMulti' )->willReturn( [
			'otherwiki' => [
				'response' => [ 'code' => 200, 'reason' => 'OK', 'body' => '{"query":{}}', 'error' => '' ],
			],
		] );
		$requestFactory = $this->createMock( HttpRequestFactory::class );
		$requestFactory->method( 'createMultiClient' )->willReturn( $multiClient );
		$this->setService( 'HttpRequestFactory', $requestFactory );

		$logger = new TestLogger( true );
		$this->setLogger( 'Echo', $logger );

		$request = TestingAccessWrapper::newFromObject(
			new ForeignWikiRequest( $this->createMock( User::class ), [], [ 'otherwiki' ] )
		);
		$results = $request->doRequests( [ 'otherwiki' => [ 'method' => 'GET', 'url' => 'https://example.org' ] ] );

		$this->assertSame( [ 'otherwiki' => [ 'query' => [] ] ], $results );
		$this->assertSame( [], $logger->getBuffer() );
	}
}
