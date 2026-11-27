<?php
/**
 * REST routes of the admin app (namespace rspmeac/v1).
 *
 * @package PostMetaEAC_RotiStudio
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST routes used by the plugin's admin screens.
 *
 * The routes serve the admin app only: every request needs the plugin
 * capability and a logged-in browser session with the core 'wp_rest' nonce
 * (sent by apiFetch as X-WP-Nonce). Requests authenticated another way, such
 * as application passwords, are refused. Meta keys never appear in a URL
 * path; they travel in the query string or the JSON body.
 *
 * @internal
 */
final class RSPMEAC_REST_Controller {

	/**
	 * Route namespace.
	 */
	const NAMESPACE_V1 = 'rspmeac/v1';

	/**
	 * User option that stores the dismissal of the backup notice (per site).
	 */
	const NOTICE_OPTION = 'rspmeac_backup_notice_dismissed';

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public static function register_routes() {
		$rspmeac_permission = array( __CLASS__, 'permission' );
		$rspmeac_meta_keys  = array(
			'type'     => 'array',
			'items'    => array( 'type' => 'string' ),
			'maxItems' => 500,
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/overview',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'get_overview' ),
					'permission_callback' => $rspmeac_permission,
					'show_in_index'       => false,
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( __CLASS__, 'delete_overview' ),
					'permission_callback' => $rspmeac_permission,
					'show_in_index'       => false,
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/overview/rebuild',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'rebuild_overview' ),
				'permission_callback' => $rspmeac_permission,
				'show_in_index'       => false,
			)
		);

