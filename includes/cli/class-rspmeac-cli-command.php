<?php
/**
 * WP-CLI commands: wp postmeta-eac.
 *
 * @package PostMetaEAC_RotiStudio
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads, searches and cleans post meta from the command line.
 *
 * The commands use the same engine and locks as the admin screen, so a
 * command and the browser never change one meta key at the same time.
 */
class RSPMEAC_CLI_Command {

	/**
	 * How many times a busy meta key is retried, 5 seconds apart.
	 */
	const BUSY_TRIES = 12;

	/**
	 * Shows the state of the post meta index.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Render output in a particular format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - yaml
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     # Show whether the index exists and how many meta keys it has.
	 *     $ wp postmeta-eac status
	 *     +---------------+-------+
	 *     | Field         | Value |
	 *     +---------------+-------+
	 *     | has_data      | true  |
	 *     | key_count     | 56    |
	 *     | is_rebuilding | false |
	 *     +---------------+-------+
	 *
	 *     # The same as JSON.
	 *     $ wp postmeta-eac status --format=json
	 *     {"has_data":true,"key_count":56,"is_rebuilding":false}
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function status( $args, $assoc_args ) {
		$rspmeac_format = self::choice( $assoc_args, 'format', array( 'table', 'json', 'yaml' ), 'table' );
		$rspmeac_status = RSPMEAC_API::get_overview_status();
		$rspmeac_data   = array(
			'has_data'      => $rspmeac_status['has_data'],
			'key_count'     => $rspmeac_status['key_count'],
			'is_rebuilding' => $rspmeac_status['is_rebuilding'],
		);

		if ( 'table' === $rspmeac_format ) {
			$rspmeac_rows = array();
			foreach ( $rspmeac_data as $rspmeac_field => $rspmeac_value ) {
				$rspmeac_rows[] = array(
					'Field' => $rspmeac_field,
					'Value' => is_bool( $rspmeac_value ) ? ( $rspmeac_value ? 'true' : 'false' ) : $rspmeac_value,
				);
			}
			WP_CLI\Utils\format_items( 'table', $rspmeac_rows, array( 'Field', 'Value' ) );
			return;
		}

		WP_CLI::line( 'json' === $rspmeac_format ? wp_json_encode( $rspmeac_data ) : self::yaml( $rspmeac_data ) );
	}

	/**
	 * Reads the post meta index (scans every post meta row).
	 *
	 * Needed once before `list`; run it again after changes made by other
	 * plugins. The operations of this command keep the index up to date.
	 *
	 * ## EXAMPLES
	 *
	 *     # Read the index.
	 *     $ wp postmeta-eac read
	 *     Success: Read 56 meta keys.
	 *
	 *     # Read it on another site of a multisite network.
	 *     $ wp postmeta-eac read --url=https://example.com/shop/
	 *     Success: Read 120 meta keys.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function read( $args, $assoc_args ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WP-CLI calls every subcommand with both arguments.
		$rspmeac_result = RSPMEAC_API::rebuild_overview();

		if ( is_wp_error( $rspmeac_result ) ) {
			WP_CLI::error( 'Reading the data is already running, or a previous reading was interrupted. Try again in 15 minutes.' );
		}

		WP_CLI::success( sprintf( 'Read %d meta keys.', $rspmeac_result['key_count'] ) );
	}

	/**
	 * Clears the post meta index (no post meta is deleted).
	 *
	 * Like "Clear index and require re-read" on the Settings tab: the Post
	 * meta table returns to the Read data screen, and `list` needs a new
	 * `read`.
	 *
	 * ## OPTIONS
	 *
	 * [--yes]
	 * : Do not ask for confirmation.
	 *
	 * ## EXAMPLES
	 *
	 *     # Clear the index, then read it again.
	 *     $ wp postmeta-eac reset --yes
	 *     Success: The index is cleared. Run "wp postmeta-eac read" to read the data again.
	 *     $ wp postmeta-eac read
	 *     Success: Read 56 meta keys.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function reset( $args, $assoc_args ) {
		WP_CLI::confirm( 'Clear the post meta index? Reading the data again can take several minutes on large sites. No post meta is deleted.', $assoc_args );

		RSPMEAC_API::reset_overview();

		WP_CLI::success( 'The index is cleared. Run "wp postmeta-eac read" to read the data again.' );
	}

	/**
	 * Stops the operation that holds a meta key, whoever started it.
	 *
	 * An operation reserves its meta key until it ends, is stopped, or has
	 * been idle for 5 minutes. Use this when another user keeps a key
	 * reserved; their operation stops at its next batch.
	 *
	 * ## OPTIONS
	 *
	 * <meta-key>
	 * : The meta key, exactly as stored.
	 *
	 * [--yes]
	 * : Do not ask for confirmation.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp postmeta-eac unlock _price --yes
	 *     Success: "_price" is free. The operation that held it stops at its next batch.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function unlock( $args, $assoc_args ) {
		$rspmeac_keys = self::meta_keys( $args );
		$rspmeac_key  = $rspmeac_keys[0];

		WP_CLI::confirm( sprintf( 'Stop the operation running on "%s"?', self::terminal_text( $rspmeac_key ) ), $assoc_args );

		for ( $rspmeac_try = 0; $rspmeac_try <= self::BUSY_TRIES; $rspmeac_try++ ) {
			$rspmeac_result = RSPMEAC_API::cancel_operation(
				$rspmeac_key,
				'cli-unlock',
				array(
					'actor' => 0,
					'force' => true,
				)
			);
			if ( ! is_wp_error( $rspmeac_result ) || 'rspmeac_busy' !== $rspmeac_result->get_error_code() ) {
				break;
			}
			sleep( 5 );
		}

		if ( is_wp_error( $rspmeac_result ) ) {
			WP_CLI::error( self::error_text( $rspmeac_result ) );
		}

		WP_CLI::success( sprintf( '"%s" is free. The operation that held it stops at its next batch.', self::terminal_text( $rspmeac_key ) ) );
	}

	/**
	 * Lists meta keys of the index with their counts, sizes and sources.
	 *
	 * ## OPTIONS
	 *
	 * [--search=<text>]
	 * : Only keys that contain this text (see --search-in).
	 *
	 * [--search-in=<where>]
	 * : Where to look for the --search text.
	 * ---
	 * default: meta_key
	 * options:
	 *   - meta_key
	 *   - post_type
	 *   - field_content
	 *   - all
	 * ---
	 *
	 * [--source=<source>]
	 * : Only keys of this plugin, for example "WooCommerce"; "none" for keys
	 * without a known source.
	 *
	 * [--post-type=<post-type>]
	 * : Only keys used by this post type; "none" for keys without one.
	 *
	 * [--orderby=<column>]
	 * : Sort column.
	 * ---
	 * default: meta_key
	 * options:
	 *   - meta_key
	 *   - source
	 *   - count
	 *   - size
	 * ---
	 *
	 * [--order=<order>]
	 * : Sort direction.
	 * ---
	 * default: asc
	 * options:
	 *   - asc
	 *   - desc
	 * ---
	 *
	 * [--per-page=<number>]
	 * : Keys per page, 1 to 500.
	 * ---
	 * default: 100
	 * ---
	 *
	 * [--page=<number>]
	 * : Page number.
	 * ---
	 * default: 1
	 * ---
	 *
	 * [--fields=<fields>]
	 * : Comma-separated fields: meta_key, source, post_types, count,
	 * size_bytes, sample.
	 * ---
	 * default: meta_key,source,post_types,count,size_bytes
	 * ---
	 *
	 * [--format=<format>]
	 * : Render output in a particular format. "count" prints the number of
	 * matching keys, "ids" the keys of the page separated by spaces.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - csv
	 *   - json
	 *   - yaml
	 *   - ids
	 *   - count
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     # The ten largest meta keys.
	 *     $ wp postmeta-eac list --orderby=size --order=desc --per-page=10 --fields=meta_key,count,size_bytes
	 *     +--------------------------+-------+------------+
	 *     | meta_key                 | count | size_bytes |
	 *     +--------------------------+-------+------------+
	 *     | _wp_attachment_metadata  | 26    | 31544      |
	 *     | _product_attributes      | 25    | 9871       |
	 *     +--------------------------+-------+------------+
	 *
	 *     # Keys whose stored values contain a domain, as JSON.
	 *     $ wp postmeta-eac list --search=old-domain.com --search-in=field_content --format=json
	 *     [{"meta_key":"_menu_item_url","source":"WordPress core","post_types":"nav_menu_item","count":4,"size_bytes":512}]
	 *
	 * @subcommand list
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function list_( $args, $assoc_args ) {
		$rspmeac_fields_all = array( 'meta_key', 'source', 'post_types', 'count', 'size_bytes', 'sample' );
		$rspmeac_search_in  = self::choice( $assoc_args, 'search-in', RSPMEAC_Meta_Query::SEARCH_IN, 'meta_key' );
		$rspmeac_orderby    = self::choice( $assoc_args, 'orderby', RSPMEAC_Meta_Query::ORDERBY, 'meta_key' );
		$rspmeac_order      = self::choice( $assoc_args, 'order', array( 'asc', 'desc' ), 'asc' );
		$rspmeac_format     = self::choice( $assoc_args, 'format', array( 'table', 'csv', 'json', 'yaml', 'ids', 'count' ), 'table' );
		$rspmeac_per_page   = self::number( $assoc_args, 'per-page', 1, RSPMEAC_Settings::MAX_ITEMS_PER_PAGE, 100 );
		$rspmeac_page       = self::number( $assoc_args, 'page', 1, PHP_INT_MAX, 1 );
		$rspmeac_fields     = self::fields( $assoc_args, $rspmeac_fields_all, 'meta_key,source,post_types,count,size_bytes' );
		$rspmeac_search     = self::text( $assoc_args, 'search' );

		if ( strlen( $rspmeac_search ) > RSPMEAC_Meta_Query::SEARCH_MAX_LENGTH ) {
			WP_CLI::error( sprintf( '--search can be at most %d characters long.', RSPMEAC_Meta_Query::SEARCH_MAX_LENGTH ) );
		}

		$rspmeac_result = RSPMEAC_API::query_meta_keys(
			array(
				'search'   => array(
					'active'   => '' !== $rspmeac_search,
					'query'    => $rspmeac_search,
					'in'       => $rspmeac_search_in,
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Search field, not a database query argument.
					'meta_key' => '',
					'source'   => '',
				),
				'filters'  => array(
					'meta_key_search'  => '',
					'post_type_search' => '',
					'source'           => self::filter_value( self::text( $assoc_args, 'source' ) ),
					'post_type'        => self::filter_value( self::text( $assoc_args, 'post-type' ) ),
				),
				'orderby'  => $rspmeac_orderby,
				'order'    => $rspmeac_order,
				'page'     => $rspmeac_page,
				'per_page' => $rspmeac_per_page,
			)
		);

		if ( is_wp_error( $rspmeac_result ) ) {
			WP_CLI::error(
				'rspmeac_busy' === $rspmeac_result->get_error_code()
					? 'Another search in stored values is running. Try again in a moment.'
					: 'The post meta index is empty. Run "wp postmeta-eac read" first.'
			);
		}

		if ( 'count' === $rspmeac_format ) {
			WP_CLI::line( (string) $rspmeac_result['total'] );
			return;
		}

		if ( 'ids' === $rspmeac_format ) {
			WP_CLI::line( self::terminal_text( implode( ' ', array_column( $rspmeac_result['items'], 'meta_key' ) ) ) );
			return;
		}

		// JSON escapes control characters itself; the other formats reach the terminal.
		$rspmeac_clean = 'json' === $rspmeac_format ? 'strval' : array( __CLASS__, 'terminal_text' );
		$rspmeac_items = array();
		foreach ( $rspmeac_result['items'] as $rspmeac_row ) {
			$rspmeac_items[] = array(
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Output field, not a database query argument.
				'meta_key'   => call_user_func( $rspmeac_clean, $rspmeac_row['meta_key'] ),
				'source'     => call_user_func( $rspmeac_clean, $rspmeac_row['source'] ),
				'post_types' => call_user_func( $rspmeac_clean, implode( ',', $rspmeac_row['post_types'] ) ),
				'count'      => $rspmeac_row['count'],
				'size_bytes' => $rspmeac_row['size_bytes'],
				'sample'     => call_user_func( $rspmeac_clean, $rspmeac_row['sample'] ),
			);
		}

		WP_CLI\Utils\format_items( $rspmeac_format, $rspmeac_items, $rspmeac_fields );
	}

	/**
	 * Deletes meta keys, or only their values, from every post.
	 *
	 * Trashed and auto-draft posts are not touched; revisions are included.
	 *
	 * ## OPTIONS
	 *
	 * <meta-key>...
	 * : One or more meta keys, exactly as stored.
	 *
	 * [--value-only]
	 * : Clear the values but keep the meta rows.
	 *
	 * [--dry-run]
	 * : Report what would change, write nothing.
	 *
	 * [--batch-size=<number>]
	 * : Posts per batch, 1 to 5000. Default: the Process speed setting.
	 *
	 * [--yes]
	 * : Do not ask for confirmation.
	 *
	 * ## EXAMPLES
	 *
	 *     # See what deleting two keys would do.
	 *     $ wp postmeta-eac delete _old_plugin_a _old_plugin_b --dry-run
	 *     _old_plugin_a: 120 posts, 120 rows would change, 0 skipped.
	 *     _old_plugin_b: 8 posts, 8 rows would change, 0 skipped.
	 *     Success: Dry run, nothing was changed.
	 *
	 *     # Delete them without the question.
	 *     $ wp postmeta-eac delete _old_plugin_a _old_plugin_b --yes
	 *     Deleting  100% [=====================] 0:01 / 0:01
	 *     Success: Changed 128 rows in 128 posts, skipped 0.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function delete( $args, $assoc_args ) {
		$rspmeac_action = self::flag( $assoc_args, 'value-only' ) ? 'delete_value' : 'delete';
		$this->run( $rspmeac_action, $args, array(), $assoc_args );
	}

	/**
	 * Overwrites the value of a meta key on every post that has it.
	 *
	 * ## OPTIONS
	 *
	 * <meta-key>
	 * : The meta key, exactly as stored.
	 *
	 * --value=<value>
	 * : The new value, stored as text.
	 *
	 * [--dry-run]
	 * : Report what would change, write nothing.
	 *
	 * [--batch-size=<number>]
	 * : Posts per batch, 1 to 5000. Default: the Process speed setting.
	 *
	 * [--yes]
	 * : Do not ask for confirmation.
	 *
	 * ## EXAMPLES
	 *
	 *     # Preview setting every product to "no" backorders.
	 *     $ wp postmeta-eac overwrite _backorders --value=no --dry-run
	 *     _backorders: 25 posts, 3 rows would change, 0 skipped.
	 *     Success: Dry run, nothing was changed.
	 *
	 *     # Run it.
	 *     $ wp postmeta-eac overwrite _backorders --value=no --yes
	 *     Success: Changed 3 rows in 25 posts, skipped 0.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function overwrite( $args, $assoc_args ) {
		$this->run( 'overwrite', $args, array( 'new_value' => self::text( $assoc_args, 'value' ) ), $assoc_args );
	}

	/**
	 * Searches and replaces text in the values of a meta key.
	 *
	 * Serialized data is unserialized, changed and serialized again, so the
	 * stored lengths stay valid. Rows with PHP objects, unreadable data or a
	 * key conflict are left untouched and counted as skipped.
	 *
	 * ## OPTIONS
	 *
	 * <meta-key>
	 * : The meta key, exactly as stored.
	 *
	 * --search=<text>
	 * : The text to find (not empty).
	 *
	 * --replace=<text>
	 * : The replacement (may be empty).
	 *
	 * [--keys]
	 * : Also rename array keys in serialized data.
	 *
	 * [--dry-run]
	 * : Report what would change, write nothing.
	 *
	 * [--batch-size=<number>]
	 * : Posts per batch, 1 to 5000. Default: the Process speed setting.
	 *
	 * [--yes]
	 * : Do not ask for confirmation.
	 *
	 * ## EXAMPLES
	 *
	 *     # Preview a domain change in a meta key.
	 *     $ wp postmeta-eac replace _menu_item_url --search=http://old.test --replace=https://new.test --dry-run
	 *     _menu_item_url: 4 posts, 4 rows would change, 0 skipped.
	 *       Post 12: http://old.test/about -> https://new.test/about
	 *     Success: Dry run, nothing was changed.
	 *
	 *     # Rename an attribute key inside serialized product data.
	 *     $ wp postmeta-eac replace _product_attributes --search=pa_color --replace=pa_colour --keys --yes
	 *     Success: Changed 25 rows in 25 posts, skipped 0.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function replace( $args, $assoc_args ) {
		$rspmeac_action = self::flag( $assoc_args, 'keys' ) ? 'search_replace_value_and_key' : 'search_replace_value';
		$rspmeac_search = self::text( $assoc_args, 'search' );

		if ( '' === $rspmeac_search ) {
			WP_CLI::error( '--search cannot be empty.' );
		}

		if ( false !== strpos( self::text( $assoc_args, 'replace' ), $rspmeac_search ) ) {
			WP_CLI::warning( 'The replacement contains the search text: running this replace again would change the values again. Run it only once.' );
		}

		$this->run(
			$rspmeac_action,
			$args,
			array(
				'search'  => $rspmeac_search,
				'replace' => self::text( $assoc_args, 'replace' ),
			),
			$assoc_args
		);
	}

	/**
	 * Reads meta keys again and updates them in the index.
	 *
	 * ## OPTIONS
	 *
	 * <meta-key>...
	 * : One or more meta keys, exactly as stored (at most 500).
	 *
	 * [--format=<format>]
	 * : Render output in a particular format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - csv
	 *   - json
	 *   - yaml
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     # Refresh one key after another plugin changed it.
	 *     $ wp postmeta-eac refresh _price
	 *     +----------+--------+-------+------------+
	 *     | meta_key | exists | count | size_bytes |
	 *     +----------+--------+-------+------------+
	 *     | _price   | yes    | 25    | 400        |
	 *     +----------+--------+-------+------------+
	 *
	 *     # Refresh two keys, as JSON.
	 *     $ wp postmeta-eac refresh _price _sku --format=json
	 *     [{"meta_key":"_price","exists":"yes","count":25,"size_bytes":400},{"meta_key":"_sku","exists":"yes","count":25,"size_bytes":350}]
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function refresh( $args, $assoc_args ) {
		$rspmeac_format = self::choice( $assoc_args, 'format', array( 'table', 'csv', 'json', 'yaml' ), 'table' );
		$rspmeac_keys   = self::meta_keys( $args );

		if ( count( $rspmeac_keys ) > 500 ) {
			WP_CLI::error( 'Refresh at most 500 meta keys at once.' );
		}

		$rspmeac_items = array();
		foreach ( RSPMEAC_API::refresh_meta_keys( $rspmeac_keys ) as $rspmeac_row ) {
			$rspmeac_items[] = array(
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Output field, not a database query argument.
				'meta_key'   => 'json' === $rspmeac_format ? $rspmeac_row['meta_key'] : self::terminal_text( $rspmeac_row['meta_key'] ),
				'exists'     => $rspmeac_row['exists'] ? 'yes' : 'no',
				'count'      => $rspmeac_row['exists'] ? $rspmeac_row['count'] : 0,
				'size_bytes' => $rspmeac_row['exists'] ? $rspmeac_row['size_bytes'] : 0,
			);
		}

		WP_CLI\Utils\format_items( $rspmeac_format, $rspmeac_items, array( 'meta_key', 'exists', 'count', 'size_bytes' ) );
	}

	/**
	 * Runs an operation on meta keys: a dry run, or the real run after the confirmation.
	 *
	 * @param string $action     Action type.
	 * @param array  $args       Meta keys (positional arguments).
	 * @param array  $values     new_value, search, replace.
	 * @param array  $assoc_args Associative arguments.
	 * @return void
	 */
	private function run( $action, $args, array $values, $assoc_args ) {
		// Everything is validated before the first read or write.
		$rspmeac_keys       = self::meta_keys( $args );
		$rspmeac_dry_run    = self::flag( $assoc_args, 'dry-run' );
		$rspmeac_batch_size = self::number( $assoc_args, 'batch-size', 1, RSPMEAC_Operation::MAX_BATCH_SIZE, 0 );
		$rspmeac_names      = array(
			'delete'                       => 'Deleting',
			'delete_value'                 => 'Clearing values',
			'overwrite'                    => 'Overwriting',
			'search_replace_value'         => 'Replacing',
			'search_replace_value_and_key' => 'Replacing',
		);

		if ( $rspmeac_dry_run ) {
			$this->dry_run( $action, $rspmeac_keys, $values, $rspmeac_batch_size );
			return;
		}

		WP_CLI::confirm(
			sprintf( '%s %s in every post? This cannot be undone. Make a database backup first.', $rspmeac_names[ $action ], '"' . implode( '", "', $rspmeac_keys ) . '"' ),
			$assoc_args
		);

		$rspmeac_count = RSPMEAC_API::count_operation( $action, $rspmeac_keys );
		$rspmeac_total = is_wp_error( $rspmeac_count ) ? 0 : (int) $rspmeac_count['total'];
		$rspmeac_bar   = WP_CLI\Utils\make_progress_bar( $rspmeac_names[ $action ], max( 1, $rspmeac_total ) );
		$rspmeac_sum   = array(
			'changed' => 0,
			'skipped' => 0,
			'posts'   => 0,
		);

		foreach ( $rspmeac_keys as $rspmeac_key ) {
			$rspmeac_op_id  = 'cli' . strtolower( wp_generate_password( 20, false ) );
			$rspmeac_cursor = 0;
			$rspmeac_busy   = 0;

			do {
				$rspmeac_result = RSPMEAC_API::run_batch(
					array_merge(
						$values,
						array(
							// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Operation field, not a database query argument.
							'meta_key'   => $rspmeac_key,
							'action'     => $action,
							'op_id'      => $rspmeac_op_id,
							'cursor'     => $rspmeac_cursor,
							'batch_size' => $rspmeac_batch_size,
						)
					),
					array( 'actor' => 0 )
				);

				if ( is_wp_error( $rspmeac_result ) ) {
					if ( 'rspmeac_busy' === $rspmeac_result->get_error_code() && ++$rspmeac_busy <= self::BUSY_TRIES ) {
						WP_CLI::debug( sprintf( 'Meta key "%s" is busy, waiting.', $rspmeac_key ), 'postmeta-eac' );
						sleep( 5 );
						continue;
					}
					$rspmeac_bar->finish();
					WP_CLI::error( sprintf( '"%s": %s', $rspmeac_key, self::error_text( $rspmeac_result ) ) );
				}

				$rspmeac_busy            = 0;
				$rspmeac_cursor          = $rspmeac_result['cursor'];
				$rspmeac_sum['changed'] += $rspmeac_result['batch']['changed'];
				$rspmeac_sum['skipped'] += $rspmeac_result['batch']['skipped'];
				$rspmeac_sum['posts']   += $rspmeac_result['batch']['walked'];
				$rspmeac_bar->tick( $rspmeac_result['batch']['walked'] );

				if ( 'failed' === $rspmeac_result['status'] ) {
					$rspmeac_bar->finish();
					WP_CLI::error(
						sprintf(
							'"%s": some posts could not be updated (post IDs: %s). The operation stopped.',
							$rspmeac_key,
							implode( ', ', array_slice( $rspmeac_result['batch']['failed_ids'], 0, 20 ) )
						)
					);
				}

				self::free_memory();
			} while ( 'continue' === $rspmeac_result['status'] );
		}

		$rspmeac_bar->finish();
		WP_CLI::success( sprintf( 'Changed %d rows in %d posts, skipped %d.', $rspmeac_sum['changed'], $rspmeac_sum['posts'], $rspmeac_sum['skipped'] ) );
	}

