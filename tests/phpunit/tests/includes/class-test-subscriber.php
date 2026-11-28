<?php
/**
 * Test Subscriber class.
 *
 * @package Pubsubhubbub
 */

namespace Pubsubhubbub\Tests;

use Pubsubhubbub\Subscriber;

/**
 * Test class for the Subscriber class.
 *
 * @coversDefaultClass \Pubsubhubbub\Subscriber
 */
class Test_Subscriber extends \WP_UnitTestCase {

	/**
	 * Test get_callback_url.
	 *
	 * @covers ::get_callback_url
	 */
	public function test_get_callback_url() {
		$subscription_id = 'test-subscription-123';
		$callback_url    = Subscriber::get_callback_url( $subscription_id );

		$this->assertStringContainsString( 'subscription_id=test-subscription-123', $callback_url );
	}

	/**
	 * Test get_callback_url with special characters.
	 *
	 * @covers ::get_callback_url
	 */
	public function test_get_callback_url_encodes_special_chars() {
		$subscription_id = 'test&subscription=123';
		$callback_url    = Subscriber::get_callback_url( $subscription_id );

		$this->assertStringContainsString( 'subscription_id=test%26subscription%3D123', $callback_url );
	}

	/**
	 * Test verify_signature with valid SHA256 signature.
	 *
	 * @covers ::verify_signature
	 */
	public function test_verify_signature_sha256_valid() {
		$body   = 'test content body';
		$secret = 'mysecret';

		$signature = 'sha256=' . hash_hmac( 'sha256', $body, $secret );

		$this->assertTrue( Subscriber::verify_signature( $body, $signature, $secret ) );
	}

	/**
	 * Test verify_signature accepts an uppercase hex signature.
	 *
	 * @covers ::verify_signature
	 */
	public function test_verify_signature_uppercase_hex() {
		$signature = 'SHA256=' . \strtoupper( \hash_hmac( 'sha256', 'test content body', 'mysecret' ) );

		$this->assertTrue( Subscriber::verify_signature( 'test content body', $signature, 'mysecret' ) );
	}

	/**
	 * Test verify_signature with valid SHA1 signature.
	 *
	 * @covers ::verify_signature
	 */
	public function test_verify_signature_sha1_valid() {
		$body   = 'test content body';
		$secret = 'mysecret';

		$signature = 'sha1=' . hash_hmac( 'sha1', $body, $secret );

		$this->assertTrue( Subscriber::verify_signature( $body, $signature, $secret ) );
	}

	/**
	 * Test verify_signature with valid SHA512 signature.
	 *
	 * @covers ::verify_signature
	 */
	public function test_verify_signature_sha512_valid() {
		$body   = 'test content body';
		$secret = 'mysecret';

		$signature = 'sha512=' . hash_hmac( 'sha512', $body, $secret );

		$this->assertTrue( Subscriber::verify_signature( $body, $signature, $secret ) );
	}

	/**
	 * Test verify_signature with invalid signature.
	 *
	 * @covers ::verify_signature
	 */
	public function test_verify_signature_invalid() {
		$body   = 'test content body';
		$secret = 'mysecret';

		$signature = 'sha256=invalidsignature';

		$this->assertFalse( Subscriber::verify_signature( $body, $signature, $secret ) );
	}

	/**
	 * Test verify_signature with empty signature.
	 *
	 * @covers ::verify_signature
	 */
	public function test_verify_signature_empty() {
		$body   = 'test content body';
		$secret = 'mysecret';

		$this->assertFalse( Subscriber::verify_signature( $body, '', $secret ) );
	}

	/**
	 * Test verify_signature with empty secret.
	 *
	 * @covers ::verify_signature
	 */
	public function test_verify_signature_empty_secret() {
		$body      = 'test content body';
		$signature = 'sha256=something';

		$this->assertFalse( Subscriber::verify_signature( $body, $signature, '' ) );
	}

	/**
	 * Test verify_signature with malformed signature.
	 *
	 * @covers ::verify_signature
	 */
	public function test_verify_signature_malformed() {
		$body   = 'test content body';
		$secret = 'mysecret';

		$this->assertFalse( Subscriber::verify_signature( $body, 'invalidsignatureformat', $secret ) );
		$this->assertFalse( Subscriber::verify_signature( $body, 'md5=abc123', $secret ) );
	}

	/**
	 * Test get_topic_from_link_header.
	 *
	 * @covers ::get_topic_from_link_header
	 */
	public function test_get_topic_from_link_header() {
		$link_header = '<https://example.com/feed>; rel="self", <https://hub.example.com>; rel="hub"';

		$topic = Subscriber::get_topic_from_link_header( $link_header );

		$this->assertEquals( 'https://example.com/feed', $topic );
	}