		// POST, although it only reads: the search text can be a stored value
		// (an email address, an order key), and a query string ends up in the
		// access logs of the web server and of proxies.
		register_rest_route(
			self::NAMESPACE_V1,
			'/meta-keys',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'get_meta_keys' ),
				'permission_callback' => $rspmeac_permission,
				'show_in_index'       => false,
				'args'                => array(
					'page'               => array(
						'type'    => 'integer',
						'minimum' => 1,
						'default' => 1,
					),
					'per_page'           => array(
						'type'    => 'integer',
						'minimum' => RSPMEAC_Settings::MIN_ITEMS_PER_PAGE,
						'maximum' => RSPMEAC_Settings::MAX_ITEMS_PER_PAGE,
					),
					'orderby'            => array(
						'type'    => 'string',
						'enum'    => RSPMEAC_Meta_Query::ORDERBY,
						'default' => 'meta_key',
					),
					'order'              => array(
						'type'    => 'string',
						'enum'    => array( 'asc', 'desc' ),
						'default' => 'asc',
					),
					'filter_meta_key'    => self::search_arg(),
					'filter_post_type_s' => self::search_arg(),
					'filter_source'      => self::search_arg(),
					'filter_post_type'   => self::search_arg(),
					'search'             => self::search_arg( RSPMEAC_Meta_Query::SEARCH_MAX_LENGTH ),
					'search_in'          => array(
						'type'    => 'string',
						'enum'    => RSPMEAC_Meta_Query::SEARCH_IN,
						'default' => 'all',
					),
					'search_key'         => self::meta_key_arg( false ),
					'search_source'      => self::search_arg(),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/meta-keys/suggest',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'suggest_meta_keys' ),
				'permission_callback' => $rspmeac_permission,
				'show_in_index'       => false,
				'args'                => array(
					'search'   => self::search_arg(),
					'limit'    => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 50,
						'default' => 20,
					),
					'selected' => self::meta_key_arg( false ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/meta-keys/refresh',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'refresh_meta_keys' ),
				'permission_callback' => $rspmeac_permission,
				'show_in_index'       => false,
				'args'                => array(
					'meta_keys' => array_merge(
						$rspmeac_meta_keys,
						array(
							'required' => true,
							'minItems' => 1,
						)
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/operations/count',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'count_operation' ),
				'permission_callback' => $rspmeac_permission,
				'show_in_index'       => false,
				'args'                => array(
					'action'    => self::action_arg(),
					'meta_keys' => array_merge( $rspmeac_meta_keys, array( 'default' => array() ) ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/operations/batch',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'run_batch' ),
				'permission_callback' => $rspmeac_permission,
				'show_in_index'       => false,
				'args'                => self::operation_args( false ),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/operations/preview',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'preview_batch' ),
				'permission_callback' => $rspmeac_permission,
				'show_in_index'       => false,
				'args'                => self::operation_args( true ),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/operations/cancel',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'cancel_operation' ),
				'permission_callback' => $rspmeac_permission,
				'show_in_index'       => false,
				'args'                => array(
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Route argument, not a database query argument.
					'meta_key' => self::meta_key_arg( true ),
					'op_id'    => self::op_id_arg( true ),
					'force'    => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/settings',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'get_settings' ),
					'permission_callback' => $rspmeac_permission,
					'show_in_index'       => false,
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'update_settings' ),
					'permission_callback' => $rspmeac_permission,
					'show_in_index'       => false,
					'args'                => array(
						'process_speed'  => array(
							'type' => 'integer',
							'enum' => RSPMEAC_Settings::PROCESS_SPEEDS,
						),
						'items_per_page' => array(
							'type'    => 'integer',
							'minimum' => RSPMEAC_Settings::MIN_ITEMS_PER_PAGE,
							'maximum' => RSPMEAC_Settings::MAX_ITEMS_PER_PAGE,
						),
						'keep_data'      => array( 'type' => 'boolean' ),
						'fluid_width'    => array( 'type' => 'boolean' ),
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/notices/backup',
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => array( __CLASS__, 'dismiss_backup_notice' ),
				'permission_callback' => $rspmeac_permission,
				'show_in_index'       => false,
			)
		);
	}

	/**
	 * Permission check of every route.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public static function permission( $request ) {
		// Translations are needed by the plugin's own routes only.
		rspmeac_load_textdomain();

		if ( did_action( 'application_password_did_authenticate' ) ) {
			return new WP_Error( 'rspmeac_admin_only', __( 'These routes can only be used from the plugin admin screens.', 'post-meta-eac-rotistudio' ), array( 'status' => 403 ) );
		}

		// The user must come from the login cookie of this browser session, not
		// from another authentication method (JWT, OAuth, Basic Auth plugins).
		$rspmeac_user_id = get_current_user_id();
		if ( $rspmeac_user_id < 1 || (int) wp_validate_auth_cookie( '', 'logged_in' ) !== $rspmeac_user_id ) {
			return new WP_Error( 'rspmeac_admin_only', __( 'These routes can only be used from the plugin admin screens.', 'post-meta-eac-rotistudio' ), array( 'status' => rest_authorization_required_code() ) );
		}

		// Cookie authentication with the core REST nonce: the request comes from
		// an admin screen of this browser session.
		$rspmeac_nonce = $request->get_header( 'X-WP-Nonce' );
		if ( null === $rspmeac_nonce ) {
			$rspmeac_nonce = $request->get_param( '_wpnonce' );
		}
		if ( ! is_string( $rspmeac_nonce ) || ! wp_verify_nonce( $rspmeac_nonce, 'wp_rest' ) ) {
			return new WP_Error( 'rspmeac_admin_only', __( 'These routes can only be used from the plugin admin screens.', 'post-meta-eac-rotistudio' ), array( 'status' => rest_authorization_required_code() ) );
		}

		if ( true !== current_user_can( rspmeac_get_capability() ) ) {
			return new WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to do that.', 'post-meta-eac-rotistudio' ), array( 'status' => rest_authorization_required_code() ) );
		}

		return true;
	}

	/**
	 * Schema of a free-text search or filter argument.
	 *
	 * @param int $max_length Maximum length (0: none).
	 * @return array
	 */
	private static function search_arg( $max_length = 0 ) {
		$rspmeac_arg = array(
			'type'              => 'string',
			'default'           => '',
			// A custom sanitizer replaces core's schema check, so validate explicitly.
			'validate_callback' => 'rest_validate_request_arg',
			'sanitize_callback' => static function ( $value ) {
				// The value must stay verbatim to match stored data; tags and null bytes are removed.
				return RSPMEAC_Meta_Query::clean_search_input( wp_slash( (string) $value ) );
			},
		);

		if ( $max_length > 0 ) {
			$rspmeac_arg['maxLength'] = $max_length;
		}

		return $rspmeac_arg;
	}

	/**
	 * Schema of a meta key argument (kept verbatim: no tag stripping, no trimming).
	 *
	 * @param bool $required Whether the argument is required.
	 * @return array
	 */
	private static function meta_key_arg( $required ) {
		$rspmeac_arg = array(
			'type'              => 'string',
			'validate_callback' => 'rest_validate_request_arg',
			'sanitize_callback' => static function ( $value ) {
				return rspmeac_normalize_meta_key( $value );
			},
		);

		if ( $required ) {
			$rspmeac_arg['required'] = true;
		} else {
			$rspmeac_arg['default'] = '';
		}

		return $rspmeac_arg;
	}

	/**
	 * Schema of the action argument.
	 *
	 * @return array
	 */
	private static function action_arg() {
		return array(
			'type'     => 'string',
			'enum'     => RSPMEAC_Operation::actions(),
			'required' => true,
		);
	}

	/**
	 * Schema of the operation id.
	 *
	 * @param bool $required Whether the id is required.
	 * @return array
	 */
	private static function op_id_arg( $required ) {
		return array(
			'type'     => 'string',
			'pattern'  => '^[a-z0-9_-]{8,64}\\z',
			'required' => $required,
		);
	}

	/**
	 * Arguments of a batch or a dry-run batch.
	 *
	 * New value, search and replace stay verbatim: the service rejects
	 * invalid UTF-8 and strips null bytes, nothing else.
	 *
	 * @param bool $dry_run Whether the route runs a dry run.
	 * @return array
	 */
	private static function operation_args( $dry_run ) {
		$rspmeac_text = array(
			'type'    => 'string',
			'default' => '',
		);

		// No default for the new value: an overwrite without it must not blank the data.
		$rspmeac_new_value = array( 'type' => 'string' );

		$rspmeac_args = array(
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Route argument, not a database query argument.
			'meta_key'  => self::meta_key_arg( true ),
			'action'    => self::action_arg(),
			'cursor'    => array(
				'type'    => 'integer',
				'minimum' => 0,
				'default' => 0,
			),
			'new_value' => $rspmeac_new_value,
			'search'    => $rspmeac_text,
			'replace'   => $rspmeac_text,
		);

		if ( $dry_run ) {
			$rspmeac_args['completed']     = array(
				'type'    => 'integer',
				'minimum' => 0,
				'default' => 0,
			);
			$rspmeac_args['preview_limit'] = array(
				'type'    => 'integer',
				'minimum' => 0,
				'maximum' => RSPMEAC_Operation::PREVIEW_MAX,
				'default' => RSPMEAC_Operation::PREVIEW_DEFAULT,
			);
		} else {
			$rspmeac_args['op_id'] = self::op_id_arg( true );
		}

		return $rspmeac_args;
	}

	/**
	 * Turn a service error into a REST error with an HTTP status.
	 *
	 * @param WP_Error $error Service error.
	 * @return WP_Error
	 */
	private static function rest_error( WP_Error $error ) {
		$rspmeac_status = array(
			'rspmeac_busy'               => 409,
			'rspmeac_operation_conflict' => 409,
			'rspmeac_rebuild_running'    => 409,
			'rspmeac_overview_missing'   => 404,
		);
		$rspmeac_code   = $error->get_error_code();
		$rspmeac_data   = $error->get_error_data();
		$rspmeac_data   = is_array( $rspmeac_data ) ? $rspmeac_data : array();

		$rspmeac_data['status'] = isset( $rspmeac_status[ $rspmeac_code ] ) ? $rspmeac_status[ $rspmeac_code ] : 400;

		return new WP_Error( $rspmeac_code, $error->get_error_message(), $rspmeac_data );
	}

	/**
	 * Row of the overview for the admin app: raw values plus labels.
	 *
	 * @param array|null $row Raw row.
	 * @return array|null
	 */
	public static function format_row( $row ) {
		if ( null === $row ) {
			return null;
		}

		if ( empty( $row['exists'] ) ) {
			return array(
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Response key, not a database query argument.
				'meta_key' => (string) $row['meta_key'],
				'exists'   => false,
			);
		}

		$rspmeac_labels = RSPMEAC_Row_Formatter::format_row( $row );

		return array(
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Response key, not a database query argument.
			'meta_key'      => (string) $row['meta_key'],
			'exists'        => true,
			'source'        => $row['source'],
			'post_types'    => $row['post_types'],
			'counts'        => (object) $row['counts'],
			'count'         => $row['count'],
			'count_label'   => $rspmeac_labels['count'],
			'count_details' => $rspmeac_labels['count_details'],
			'size_bytes'    => $row['size_bytes'],
			'size_label'    => $rspmeac_labels['size'],
			'sample'        => $row['sample'],
		);
	}

	/**
	 * GET /overview.
	 *
	 * @return WP_REST_Response
	 */
	public static function get_overview() {
		return rest_ensure_response( RSPMEAC_API::get_overview_status() );
	}

	/**
	 * DELETE /overview.
	 *
	 * @return WP_REST_Response
	 */
	public static function delete_overview() {
		RSPMEAC_API::reset_overview();

		return rest_ensure_response( RSPMEAC_API::get_overview_status() );
	}

	/**
	 * POST /overview/rebuild.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rebuild_overview() {
		$rspmeac_result = RSPMEAC_API::rebuild_overview();

		return is_wp_error( $rspmeac_result ) ? self::rest_error( $rspmeac_result ) : rest_ensure_response( $rspmeac_result );
	}

	/**
	 * POST /meta-keys (reads only; POST keeps the search text out of access logs).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_meta_keys( $request ) {
		$rspmeac_text_filter = static function ( $value ) {
			return strlen( $value ) >= RSPMEAC_Meta_Query::FILTER_MIN_LENGTH ? $value : '';
		};

		$rspmeac_search = array(
			'query'    => (string) $request['search'],
			'in'       => (string) $request['search_in'],
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Search field, not a database query argument.
			'meta_key' => (string) $request['search_key'],
			'source'   => (string) $request['search_source'],
		);

		$rspmeac_search['active'] = '' !== $rspmeac_search['query'] || '' !== $rspmeac_search['meta_key'] || '' !== $rspmeac_search['source'];

		$rspmeac_result = RSPMEAC_API::query_meta_keys(
			array(
				'search'   => $rspmeac_search,
				'filters'  => array(
					'meta_key_search'  => $rspmeac_text_filter( (string) $request['filter_meta_key'] ),
					'post_type_search' => $rspmeac_text_filter( (string) $request['filter_post_type_s'] ),
					'source'           => (string) $request['filter_source'],
					'post_type'        => (string) $request['filter_post_type'],
				),
				'orderby'  => $request['orderby'],
				'order'    => $request['order'],
				'page'     => (int) $request['page'],
				'per_page' => isset( $request['per_page'] ) ? (int) $request['per_page'] : 0,
			)
		);

		if ( is_wp_error( $rspmeac_result ) ) {
			return self::rest_error( $rspmeac_result );
		}

		$rspmeac_response = rest_ensure_response(
			array(
				'items'       => array_map( array( __CLASS__, 'format_row' ), $rspmeac_result['items'] ),
				'total'       => $rspmeac_result['total'],
				'total_label' => sprintf(
					/* translators: %s: number of items. */
					_n( '%s item', '%s items', $rspmeac_result['total'], 'post-meta-eac-rotistudio' ),
					number_format_i18n( $rspmeac_result['total'] )
				),
				'pages'       => $rspmeac_result['pages'],
				'page'        => $rspmeac_result['page'],
				'per_page'    => $rspmeac_result['per_page'],
				'stamp'       => $rspmeac_result['stamp'],
				'facets'      => $rspmeac_result['facets'],
			)
		);
		$rspmeac_response->header( 'X-WP-Total', (string) $rspmeac_result['total'] );
		$rspmeac_response->header( 'X-WP-TotalPages', (string) $rspmeac_result['pages'] );

		return $rspmeac_response;
	}