	/**
	 * Dry run of an operation: what would change per meta key, with a few examples.
	 *
	 * @param string $action     Action type.
	 * @param array  $keys       Meta keys.
	 * @param array  $values     new_value, search, replace.
	 * @param int    $batch_size Batch size (0: the setting).
	 * @return void
	 */
	private function dry_run( $action, array $keys, array $values, $batch_size ) {
		foreach ( $keys as $rspmeac_key ) {
			$rspmeac_cursor    = 0;
			$rspmeac_completed = 0;
			$rspmeac_changed   = 0;
			$rspmeac_skipped   = 0;
			$rspmeac_examples  = array();

			do {
				$rspmeac_result = RSPMEAC_API::run_batch(
					array_merge(
						$values,
						array(
							// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Operation field, not a database query argument.
							'meta_key'      => $rspmeac_key,
							'action'        => $action,
							'cursor'        => $rspmeac_cursor,
							'completed'     => $rspmeac_completed,
							'batch_size'    => $batch_size,
							'dry_run'       => true,
							'preview_limit' => empty( $rspmeac_examples ) ? 3 : 0,
						)
					),
					array( 'actor' => 0 )
				);

				if ( is_wp_error( $rspmeac_result ) ) {
					WP_CLI::error( sprintf( '"%s": %s', $rspmeac_key, self::error_text( $rspmeac_result ) ) );
				}

				$rspmeac_cursor    = $rspmeac_result['cursor'];
				$rspmeac_completed = $rspmeac_result['completed'];
				$rspmeac_changed  += $rspmeac_result['batch']['changed'];
				$rspmeac_skipped  += $rspmeac_result['batch']['skipped'];
				if ( empty( $rspmeac_examples ) ) {
					$rspmeac_examples = $rspmeac_result['preview'];
				}
				self::free_memory();
			} while ( 'continue' === $rspmeac_result['status'] );

			WP_CLI::log( sprintf( '"%s": %d posts, %d rows would change, %d skipped.', self::terminal_text( $rspmeac_key ), $rspmeac_result['total'], $rspmeac_changed, $rspmeac_skipped ) );
			foreach ( $rspmeac_examples as $rspmeac_example ) {
				WP_CLI::log(
					sprintf(
						'  Post %d: %s -> %s',
						$rspmeac_example['post_id'],
						self::terminal_text( $rspmeac_example['before'] ),
						null === $rspmeac_example['after'] ? '(deleted)' : self::terminal_text( $rspmeac_example['after'] )
					)
				);
			}
		}

		WP_CLI::success( 'Dry run, nothing was changed.' );
	}

