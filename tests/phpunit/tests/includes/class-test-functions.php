<?php
/**
 * Test functions.
 *
 * @package Pubsubhubbub
 */

namespace Pubsubhubbub\Tests;

use Pubsubhubbub\Publisher;

/**
 * Test class for functions.
 */
class Test_Functions extends \WP_UnitTestCase {

	/**
	 * Test get_hubs function.
	 *
	 * @covers \Pubsubhubbub\get_hubs
	 */
	public function test_get_hubs() {
		$this->assertSame( Publisher::get_hubs(), \Pubsubhubbub\get_hubs() );
	}

	/**
	 * Test backward compatible functions exist.
	 */
	public function test_backward_compatible_functions() {
		$this->assertTrue( function_exists( 'pubsubhubbub_publish_to_hub' ) );
		$this->assertTrue( function_exists( 'pubsubhubbub_get_hubs' ) );
		$this->assertTrue( function_exists( 'pubsubhubbub_show_discovery' ) );
		$this->assertTrue( function_exists( 'pubsubhubbub_get_self_link' ) );
		$this->assertTrue( function_exists( 'pubsubhubbub_get_supported_feed_types' ) );
		$this->assertTrue( function_exists( 'pubsubhubbub_get_supported_comment_feed_types' ) );
	}

	/**
	 * Test namespaced functions exist.
	 */
	public function test_namespaced_functions() {
		$this->assertTrue( function_exists( 'Pubsubhubbub\publish_to_hub' ) );
		$this->assertTrue( function_exists( 'Pubsubhubbub\get_hubs' ) );
		$this->assertTrue( function_exists( 'Pubsubhubbub\show_discovery' ) );
		$this->assertTrue( function_exists( 'Pubsubhubbub\get_self_link' ) );
		$this->assertTrue( function_exists( 'Pubsubhubbub\get_supported_feed_types' ) );
		$this->assertTrue( function_exists( 'Pubsubhubbub\get_supported_comment_feed_types' ) );
	}

	/**
	 * Test supported feed types.
	 *
	 * @covers \Pubsubhubbub\get_supported_feed_types
	 */
	public function test_supported_feed_types() {
		$feed_types = \Pubsubhubbub\get_supported_feed_types();
		$this->assertIsArray( $feed_types );
		$this->assertContains( 'atom', $feed_types );
		$this->assertContains( 'rss2', $feed_types );
	}

	/**
	 * Test supported comment feed types.
	 *
	 * @covers \Pubsubhubbub\get_supported_comment_feed_types
	 */
	public function test_supported_comment_feed_types() {
		$feed_types = \Pubsubhubbub\get_supported_comment_feed_types();
		$this->assertIsArray( $feed_types );
		$this->assertContains( 'atom', $feed_types );
		$this->assertContains( 'rss2', $feed_types );
	}

	/**
	 * Test deprecated pubsubhubbub_supported_feed_types filter still works.
	 *
	 * @covers \Pubsubhubbub\get_supported_feed_types
	 * @expectedDeprecated pubsubhubbub_supported_feed_types
	 */
	public function test_deprecated_supported_feed_types_filter() {
		$filter = function ( $feed_types ) {
			$feed_types[] = 'json';
			return $feed_types;
		};

		\add_filter( 'pubsubhubbub_supported_feed_types', $filter );

		$feed_types = \Pubsubhubbub\get_supported_feed_types();

		$this->assertContains( 'json', $feed_types );
	}

	/**
	 * Test deprecated pubsubhubbub_supported_comment_feed_types filter still works.
	 *
	 * @covers \Pubsubhubbub\get_supported_comment_feed_types
	 * @expectedDeprecated pubsubhubbub_supported_comment_feed_types
	 */
	public function test_deprecated_supported_comment_feed_types_filter() {
		$filter = function ( $feed_types ) {
			$feed_types[] = 'json';
			return $feed_types;
		};

		\add_filter( 'pubsubhubbub_supported_comment_feed_types', $filter );

		$feed_types = \Pubsubhubbub\get_supported_comment_feed_types();

		$this->assertContains( 'json', $feed_types );
	}

	/**
	 * Test websub_supported_feed_types filter works.
	 *
	 * @covers \Pubsubhubbub\get_supported_feed_types
	 */
	public function test_websub_supported_feed_types_filter() {
		$filter = function ( $feed_types ) {
			$feed_types[] = 'rdf';
			return $feed_types;
		};

		\add_filter( 'websub_supported_feed_types', $filter );

		$feed_types = \Pubsubhubbub\get_supported_feed_types();

		$this->assertContains( 'rdf', $feed_types );
	}

