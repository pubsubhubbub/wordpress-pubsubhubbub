<?php
/**
 * Subscriber REST Controller
 *
 * @package Pubsubhubbub
 */

namespace Pubsubhubbub\Rest;

use Pubsubhubbub\Subscriber;

/**
 * Subscriber REST Controller
 *
 * Handles WebSub callback endpoint for subscription verification
 * and content distribution.
 *
 * @see https://www.w3.org/TR/websub/#subscriber
 *
 * @package Pubsubhubbub
 */
class Subscriber_Controller extends \WP_REST_Controller {

	/**
	 * Namespace for the REST API.
	 *
	 * @var string
	 */
	public const NAMESPACE = 'pubsubhubbub/1.0';

	/**
	 * Route for the callback endpoint.
	 *
	 * @var string
	 */
	public const ROUTE = '/callback';

	/**
	 * The namespace of this controller's route.
	 *
	 * @var string
	 */
	protected $namespace = self::NAMESPACE;

	/**
	 * The base of this controller's route.
	 *
	 * @var string
	 */
	protected $rest_base = 'callback';

	/**
	 * Register the REST API routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		\register_rest_route(
			$this->namespace,
			self::ROUTE,
			array(
				'args' => array(
					'subscription_id' => array(
						'description'       => 'The consumer-provided subscription identifier.',
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => '__return_true',
					'args'                => array(
						'hub_mode'          => array(
							'description'       => 'The hub.mode parameter.',
							'type'              => 'string',
							'required'          => true,
							'enum'              => array( 'subscribe', 'unsubscribe', 'denied' ),
							'sanitize_callback' => 'sanitize_text_field',
						),
						'hub_topic'         => array(
							'description'       => 'The hub.topic parameter.',
							'type'              => 'string',
							'required'          => true,
							'sanitize_callback' => 'esc_url_raw',
						),
						'hub_challenge'     => array(
							'description'       => 'The hub.challenge parameter.',
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'hub_lease_seconds' => array(
							'description'       => 'The hub.lease_seconds parameter.',
							'type'              => 'integer',
							'sanitize_callback' => 'absint',
						),
						'hub_reason'        => array(
							'description'       => 'The hub.reason parameter.',
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_text_field',
						),
					),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => '__return_true',
				),
			)
		);

		\add_filter( 'rest_pre_serve_request', array( $this, 'serve_challenge' ), 10, 3 );
	}

	/**
	 * Handle verification request from hub (GET).
	 *
	 * @see https://www.w3.org/TR/websub/#hub-verifies-intent
	 *
	 * @param \WP_REST_Request $request The REST request.
	 *
	 * @return \WP_REST_Response|\WP_Error The response.
	 */
	public function get_item( $request ) {
		$subscription_id = $request->get_param( 'subscription_id' );
		$mode            = $request->get_param( 'hub_mode' );
		$topic           = $request->get_param( 'hub_topic' );
		$challenge       = $request->get_param( 'hub_challenge' );
		$reason          = $request->get_param( 'hub_reason' );

		// Per spec, lease seconds must be ignored for unsubscribe.
		$lease_seconds = 'subscribe' === $mode ? $request->get_param( 'hub_lease_seconds' ) : null;

		// Handle denial notification.
		if ( 'denied' === $mode ) {
			/**
			 * Fires when a subscription is denied by the hub.
			 *
			 * @param string $subscription_id The subscription identifier.
			 * @param string $topic           The topic URL.
			 * @param string $reason          The denial reason.
			 */
			\do_action( 'websub_denied', $subscription_id, $topic, $reason );

			return new \WP_REST_Response( '', 200 );
		}

		/**
		 * Filter whether to accept a subscription verification.
		 *
		 * @param bool   $allow           Whether to allow the subscription. Default false.
		 * @param string $subscription_id The subscription identifier.
		 * @param string $topic           The topic URL.
		 * @param string $mode            The mode ('subscribe' or 'unsubscribe').
		 */
		$allow = \apply_filters( 'websub_verify_subscription', false, $subscription_id, $topic, $mode );

		if ( ! $allow ) {
			return new \WP_Error(
				'websub_verification_denied',
				\__( 'Subscription verification denied', 'pubsubhubbub' ),
				array( 'status' => 404 )
			);
		}

		// Challenge is required for subscribe/unsubscribe.
		if ( empty( $challenge ) ) {
			return new \WP_Error(
				'websub_missing_challenge',
				\__( 'Missing hub.challenge parameter', 'pubsubhubbub' ),
				array( 'status' => 400 )
			);
		}

		/**
		 * Fires when a subscription is verified.
		 *
		 * @param string $subscription_id The subscription identifier.
		 * @param string $topic           The topic URL.
		 * @param int|null $lease_seconds The lease duration in seconds, null for unsubscribe.
		 * @param string $mode            The mode ('subscribe' or 'unsubscribe').
		 */
		\do_action( 'websub_verified', $subscription_id, $topic, $lease_seconds, $mode );

		// Return challenge to confirm verification.
		return new \WP_REST_Response( $challenge, 200, array( 'Content-Type' => 'text/plain; charset=utf-8' ) );
	}