	/**
	 * Message of a service error for the command line.
	 *
	 * @param WP_Error $error Error.
	 * @return string
	 */
	private static function error_text( WP_Error $error ) {
		$rspmeac_texts = array(
			'rspmeac_busy'               => 'Another batch is still running on this meta key. Try again in a few minutes.',
			'rspmeac_operation_conflict' => 'Another operation is running on this meta key (from the admin screen or another command). Try again when it has finished, or free the key with "wp postmeta-eac unlock".',
			'rspmeac_invalid_value'      => 'The value is not valid UTF-8 text.',
			'rspmeac_invalid_meta_key'   => 'The meta key is not valid.',
		);
		$rspmeac_code  = $error->get_error_code();

		return isset( $rspmeac_texts[ $rspmeac_code ] ) ? $rspmeac_texts[ $rspmeac_code ] : 'The operation failed (' . $rspmeac_code . ').';
	}

	/**
	 * Meta keys from the positional arguments, validated.
	 *
	 * @param array $args Positional arguments.
	 * @return string[]
	 */
	private static function meta_keys( $args ) {
		$rspmeac_keys = array();

		foreach ( (array) $args as $rspmeac_raw ) {
			$rspmeac_key = rspmeac_normalize_meta_key( $rspmeac_raw );
			if ( '' === $rspmeac_key ) {
				WP_CLI::error( 'A meta key is empty or not valid UTF-8.' );
			}
			$rspmeac_keys[ $rspmeac_key ] = true;
		}

		if ( empty( $rspmeac_keys ) ) {
			WP_CLI::error( 'Give at least one meta key.' );
		}

		return array_map( 'strval', array_keys( $rspmeac_keys ) );
	}

