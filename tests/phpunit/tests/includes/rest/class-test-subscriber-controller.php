<?php
/**
 * Test Subscriber REST Controller.
 *
 * @package Pubsubhubbub
 */

namespace Pubsubhubbub\Tests\Rest;

use Pubsubhubbub\Rest\Subscriber_Controller;
use Pubsubhubbub\Subscriber;

/**
 * Test class for the Subscriber REST Controller.
 *
 * @coversDefaultClass \Pubsubhubbub\Rest\Subscriber_Controller
 */
class Test_Subscriber_Controller extends \WP_Test_REST_Controller_Testcase {

	/**
	 * The callback route.
	 *
	 * @var string
	 */
	const ROUTE = '/' . Subscriber_Controller::NAMESPACE . Subscriber_Controller::ROUTE;

	/**
	 * Allow every verification request.
	 */
	public function set_up() {
		parent::set_up();

		\add_filter( 'websub_verify_subscription', '__return_true' );
	}

	/**
	 * Reset the request globals.
	 */
	public function tear_down() {
		$_GET = array();
		unset( $_SERVER['REQUEST_METHOD'] );

		parent::tear_down();
	}

	/**
	 * Build a verification request.
	 *
	 * @param array $params Query parameters.
	 *
	 * @return \WP_REST_Request The request.
	 */
	private function verification_request( array $params = array() ) {
		$request = new \WP_REST_Request( 'GET', self::ROUTE );
		$request->set_query_params(
			\array_merge(
				array(
					'subscription_id' => 'sub-1',
					'hub_mode'        => 'subscribe',
					'hub_topic'       => 'https://example.com/feed/',
					'hub_challenge'   => 'challenge-123',
				),
				$params
			)
		);

		return $request;
	}

	/**
	 * The callback URL handed to hubs points to the registered route.
	 *
	 * @covers ::register_routes
	 */
	public function test_register_routes() {
		$routes = \rest_get_server()->get_routes();

		$this->assertArrayHasKey( self::ROUTE, $routes );
	}

	/**
	 * The callback URL is valid with and without pretty permalinks.
	 *
	 * @covers \Pubsubhubbub\Subscriber::get_callback_url
	 */
	public function test_callback_url_routes_to_controller() {
		foreach ( array( '', '/%postname%/' ) as $structure ) {
			$this->set_permalink_structure( $structure );

			\parse_str( (string) \wp_parse_url( Subscriber::get_callback_url( 'a&b' ), \PHP_URL_QUERY ), $query );

			$this->assertSame( 'a&b', $query['subscription_id'], $structure );
			$this->assertSame( '' === $structure ? self::ROUTE : null, $query['rest_route'] ?? null, $structure );
		}
	}