	/**
	 * Test get_topic_from_link_header with quoted rel.
	 *
	 * @covers ::get_topic_from_link_header
	 */
	public function test_get_topic_from_link_header_quoted_rel() {
		$link_header = '<https://example.com/feed>; rel=self';

		$topic = Subscriber::get_topic_from_link_header( $link_header );

		$this->assertEquals( 'https://example.com/feed', $topic );
	}

	/**
	 * Test get_topic_from_link_header with no self link.
	 *
	 * @covers ::get_topic_from_link_header
	 */
	public function test_get_topic_from_link_header_no_self() {
		$link_header = '<https://hub.example.com>; rel="hub"';

		$topic = Subscriber::get_topic_from_link_header( $link_header );

		$this->assertFalse( $topic );
	}

	/**
	 * Test subscribe fires actions.
	 *
	 * @covers ::subscribe
	 */
	public function test_subscribe_fires_action() {
		$action_fired = false;
		$captured     = array();

		\add_action(
			'websub_pre_subscribe',
			function ( $topic, $id, $hub ) use ( &$action_fired, &$captured ) {
				$action_fired      = true;
				$captured['topic'] = $topic;
				$captured['id']    = $id;
				$captured['hub']   = $hub;
			},
			10,
			3
		);

		// Mock HTTP request to avoid actual network call.
		\add_filter(
			'pre_http_request',
			function () {
				return array(
					'response' => array( 'code' => 202 ),
					'body'     => '',
				);
			}
		);

		Subscriber::subscribe(
			'https://example.com/feed',
			'test-sub-1',
			array( 'hub_url' => 'https://hub.example.com' )
		);

		$this->assertTrue( $action_fired );
		$this->assertEquals( 'https://example.com/feed', $captured['topic'] );
		$this->assertEquals( 'test-sub-1', $captured['id'] );
		$this->assertEquals( 'https://hub.example.com', $captured['hub'] );
	}

	/**
	 * Test subscribe_args filter.
	 *
	 * @covers ::subscribe
	 */
	public function test_subscribe_args_filter() {
		$filter_called = false;

		\add_filter(
			'websub_subscribe_args',
			// phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed, VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
			function ( $args, $topic, $id ) use ( &$filter_called ) {
				$filter_called   = true;
				$args['hub_url'] = 'https://filtered-hub.example.com';
				$args['secret']  = 'filtered-secret';
				return $args;
			},
			10,
			3
		);

		$captured_hub = '';
		\add_action(
			'websub_pre_subscribe',
			function ( $topic, $id, $hub ) use ( &$captured_hub ) {
				$captured_hub = $hub;
			},
			10,
			3
		);

		// Mock HTTP request.
		\add_filter(
			'pre_http_request',
			function () {
				return array(
					'response' => array( 'code' => 202 ),
					'body'     => '',
				);
			}
		);

		Subscriber::subscribe( 'https://example.com/feed', 'test-sub-2', array() );

		$this->assertTrue( $filter_called );
		$this->assertEquals( 'https://filtered-hub.example.com', $captured_hub );
	}

	/**
	 * Test subscribe passes the request URL as the second argument to the
	 * `http_headers_useragent` filter.
	 *
	 * Since WordPress 5.1 the `http_headers_useragent` filter receives the
	 * request URL as a second argument. A callback that requires it must not
	 * trigger an ArgumentCountError.
	 *
	 * @covers ::subscribe
	 */
	public function test_subscribe_user_agent_filter_receives_url() {
		$captured_url = null;

		\add_filter(
			'http_headers_useragent',
			function ( $user_agent, $url ) use ( &$captured_url ) {
				$captured_url = $url;
				return $user_agent;
			},
			10,
			2
		);

		// Mock HTTP request to avoid actual network call.
		\add_filter(
			'pre_http_request',
			function () {
				return array(
					'response' => array( 'code' => 202 ),
					'body'     => '',
				);
			}
		);

		Subscriber::subscribe(
			'https://example.com/feed',
			'test-sub-ua',
			array( 'hub_url' => 'https://hub.example.com' )
		);

		$this->assertEquals( 'https://hub.example.com', $captured_url );
	}

	/**
	 * Data for test_discover_hub_from_feed.
	 *
	 * @return array[] Feed body.
	 */
	public function feed_provider() {
		return array(
			'atom'               => array( '<feed xmlns="http://www.w3.org/2005/Atom"><link rel="hub" href="https://hub.example.com/"/></feed>' ),
			'rss with atom:link' => array( '<rss xmlns:atom="http://www.w3.org/2005/Atom"><channel><atom:link rel="hub" href="https://hub.example.com/"/></channel></rss>' ),
			'rss with link'      => array( '<rss><channel><link rel="hub" href="https://hub.example.com/"/></channel></rss>' ),
		);
	}