	/**
	 * Value of a choice option, checked against the allowed values.
	 *
	 * @param array  $assoc_args Associative arguments.
	 * @param string $name       Option name.
	 * @param array  $allowed    Allowed values.
	 * @param string $fallback   Value when the option is missing.
	 * @return string
	 */
	private static function choice( $assoc_args, $name, array $allowed, $fallback ) {
		$rspmeac_value = isset( $assoc_args[ $name ] ) ? $assoc_args[ $name ] : $fallback;

		if ( ! is_string( $rspmeac_value ) || ! in_array( $rspmeac_value, $allowed, true ) ) {
			WP_CLI::error( sprintf( '--%s must be one of: %s.', $name, implode( ', ', $allowed ) ) );
		}

		return $rspmeac_value;
	}

	/**
	 * Value of a whole-number option within a range.
	 *
	 * @param array  $assoc_args Associative arguments.
	 * @param string $name       Option name.
	 * @param int    $min        Smallest value.
	 * @param int    $max        Largest value.
	 * @param int    $fallback   Value when the option is missing.
	 * @return int
	 */
	private static function number( $assoc_args, $name, $min, $max, $fallback ) {
		if ( ! isset( $assoc_args[ $name ] ) ) {
			return $fallback;
		}

		$rspmeac_value = filter_var(
			$assoc_args[ $name ],
			FILTER_VALIDATE_INT,
			array(
				'options' => array(
					'min_range' => $min,
					'max_range' => $max,
				),
			)
		);

		if ( false === $rspmeac_value ) {
			WP_CLI::error( sprintf( '--%s must be a whole number from %d to %d.', $name, $min, $max ) );
		}

		return $rspmeac_value;
	}