	/**
	 * Test that deprecated filter runs before new filter for supported feed types.
	 *
	 * @covers \Pubsubhubbub\get_supported_feed_types
	 * @expectedDeprecated pubsubhubbub_supported_feed_types
	 */
	public function test_deprecated_supported_feed_types_filter_runs_before_new() {
		$order = array();

		$deprecated_filter = function ( $types ) use ( &$order ) {
			$order[] = 'deprecated';
			return $types;
		};

		$new_filter = function ( $types ) use ( &$order ) {
			$order[] = 'new';
			return $types;
		};

		\add_filter( 'pubsubhubbub_supported_feed_types', $deprecated_filter );
		\add_filter( 'websub_supported_feed_types', $new_filter );

		\Pubsubhubbub\get_supported_feed_types();

		$this->assertEquals( array( 'deprecated', 'new' ), $order );
	}

	/**
	 * Test pubsubhubbub_show_discovery_for_feed_types filter receives the supported feed types.
	 *
	 * @covers \Pubsubhubbub\show_discovery
	 * @expectedDeprecated pubsubhubbub_show_discovery_for_feed_types
	 */
	public function test_deprecated_show_discovery_for_feed_types_filter() {
		$received = null;
		\add_filter(
			'pubsubhubbub_show_discovery_for_feed_types',
			static function ( $feed_types ) use ( &$received ) {
				$received = $feed_types;
				return $feed_types;
			}
		);

		\Pubsubhubbub\show_discovery();

		$this->assertSame( \Pubsubhubbub\get_supported_feed_types(), $received );
	}

	/**
	 * Test pubsubhubbub_show_discovery_for_comment_feed_types filter receives the supported comment feed types.
	 *
	 * @covers \Pubsubhubbub\show_discovery
	 * @expectedDeprecated pubsubhubbub_show_discovery_for_comment_feed_types
	 */
	public function test_deprecated_show_discovery_for_comment_feed_types_filter() {
		$received = null;
		\add_filter(
			'pubsubhubbub_show_discovery_for_comment_feed_types',
			static function ( $feed_types ) use ( &$received ) {
				$received = $feed_types;
				return $feed_types;
			}
		);

		\Pubsubhubbub\show_discovery();

		$this->assertSame( \Pubsubhubbub\get_supported_comment_feed_types(), $received );
	}

	/**
	 * Test websub_show_discovery_for_feed_types filter receives the supported feed types.
	 *
	 * @covers \Pubsubhubbub\show_discovery
	 */
	public function test_websub_show_discovery_for_feed_types_filter() {
		$received = null;
		\add_filter(
			'websub_show_discovery_for_feed_types',
			static function ( $feed_types ) use ( &$received ) {
				$received = $feed_types;
				return $feed_types;
			}
		);

		\Pubsubhubbub\show_discovery();

		$this->assertSame( \Pubsubhubbub\get_supported_feed_types(), $received );
	}

	/**
	 * Test websub_show_discovery_for_comment_feed_types filter receives the supported comment feed types.
	 *
	 * @covers \Pubsubhubbub\show_discovery
	 */
	public function test_websub_show_discovery_for_comment_feed_types_filter() {
		$received = null;
		\add_filter(
			'websub_show_discovery_for_comment_feed_types',
			static function ( $feed_types ) use ( &$received ) {
				$received = $feed_types;
				return $feed_types;
			}
		);

		\Pubsubhubbub\show_discovery();

		$this->assertSame( \Pubsubhubbub\get_supported_comment_feed_types(), $received );
	}

	/**
	 * Test get_self_link keeps the port of the home URL.
	 *
	 * @covers \Pubsubhubbub\get_self_link
	 */
	public function test_get_self_link_keeps_port() {
		$request_uri            = $_SERVER['REQUEST_URI'] ?? null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$_SERVER['REQUEST_URI'] = '/feed/';
		\add_filter(
			'home_url',
			static function () {
				return 'http://example.org:8080';
			}
		);

		$self_link = \Pubsubhubbub\get_self_link();

		$_SERVER['REQUEST_URI'] = $request_uri;

		$this->assertSame( 'http://example.org:8080/feed/', $self_link );
	}
}
