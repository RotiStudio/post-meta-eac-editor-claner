<?php
/**
 * Tests of the REST routes: access, arguments and response shapes.
 *
 * @package PostMetaEAC_RotiStudio
 */

namespace RotiStudio\PostMetaEacRotistudio\Tests\Unit;

use Brain\Monkey\Functions;
use RSPMEAC_REST_Controller;
use WP_REST_Request;

/**
 * RSPMEAC_REST_Controller.
 */
final class RestTest extends TestCase {

	/**
	 * Registered routes: route => definition.
	 *
	 * @var array
	 */
	private $routes = array();

	/**
	 * Collects the routes.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'register_rest_route' )->alias(
			function ( $namespace, $route, $args ) {
				$this->routes[ $route ] = isset( $args['methods'] ) ? array( $args ) : $args;
				return true;
			}
		);
		Functions\when( 'rest_authorization_required_code' )->justReturn( 401 );
		Functions\when( 'wp_is_serving_rest_request' )->justReturn( false );
		$this->set_options( array() );
		RSPMEAC_REST_Controller::register_routes();
	}

	/**
	 * Requests and whether they are allowed.
	 *
	 * @return array
	 */
	public function provide_access() {
		return array(
			'administrator with nonce'         => array( false, 'valid', true, true ),
			'nonce as query parameter'         => array( false, 'param', true, true ),
			'no nonce (not from the admin)'    => array( false, null, true, 'rspmeac_admin_only' ),
			'wrong nonce'                      => array( false, 'wrong', true, 'rspmeac_admin_only' ),
			'logged in without the capability' => array( false, 'valid', false, 'rest_forbidden' ),
			'application password'             => array( true, 'valid', true, 'rspmeac_admin_only' ),
			'token auth without the cookie'    => array( false, 'valid', true, 'rspmeac_admin_only', 0 ),
			'anonymous'                        => array( false, 'valid', true, 'rspmeac_admin_only', 0, 0 ),
		);
	}

	/**
	 * Only the admin app of a capable user gets in.
	 *
	 * @dataProvider provide_access
	 *
	 * @param bool        $app_password Whether an application password authenticated the request.
	 * @param string|null $nonce        Nonce kind.
	 * @param bool        $can          Whether the user has the capability.
	 * @param true|string $expected     True, or the expected error code.
	 * @param int         $cookie_user  User id of the login cookie.
	 * @param int         $user         Current user id.
	 */
	public function test_permission( $app_password, $nonce, $can, $expected, $cookie_user = 7, $user = 7 ) {
		Functions\when( 'get_current_user_id' )->justReturn( $user );
		Functions\when( 'wp_validate_auth_cookie' )->justReturn( $cookie_user ? $cookie_user : false );
		Functions\when( 'did_action' )->justReturn( $app_password ? 1 : 0 );
		Functions\when( 'wp_verify_nonce' )->alias(
			static function ( $value, $action ) {
				return 'wp_rest' === $action && 'good-nonce' === $value ? 1 : false;
			}
		);
		Functions\when( 'current_user_can' )->justReturn( $can );

		$headers = 'valid' === $nonce ? array( 'X-WP-Nonce' => 'good-nonce' ) : array();
		$headers = 'wrong' === $nonce ? array( 'X-WP-Nonce' => 'bad' ) : $headers;
		$params  = 'param' === $nonce ? array( '_wpnonce' => 'good-nonce' ) : array();

		$result = RSPMEAC_REST_Controller::permission( new WP_REST_Request( $params, $headers ) );

		if ( true === $expected ) {
			$this->assertTrue( $result );
		} else {
			$this->assertSame( $expected, $result->get_error_code() );
		}
	}

	public function test_every_route_uses_the_permission_check() {
		$this->assertCount( 11, $this->routes );
		foreach ( $this->routes as $route => $endpoints ) {
			foreach ( $endpoints as $endpoint ) {
				$this->assertSame( array( RSPMEAC_REST_Controller::class, 'permission' ), $endpoint['permission_callback'], $route );
			}
		}
	}

	public function test_meta_keys_never_appear_in_a_route_path() {
		foreach ( array_keys( $this->routes ) as $route ) {
			$this->assertStringNotContainsString( '(?P<', $route );
		}
	}

	public function test_table_arguments_are_bounded() {
		$args = $this->routes['/meta-keys'][0]['args'];

		$this->assertSame( 10, $args['per_page']['minimum'] );
		$this->assertSame( 500, $args['per_page']['maximum'] );
		$this->assertSame( array( 'meta_key', 'source', 'count', 'size' ), $args['orderby']['enum'] );
		$this->assertSame( 99, $args['search']['maxLength'] );
	}

	public function test_operation_values_are_kept_verbatim() {
		$args = $this->routes['/operations/batch'][0]['args'];

		$this->assertArrayNotHasKey( 'sanitize_callback', $args['new_value'] );
		$this->assertArrayNotHasKey( 'default', $args['new_value'] );
		$this->assertSame( 'rest_validate_request_arg', $args['meta_key']['validate_callback'] );
		$this->assertArrayNotHasKey( 'sanitize_callback', $args['search'] );
		$this->assertSame( "a\\b%<x>", call_user_func( $args['meta_key']['sanitize_callback'], "a\\b%<x>\0" ) );
		$this->assertSame( '^[a-z0-9_-]{8,64}\\z', $args['op_id']['pattern'] );
	}