	/**
	 * GET /meta-keys/suggest.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function suggest_meta_keys( $request ) {
		$rspmeac_keys     = RSPMEAC_API::suggest_meta_keys( (string) $request['search'], (int) $request['limit'] );
		$rspmeac_selected = (string) $request['selected'];

		// The current value first, so the field can show it before the user
		// types; only when it is a meta key of the overview.
		if ( '' !== $rspmeac_selected && '' === (string) $request['search'] && ! in_array( $rspmeac_selected, $rspmeac_keys, true ) && RSPMEAC_Overview::has_key( $rspmeac_selected ) ) {
			array_unshift( $rspmeac_keys, $rspmeac_selected );
		}

		$rspmeac_options = array();
		foreach ( $rspmeac_keys as $rspmeac_key ) {
			$rspmeac_options[] = array(
				'value' => $rspmeac_key,
				'label' => $rspmeac_key,
			);
		}

		return rest_ensure_response( $rspmeac_options );
	}

	/**
	 * POST /meta-keys/refresh.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function refresh_meta_keys( $request ) {
		$rspmeac_rows = RSPMEAC_API::refresh_meta_keys( (array) $request['meta_keys'] );

		return rest_ensure_response( array( 'rows' => array_map( array( __CLASS__, 'format_row' ), $rspmeac_rows ) ) );
	}

	/**
	 * POST /operations/count.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function count_operation( $request ) {
		$rspmeac_result = RSPMEAC_API::count_operation( (string) $request['action'], (array) $request['meta_keys'] );

		return is_wp_error( $rspmeac_result ) ? self::rest_error( $rspmeac_result ) : rest_ensure_response( $rspmeac_result );
	}

	/**
	 * Operation from the request (named parameters only).
	 *
	 * @param WP_REST_Request $request Request.
	 * @param bool            $dry_run Whether it is a dry run.
	 * @return array|WP_Error
	 */
	private static function operation_from_request( $request, $dry_run ) {
		if ( 'overwrite' === $request['action'] && ! is_string( $request['new_value'] ) ) {
			return new WP_Error( 'rspmeac_missing_value', __( 'Invalid parameters', 'post-meta-eac-rotistudio' ), array( 'status' => 400 ) );
		}

		$rspmeac_operation = array(
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Operation field, not a database query argument.
			'meta_key'  => $request['meta_key'],
			'action'    => $request['action'],
			'cursor'    => (int) $request['cursor'],
			'new_value' => is_string( $request['new_value'] ) ? $request['new_value'] : '',
			'search'    => $request['search'],
			'replace'   => $request['replace'],
			'dry_run'   => $dry_run,
		);

		if ( $dry_run ) {
			$rspmeac_operation['completed']     = (int) $request['completed'];
			$rspmeac_operation['preview_limit'] = (int) $request['preview_limit'];
		} else {
			$rspmeac_operation['op_id'] = $request['op_id'];
		}

		return $rspmeac_operation;
	}