	/**
	 * Test discover_hub finds the hub in Atom and RSS feeds.
	 *
	 * @dataProvider feed_provider
	 *
	 * @covers ::discover_hub
	 *
	 * @param string $body The feed body.
	 */
	public function test_discover_hub_from_feed( $body ) {
		\add_filter(
			'pre_http_request',
			static function () use ( $body ) {
				return array(
					'headers'  => array(),
					'response' => array( 'code' => 200 ),
					'body'     => $body,
				);
			}
		);

		$this->assertSame( 'https://hub.example.com/', Subscriber::discover_hub( 'https://example.com/feed' ) );
	}

	/**
	 * Data for test_subscribe_uses_discovered_self_url.
	 *
	 * @return array[] Link header, body, expected hub.topic.
	 */
	public function discovery_provider() {
		return array(
			'link header'   => array( '<https://hub.example.com/>; rel="hub", <https://example.com/feed/>; rel="self"', '', 'https://example.com/feed/' ),
			'atom feed'     => array( '', '<feed xmlns="http://www.w3.org/2005/Atom"><link rel="hub" href="https://hub.example.com/"/><link rel="self" href="https://example.com/feed/"/></feed>', 'https://example.com/feed/' ),
			'rss feed'      => array( '', '<rss xmlns:atom="http://www.w3.org/2005/Atom"><channel><atom:link rel="hub" href="https://hub.example.com/"/><atom:link rel="self" href="https://example.com/feed/"/></channel></rss>', 'https://example.com/feed/' ),
			'no self link'  => array( '<https://hub.example.com/>; rel="hub"', '', 'https://example.com/feed' ),
			'self in body'  => array( '<https://hub.example.com/>; rel="hub"', '<feed xmlns="http://www.w3.org/2005/Atom"><link rel="self" href="https://example.com/feed/"/></feed>', 'https://example.com/feed/' ),
			'relative self' => array( '<https://hub.example.com/>; rel="hub", </feed/>; rel="self"', '', 'https://example.com/feed/' ),
			'invalid self'  => array( '<https://hub.example.com/>; rel="hub", <mailto:me@example.com>; rel="self"', '', 'https://example.com/feed' ),
		);
	}

	/**
	 * Test subscribe sends the "self" URL found during discovery as hub.topic.
	 *
	 * @see https://www.w3.org/TR/websub/#subscriber-sends-subscription-request
	 *
	 * @dataProvider discovery_provider
	 *
	 * @covers ::subscribe
	 * @covers ::discover_hub
	 *
	 * @param string $link_header The Link header of the topic.
	 * @param string $body        The body of the topic.
	 * @param string $expected    The expected hub.topic.
	 */
	public function test_subscribe_uses_discovered_self_url( $link_header, $body, $expected ) {
		$request = array();
		\add_filter(
			'pre_http_request',
			static function ( $preempt, $args, $url ) use ( &$request, $link_header, $body ) {
				if ( 'POST' === $args['method'] ) {
					$request = array(
						'url'  => $url,
						'body' => $args['body'],
					);
					return array(
						'headers'  => array(),
						'response' => array( 'code' => 202 ),
						'body'     => '',
					);
				}

				return array(
					'headers'  => array( 'link' => $link_header ),
					'response' => array( 'code' => 200 ),
					'body'     => $body,
				);
			},
			10,
			3
		);

		$topic     = '';
		$requested = array();
		\add_action(
			'websub_subscribe_success',
			static function ( $topic_url ) use ( &$topic ) {
				$topic = $topic_url;
			}
		);
		\add_action(
			'websub_pre_subscribe',
			static function ( $topic_url, $subscription_id, $hub_url, $requested_url ) use ( &$requested ) {
				$requested[] = $requested_url;
			},
			10,
			4
		);
		\add_action(
			'websub_subscribe_success',
			static function ( $topic_url, $subscription_id, $response, $requested_url ) use ( &$requested ) {
				$requested[] = $requested_url;
			},
			10,
			4
		);

		Subscriber::subscribe( 'https://example.com/feed', 'sub-1' );

		$this->assertSame( array( 'https://example.com/feed', 'https://example.com/feed' ), $requested );

		$this->assertSame( 'https://hub.example.com/', $request['url'] );
		$this->assertSame( $expected, $request['body']['hub.topic'] );
		$this->assertSame( $expected, $topic );
	}