	public function test_search_arguments_drop_tags_but_keep_backslashes() {
		$args = $this->routes['/meta-keys'][0]['args'];

		// Custom sanitizers skip core's schema check, so every one validates explicitly.
		foreach ( $args as $name => $arg ) {
			if ( isset( $arg['sanitize_callback'] ) ) {
				$this->assertSame( 'rest_validate_request_arg', $arg['validate_callback'], $name );
			}
		}
		$this->assertSame( 'a<b', call_user_func( $args['search_key']['sanitize_callback'], 'a<b' ) );

		$this->assertSame( 'a\\"b', call_user_func( $args['search']['sanitize_callback'], 'a\\"<i>b</i>' ) );
	}

	public function test_batch_response_never_echoes_the_texts() {
		Functions\when( 'get_current_user_id' )->justReturn( 1 );
		Functions\when( 'rest_ensure_response' )->returnArg();
		$this->fake_wpdb();

		$response = RSPMEAC_REST_Controller::preview_batch(
			new WP_REST_Request(
				array(
					'meta_key'      => 'k',
					'action'        => 'search_replace_value',
					'search'        => 'secret-search',
					'replace'       => 'secret-replace',
					'new_value'     => '',
					'cursor'        => 0,
					'completed'     => 0,
					'preview_limit' => 5,
				)
			)
		);

		$this->assertTrue( $response['dry_run'] );
		$this->assertStringNotContainsString( 'secret', wp_json_encode( $response ) );
	}

	public function test_busy_error_gets_status_409() {
		$this->fake_wpdb()->option_rows['rspmeac_lock_op_' . md5( 'k' )] = time() . ':otherrequest';
		Functions\when( 'get_current_user_id' )->justReturn( 1 );

		$response = RSPMEAC_REST_Controller::run_batch(
			new WP_REST_Request(
				array(
					'meta_key'  => 'k',
					'action'    => 'delete',
					'op_id'     => 'op12345678',
					'cursor'    => 0,
					'new_value' => '',
					'search'    => '',
					'replace'   => '',
				)
			)
		);

		$this->assertSame( 'rspmeac_busy', $response->get_error_code() );
		$this->assertSame(
			array(
				'retry_after' => 5,
				'status'      => 409,
			),
			$response->get_error_data()
		);
	}

	public function test_row_has_raw_values_and_labels() {
		$row = RSPMEAC_REST_Controller::format_row(
			array(
				'meta_key'   => 'k',
				'exists'     => true,
				'source'     => '',
				'post_types' => array( 'post' ),
				'counts'     => array( 'post' => 1500 ),
				'count'      => 1500,
				'size_bytes' => 1048576,
				'sample'     => 'v',
			)
		);

		$this->assertSame( 1500, $row['count'] );
		$this->assertSame( '1,500', $row['count_label'] );
		$this->assertSame( '1.00 MB', $row['size_label'] );
		$this->assertSame( array( 'post' ), $row['post_types'] );
	}

	/**
	 * Value-writing actions and whether they need unfiltered_html.
	 *
	 * @return array
	 */
	public function provide_write_actions() {
		return array(
			'overwrite'       => array( 'overwrite', true ),
			'replace values'  => array( 'search_replace_value', true ),
			'replace keys'    => array( 'search_replace_value_and_key', true ),
			'delete'          => array( 'delete', false ),
			'clear the value' => array( 'delete_value', false ),
		);
	}

	/**
	 * Regression (audit M2): without unfiltered_html (multisite site admins)
	 * no new value can be written, because it may reach the front end unescaped.
	 *
	 * @dataProvider provide_write_actions
	 *
	 * @param string $action  Action.
	 * @param bool   $blocked Whether it is refused.
	 */
	public function test_writing_values_needs_unfiltered_html( $action, $blocked ) {
		Functions\when( 'get_current_user_id' )->justReturn( 1 );
		Functions\when( 'user_can' )->justReturn( false );
		$this->fake_wpdb()->option_rows['rspmeac_lock_op_' . md5( 'k' )] = time() . ':otherrequest';

		$response = RSPMEAC_REST_Controller::run_batch(
			new WP_REST_Request(
				array(
					'meta_key'  => 'k',
					'action'    => $action,
					'op_id'     => 'op12345678',
					'cursor'    => 0,
					'new_value' => 'x',
					'search'    => 'a',
					'replace'   => 'b',
				)
			)
		);

		// Allowed actions reach the engine and find the key busy.
		$this->assertSame( $blocked ? 'rspmeac_unfiltered_html_required' : 'rspmeac_busy', $response->get_error_code() );
	}

	/**
	 * Regression (audit L5): only manage_options may stop another user's operation.
	 */
	public function test_forced_cancel_needs_manage_options() {
		Functions\when( 'get_current_user_id' )->justReturn( 1 );
		Functions\when( 'current_user_can' )->justReturn( false );

		$response = RSPMEAC_REST_Controller::cancel_operation(
			new WP_REST_Request(
				array(
					'meta_key' => 'k',
					'op_id'    => 'release-key',
					'force'    => true,
				)
			)
		);

		$this->assertSame( 'rest_forbidden', $response->get_error_code() );
	}

	public function test_overwrite_without_a_new_value_is_rejected() {
		$response = RSPMEAC_REST_Controller::run_batch(
			new WP_REST_Request(
				array(
					'meta_key' => 'k',
					'action'   => 'overwrite',
					'op_id'    => 'op12345678',
					'cursor'   => 0,
					'search'   => '',
					'replace'  => '',
				)
			)
		);

		$this->assertSame( 'rspmeac_missing_value', $response->get_error_code() );
	}

	public function test_routes_are_hidden_from_the_index() {
		foreach ( $this->routes as $route => $endpoints ) {
			foreach ( $endpoints as $endpoint ) {
				$this->assertFalse( $endpoint['show_in_index'], $route );
			}
		}
	}
}