	/**
	 * Handle content distribution from hub (POST).
	 *
	 * @see https://www.w3.org/TR/websub/#content-distribution
	 *
	 * @param \WP_REST_Request $request The REST request.
	 *
	 * @return \WP_REST_Response The response.
	 */
	public function create_item( $request ) {
		$subscription_id = $request->get_param( 'subscription_id' );
		$content         = $request->get_body();
		$signature       = $request->get_header( 'X-Hub-Signature' );
		$link_header     = $request->get_header( 'Link' );
		$topic           = $link_header ? Subscriber::get_topic_from_link_header( $link_header ) : '';

		/**
		 * Filter to get the secret for a subscription.
		 *
		 * @param string $secret          The secret. Default empty.
		 * @param string $subscription_id The subscription identifier.
		 */
		$secret = \apply_filters( 'websub_subscription_secret', '', $subscription_id );

		// A subscription with a secret only accepts content with a valid signature.
		if ( $secret ) {
			if ( ! Subscriber::verify_signature( $content, $signature, $secret ) ) {
				/**
				 * Fires when the signature is missing or does not match.
				 *
				 * The content is ignored, but acknowledged with 2xx, as the spec allows.
				 *
				 * @see https://www.w3.org/TR/websub/#signature-validation
				 *
				 * @param string $subscription_id The subscription identifier.
				 * @param string $topic           The topic URL.
				 * @param string $signature       The received signature, empty if missing.
				 */
				\do_action( 'websub_signature_invalid', $subscription_id, $topic, (string) $signature );

				return new \WP_REST_Response( '', 200 );
			}

			/**
			 * Fires when signature verification succeeds.
			 *
			 * @param string $subscription_id The subscription identifier.
			 * @param string $topic           The topic URL.
			 */
			\do_action( 'websub_signature_valid', $subscription_id, $topic );
		}

		/**
		 * Fires when content is received from a hub.
		 *
		 * @param string $subscription_id The subscription identifier.
		 * @param string $topic           The topic URL.
		 * @param string $content         The content body.
		 * @param string $content_type    The content type.
		 */
		\do_action( 'websub_received', $subscription_id, $topic, $content, $request->get_content_type()['value'] ?? '' );

		// Return 200 OK to acknowledge receipt.
		return new \WP_REST_Response( '', 200 );
	}

	/**
	 * Send the callback's plain-text answers as they are instead of JSON-encoding them.
	 *
	 * The hub compares the response body with the challenge it sent, a JSON string would not match.
	 *
	 * @param bool              $served  Whether the request has already been served.
	 * @param \WP_HTTP_Response $result  The response.
	 * @param \WP_REST_Request  $request The request.
	 *
	 * @return bool Whether the request has been served.
	 */
	public function serve_challenge( $served, $result, $request ) {
		if ( $served || '/' . $this->namespace . self::ROUTE !== $request->get_route() ) {
			return $served;
		}

		$data = $result->get_data();

		if ( ! \is_string( $data ) ) {
			return $served;
		}

		echo $data; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized plain text, served as text/plain with nosniff.

		return true;
	}
}