	/**
	 * Test subscribe refuses a secret of 200 bytes or more.
	 *
	 * @see https://www.w3.org/TR/websub/#subscriber-sends-subscription-request
	 *
	 * @covers ::subscribe
	 */
	public function test_subscribe_secret_too_long() {
		$requests = 0;
		\add_filter(
			'pre_http_request',
			static function () use ( &$requests ) {
				++$requests;
				return array(
					'headers'  => array(),
					'response' => array( 'code' => 202 ),
					'body'     => '',
				);
			}
		);

		$result = Subscriber::subscribe(
			'https://example.com/feed',
			'sub-1',
			array(
				'hub_url' => 'https://hub.example.com',
				'secret'  => \str_repeat( 'a', 200 ),
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 'websub_invalid_secret', $result->get_error_code() );
		$this->assertSame( 0, $requests );

		$result = Subscriber::subscribe(
			'https://example.com/feed',
			'sub-1',
			array(
				'hub_url' => 'https://hub.example.com',
				'secret'  => \str_repeat( 'a', 199 ),
			)
		);

		$this->assertNotWPError( $result );
		$result = Subscriber::subscribe(
			'https://example.com/feed',
			'sub-1',
			array(
				'hub_url' => 'https://hub.example.com',
				'secret'  => array( 'a' ),
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 'websub_invalid_secret', $result->get_error_code() );

		$result = Subscriber::subscribe(
			'https://example.com/feed',
			'sub-1',
			array(
				'hub_url' => 'https://hub.example.com',
				'secret'  => null,
			)
		);

		$this->assertNotWPError( $result );
	}

	/**
	 * Test HTML discovery only uses links in the head.
	 *
	 * @see https://www.w3.org/TR/websub/#security-considerations
	 *
	 * @covers ::discover_hub
	 */
	public function test_discover_hub_html_head_only() {
		$body = '';
		\add_filter(
			'pre_http_request',
			static function () use ( &$body ) {
				return array(
					'headers'  => array(),
					'response' => array( 'code' => 200 ),
					'body'     => $body,
				);
			}
		);

		$body = '<!DOCTYPE html><html><head><link rel="hub" href="https://hub.example.com/"></head><body></body></html>';
		$this->assertSame( 'https://hub.example.com/', Subscriber::discover_hub( 'https://example.com/' ) );

		$body = '<!DOCTYPE html><html><head><title>Test</title></head><body><link rel="hub" href="https://evil.example.com/"></body></html>';
		$this->assertWPError( Subscriber::discover_hub( 'https://example.com/' ) );

		// The end tag of the head is optional in HTML.
		$body = '<!DOCTYPE html><html><head><link rel="hub" href="https://hub.example.com/"><body></body></html>';
		$this->assertSame( 'https://hub.example.com/', Subscriber::discover_hub( 'https://example.com/' ) );

		$body = '<!DOCTYPE html><html><head><title>Test</title><body><link rel="hub" href="https://evil.example.com/"></body></html>';
		$this->assertWPError( Subscriber::discover_hub( 'https://example.com/' ) );
	}

	/**
	 * Test links inside feed item content are not used for discovery.
	 *
	 * @covers ::discover_hub
	 */
	public function test_discover_hub_ignores_links_in_feed_content() {
		$body = '';
		\add_filter(
			'pre_http_request',
			static function () use ( &$body ) {
				return array(
					'headers'  => array(),
					'response' => array( 'code' => 200 ),
					'body'     => $body,
				);
			}
		);

		$item = '<item><description><![CDATA[<link rel="hub" href="https://evil.example/"><link rel="self" href="https://evil.example/feed">]]></description></item>';

		$body = '<rss><channel>' . $item . '</channel></rss>';
		$this->assertWPError( Subscriber::discover_hub( 'https://example.com/feed' ) );

		$body     = '<rss xmlns:atom="http://www.w3.org/2005/Atom"><channel><atom:link rel="hub" href="https://hub.example.com/"/>' . $item . '</channel></rss>';
		$self_url = 'not set';
		$this->assertSame( 'https://hub.example.com/', Subscriber::discover_hub( 'https://example.com/feed', $self_url ) );
		$this->assertNull( $self_url );
	}

	/**
	 * Test XHTML pages, which parse as XML, are still discovered.
	 *
	 * @covers ::discover_hub
	 */
	public function test_discover_hub_xhtml() {
		\add_filter(
			'pre_http_request',
			static function () {
				return array(
					'headers'  => array(),
					'response' => array( 'code' => 200 ),
					'body'     => '<html xmlns="http://www.w3.org/1999/xhtml"><head><link rel="hub" href="https://hub.example.com/"/></head><body/></html>',
				);
			}
		);

		$this->assertSame( 'https://hub.example.com/', Subscriber::discover_hub( 'https://example.com/' ) );
	}
}