	/**
	 * Response of a batch: the service result with a labelled row.
	 *
	 * The operation's new value and search texts are never echoed back.
	 *
	 * @param array|WP_Error $result Service result.
	 * @return WP_REST_Response|WP_Error
	 */
	private static function batch_response( $result ) {
		if ( is_wp_error( $result ) ) {
			return self::rest_error( $result );
		}

		$result['row'] = self::format_row( $result['row'] );

		return rest_ensure_response( $result );
	}

	/**
	 * POST /operations/batch.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function run_batch( $request ) {
		$rspmeac_operation = self::operation_from_request( $request, false );

		if ( is_wp_error( $rspmeac_operation ) ) {
			return $rspmeac_operation;
		}

		if ( RSPMEAC_Operation::writes_values( $rspmeac_operation['action'] ) && ! rspmeac_user_can_write_values() ) {
			return new WP_Error(
				'rspmeac_unfiltered_html_required',
				__( 'Overwrite and search and replace need the unfiltered_html capability, because the new values can reach the front end unescaped. On a multisite network only super admins have it.', 'post-meta-eac-rotistudio' ),
				array( 'status' => 403 )
			);
		}

		return self::batch_response( RSPMEAC_API::run_batch( $rspmeac_operation, array( 'actor' => get_current_user_id() ) ) );
	}

	/**
	 * POST /operations/preview.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function preview_batch( $request ) {
		$rspmeac_operation = self::operation_from_request( $request, true );

		if ( is_wp_error( $rspmeac_operation ) ) {
			return $rspmeac_operation;
		}

		return self::batch_response( RSPMEAC_API::run_batch( $rspmeac_operation, array( 'actor' => get_current_user_id() ) ) );
	}

	/**
	 * POST /operations/cancel.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function cancel_operation( $request ) {
		$rspmeac_force = true === $request['force'];

		// Stopping another user's operation is for site administrators only.
		if ( $rspmeac_force && ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to do that.', 'post-meta-eac-rotistudio' ), array( 'status' => 403 ) );
		}

		$rspmeac_result = RSPMEAC_API::cancel_operation(
			$request['meta_key'],
			(string) $request['op_id'],
			array(
				'actor' => get_current_user_id(),
				'force' => $rspmeac_force,
			)
		);

		return is_wp_error( $rspmeac_result ) ? self::rest_error( $rspmeac_result ) : rest_ensure_response( array( 'cancelled' => true ) );
	}

	/**
	 * GET /settings.
	 *
	 * @return WP_REST_Response
	 */
	public static function get_settings() {
		return rest_ensure_response( RSPMEAC_API::get_settings() );
	}

	/**
	 * POST /settings.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function update_settings( $request ) {
		$rspmeac_changes = array();

		foreach ( array( 'process_speed', 'items_per_page', 'keep_data', 'fluid_width' ) as $rspmeac_name ) {
			if ( isset( $request[ $rspmeac_name ] ) ) {
				$rspmeac_changes[ $rspmeac_name ] = $request[ $rspmeac_name ];
			}
		}

		return rest_ensure_response( RSPMEAC_API::update_settings( $rspmeac_changes ) );
	}

	/**
	 * DELETE /notices/backup: the current user closed the backup notice.
	 *
	 * @return WP_REST_Response
	 */
	public static function dismiss_backup_notice() {
		update_user_option( get_current_user_id(), self::NOTICE_OPTION, 1 );

		return rest_ensure_response( array( 'dismissed' => true ) );
	}

	/**
	 * Whether the current user closed the backup notice on this site.
	 *
	 * @return bool
	 */
	public static function is_backup_notice_dismissed() {
		return (bool) get_user_option( self::NOTICE_OPTION, get_current_user_id() );
	}
}