	/**
	 * Value of a flag; "--flag=no" style values are checked, not cast.
	 *
	 * @param array  $assoc_args Associative arguments.
	 * @param string $name       Flag name.
	 * @return bool
	 */
	private static function flag( $assoc_args, $name ) {
		$rspmeac_value = WP_CLI\Utils\get_flag_value( $assoc_args, $name, false );

		if ( is_bool( $rspmeac_value ) ) {
			return $rspmeac_value;
		}

		$rspmeac_bool = filter_var( $rspmeac_value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
		if ( null === $rspmeac_bool ) {
			WP_CLI::error( sprintf( '--%s takes no value, or yes / no.', $name ) );
		}

		return $rspmeac_bool;
	}

	/**
	 * Value of a text option, kept verbatim (only invalid UTF-8 is rejected).
	 *
	 * @param array  $assoc_args Associative arguments.
	 * @param string $name       Option name.
	 * @return string
	 */
	private static function text( $assoc_args, $name ) {
		if ( ! isset( $assoc_args[ $name ] ) || true === $assoc_args[ $name ] ) {
			return '';
		}

		$rspmeac_value = RSPMEAC_Operation::clean_value( $assoc_args[ $name ] );
		if ( null === $rspmeac_value ) {
			WP_CLI::error( sprintf( '--%s is not valid UTF-8 text.', $name ) );
		}

		return $rspmeac_value;
	}

	/**
	 * Filter value: "none" selects rows without a value.
	 *
	 * @param string $value Option value.
	 * @return string
	 */
	private static function filter_value( $value ) {
		return 'none' === strtolower( $value ) ? RSPMEAC_Meta_Query::EMPTY_VALUE : $value;
	}

	/**
	 * The --fields option, checked against the known fields.
	 *
	 * @param array  $assoc_args Associative arguments.
	 * @param array  $known      Known fields.
	 * @param string $fallback   Default list.
	 * @return string[]
	 */
	private static function fields( $assoc_args, array $known, $fallback ) {
		$rspmeac_fields = array_filter( array_map( 'trim', explode( ',', isset( $assoc_args['fields'] ) ? (string) $assoc_args['fields'] : $fallback ) ) );
		$rspmeac_wrong  = array_diff( $rspmeac_fields, $known );

		if ( empty( $rspmeac_fields ) || ! empty( $rspmeac_wrong ) ) {
			WP_CLI::error( sprintf( 'Unknown field in --fields. Use: %s.', implode( ', ', $known ) ) );
		}

		return array_values( $rspmeac_fields );
	}

	/**
	 * Small YAML output of a flat array.
	 *
	 * @param array $data Data.
	 * @return string
	 */
	private static function yaml( array $data ) {
		$rspmeac_lines = array( '---' );
		foreach ( $data as $rspmeac_key => $rspmeac_value ) {
			$rspmeac_lines[] = $rspmeac_key . ': ' . ( is_bool( $rspmeac_value ) ? ( $rspmeac_value ? 'true' : 'false' ) : $rspmeac_value );
		}

		return implode( "\n", $rspmeac_lines );
	}

	/**
	 * Text from the database made safe for a terminal: control characters
	 * (for example an ESC sequence planted in a custom field) become "?".
	 *
	 * @param mixed $text Text.
	 * @return string
	 */
	public static function terminal_text( $text ) {
		return (string) preg_replace( '/[\x00-\x08\x0B-\x1F\x7F]|\xC2[\x80-\x9F]/', '?', (string) $text );
	}

	/**
	 * Free the in-memory object cache between batches, so memory does not grow.
	 *
	 * @return void
	 */
	private static function free_memory() {
		if ( function_exists( 'wp_cache_flush_runtime' ) && function_exists( 'wp_cache_supports' ) && wp_cache_supports( 'flush_runtime' ) ) {
			wp_cache_flush_runtime();
		}
	}
}