	/**
	 * Verification echoes the challenge.
	 *
	 * @covers ::get_item
	 */
	public function test_get_item() {
		$verified = \did_action( 'websub_verified' );
		$response = \rest_do_request( $this->verification_request() );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'challenge-123', $response->get_data() );
		$this->assertSame( $verified + 1, \did_action( 'websub_verified' ) );
	}

	/**
	 * Data for test_get_item_lease_seconds.
	 *
	 * @return array[] Mode and expected lease seconds.
	 */
	public function lease_provider() {
		return array(
			'subscribe'   => array( 'subscribe', 86400 ),
			'unsubscribe' => array( 'unsubscribe', null ),
		);
	}

	/**
	 * Lease seconds are only passed on for subscribe, the spec says to ignore them for unsubscribe.
	 *
	 * @see https://www.w3.org/TR/websub/#hub-verifies-intent
	 *
	 * @dataProvider lease_provider
	 *
	 * @covers ::get_item
	 *
	 * @param string   $mode     The hub.mode.
	 * @param int|null $expected The expected lease seconds.
	 */
	public function test_get_item_lease_seconds( $mode, $expected ) {
		$lease = false;
		\add_action(
			'websub_verified',
			static function ( $subscription_id, $topic, $lease_seconds ) use ( &$lease ) {
				$lease = $lease_seconds;
			},
			10,
			3
		);

		\rest_do_request(
			$this->verification_request(
				array(
					'hub_mode'          => $mode,
					'hub_lease_seconds' => 86400,
				)
			)
		);

		$this->assertSame( $expected, $lease );
	}

	/**
	 * The challenge is sent as the raw body, not as a JSON string.
	 *
	 * @see https://www.w3.org/TR/websub/#hub-verifies-intent
	 *
	 * @covers ::serve_challenge
	 */
	public function test_challenge_is_served_raw() {
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_GET                      = $this->verification_request()->get_query_params();

		$server = \rest_get_server();
		$server->serve_request( self::ROUTE );

		$this->assertSame( 'challenge-123', $server->sent_body );
		$this->assertStringStartsWith( 'text/plain', $server->sent_headers['Content-Type'] );
	}

	/**
	 * Verification is refused unless a consumer accepts it.
	 *
	 * @covers ::get_item
	 */
	public function test_get_item_denied_by_consumer() {
		\remove_filter( 'websub_verify_subscription', '__return_true' );

		$response = \rest_do_request( $this->verification_request() );

		$this->assertErrorResponse( 'websub_verification_denied', $response, 404 );
	}

	/**
	 * Verification needs a challenge.
	 *
	 * @covers ::get_item
	 */
	public function test_get_item_missing_challenge() {
		$response = \rest_do_request( $this->verification_request( array( 'hub_challenge' => '' ) ) );

		$this->assertErrorResponse( 'websub_missing_challenge', $response, 400 );
	}

	/**
	 * A denial notification fires websub_denied.
	 *
	 * @covers ::get_item
	 */
	public function test_get_item_denied_by_hub() {
		$denied   = \did_action( 'websub_denied' );
		$response = \rest_do_request( $this->verification_request( array( 'hub_mode' => 'denied' ) ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $denied + 1, \did_action( 'websub_denied' ) );
	}

	/**
	 * Content distribution fires websub_received with the payload.
	 *
	 * @covers ::create_item
	 */
	public function test_create_item() {
		$received = array();
		$callback = static function ( ...$args ) use ( &$received ) {
			$received = $args;
		};
		\add_action( 'websub_received', $callback, 10, 4 );

		$request = new \WP_REST_Request( 'POST', self::ROUTE );
		$request->set_query_params( array( 'subscription_id' => 'sub-1' ) );
		$request->set_header( 'Content-Type', 'application/atom+xml' );
		$request->set_header( 'Link', '<https://example.com/feed/>; rel="self"' );
		$request->set_body( '<feed/>' );

		$response = \rest_do_request( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'sub-1', 'https://example.com/feed/', '<feed/>', 'application/atom+xml' ), $received );
	}

	/**
	 * A wrong signature fires websub_signature_invalid and is still acknowledged.
	 *
	 * @covers ::create_item
	 */
	public function test_create_item_invalid_signature() {
		$invalid = \did_action( 'websub_signature_invalid' );
		$secret  = static function () {
			return 'secret';
		};
		\add_filter( 'websub_subscription_secret', $secret );

		$request = new \WP_REST_Request( 'POST', self::ROUTE );
		$request->set_query_params( array( 'subscription_id' => 'sub-1' ) );
		$request->set_header( 'X-Hub-Signature', 'sha256=' . \hash_hmac( 'sha256', 'other', 'secret' ) );
		$request->set_body( '<feed/>' );

		$response = \rest_do_request( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $invalid + 1, \did_action( 'websub_signature_invalid' ) );
		$this->assertSame( 0, \did_action( 'websub_received' ) );
	}

	/**
	 * Content without a signature is ignored when the subscription has a secret.
	 *
	 * @see https://www.w3.org/TR/websub/#authenticated-content-distribution
	 *
	 * @covers ::create_item
	 */
	public function test_create_item_missing_signature() {
		\add_filter(
			'websub_subscription_secret',
			static function () {
				return 'secret';
			}
		);

		$request = new \WP_REST_Request( 'POST', self::ROUTE );
		$request->set_query_params( array( 'subscription_id' => 'sub-1' ) );
		$request->set_body( '<feed/>' );

		$response = \rest_do_request( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 1, \did_action( 'websub_signature_invalid' ) );
		$this->assertSame( 0, \did_action( 'websub_received' ) );
	}

	/**
	 * Content with a valid signature is delivered.
	 *
	 * @covers ::create_item
	 */
	public function test_create_item_valid_signature() {
		\add_filter(
			'websub_subscription_secret',
			static function () {
				return 'secret';
			}
		);

		$request = new \WP_REST_Request( 'POST', self::ROUTE );
		$request->set_query_params( array( 'subscription_id' => 'sub-1' ) );
		$request->set_header( 'X-Hub-Signature', 'sha256=' . \hash_hmac( 'sha256', '<feed/>', 'secret' ) );
		$request->set_body( '<feed/>' );

		\rest_do_request( $request );

		$this->assertSame( 1, \did_action( 'websub_signature_valid' ) );
		$this->assertSame( 1, \did_action( 'websub_received' ) );
	}

	/**
	 * Not applicable: the callback is not a collection.
	 *
	 * @doesNotPerformAssertions
	 */
	public function test_get_items() {}

	/**
	 * Not applicable: there is nothing to update.
	 *
	 * @doesNotPerformAssertions
	 */
	public function test_update_item() {}

	/**
	 * Not applicable: there is nothing to delete.
	 *
	 * @doesNotPerformAssertions
	 */
	public function test_delete_item() {}

	/**
	 * Not applicable: there is no stored item.
	 *
	 * @doesNotPerformAssertions
	 */
	public function test_prepare_item() {}

	/**
	 * Not applicable: the callback answers in plain text.
	 *
	 * @doesNotPerformAssertions
	 */
	public function test_get_item_schema() {}

	/**
	 * Not applicable: the callback has no context param.
	 *
	 * @doesNotPerformAssertions
	 */
	public function test_context_param() {}
}
