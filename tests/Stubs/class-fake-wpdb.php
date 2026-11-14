<?php
/**
 * In-memory stand-in for $wpdb.
 *
 * Understands the option-row queries of the lock class (INSERT IGNORE,
 * SELECT, DELETE, prefix LIKE). Every other query goes to $handler, which
 * the test sets to return what that query should give.
 *
 * @package PostMetaEAC_RotiStudio
 */

namespace RotiStudio\PostMetaEacRotistudio\Tests\Stubs;

/**
 * Fake database layer.
 */
class Fake_Wpdb {

	/**
	 * Table names.
	 *
	 * @var string
	 */
	public $options = 'wp_options';

	/**
	 * Table names.
	 *
	 * @var string
	 */
	public $postmeta = 'wp_postmeta';

	/**
	 * Table names.
	 *
	 * @var string
	 */
	public $posts = 'wp_posts';

	/**
	 * Option rows: name => value.
	 *
	 * @var array<string, string>
	 */
	public $option_rows = array();

	/**
	 * Every query that reached the fake, in order.
	 *
	 * @var string[]
	 */
	public $queries = array();

	/**
	 * Handler for non-option queries: function ( string $method, string $sql ) returning the result.
	 *
	 * @var callable|null
	 */
	public $handler = null;

	/**
	 * Table prefix of the current site.
	 *
	 * @return string
	 */
	public function get_blog_prefix() {
		return 'wp_';
	}

	/**
	 * Escape for LIKE.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public function esc_like( $text ) {
		return addcslashes( $text, '_%\\' );
	}

	/**
	 * Replace %s / %d placeholders; values are quoted with addslashes().
	 *
	 * @param string $query Query with placeholders.
	 * @param mixed  ...$args Values, or one array of values.
	 * @return string
	 */
	public function prepare( $query, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}

		$index = 0;

		return preg_replace_callback(
			'/%[sd]/',
			static function ( $match ) use ( &$index, $args ) {
				$value = $args[ $index ];
				++$index;

				return '%d' === $match[0] ? (string) (int) $value : "'" . addslashes( (string) $value ) . "'";
			},
			$query
		);
	}

	/**
	 * Run a write query.
	 *
	 * @param string $sql Query.
	 * @return int|false Affected rows.
	 */
	public function query( $sql ) {
		$this->queries[] = $sql;
		$quoted          = "'((?:[^'\\\\]|\\\\.)*)'";

		if ( preg_match( "/^INSERT IGNORE INTO wp_options .* VALUES \\( $quoted, $quoted, 'off' \\)/s", $sql, $m ) ) {
			$name = stripslashes( $m[1] );
			if ( array_key_exists( $name, $this->option_rows ) ) {
				return 0;
			}
			$this->option_rows[ $name ] = stripslashes( $m[2] );
			return 1;
		}

		if ( preg_match( "/^DELETE FROM wp_options WHERE option_name = $quoted AND option_value = $quoted/s", $sql, $m ) ) {
			$name = stripslashes( $m[1] );
			if ( isset( $this->option_rows[ $name ] ) && stripslashes( $m[2] ) === $this->option_rows[ $name ] ) {
				unset( $this->option_rows[ $name ] );
				return 1;
			}
			return 0;
		}

		if ( preg_match( "/^UPDATE wp_options SET option_value = $quoted WHERE option_name = $quoted AND option_value = $quoted/s", $sql, $m ) ) {
			$name = stripslashes( $m[2] );
			if ( isset( $this->option_rows[ $name ] ) && stripslashes( $m[3] ) === $this->option_rows[ $name ] ) {
				$this->option_rows[ $name ] = stripslashes( $m[1] );
				return 1;
			}
			return 0;
		}

		return $this->handle( 'query', $sql );
	}

	/**
	 * Read one value.
	 *
	 * @param string $sql Query.
	 * @return string|null
	 */
	public function get_var( $sql ) {
		$this->queries[] = $sql;

		if ( preg_match( "/^SELECT option_value FROM wp_options WHERE option_name = '((?:[^'\\\\]|\\\\.)*)'$/s", $sql, $m ) ) {
			$name = stripslashes( $m[1] );
			return array_key_exists( $name, $this->option_rows ) ? $this->option_rows[ $name ] : null;
		}

		return $this->handle( 'get_var', $sql );
	}

	/**
	 * Read rows.
	 *
	 * @param string $sql Query.
	 * @return array
	 */
	public function get_results( $sql ) {
		$this->queries[] = $sql;

		if ( preg_match_all( "/option_name LIKE '((?:[^'\\\\]|\\\\.)*)%'/", $sql, $m ) && 0 === strpos( $sql, 'SELECT option_name, option_value FROM wp_options' ) ) {
			$rows = array();
			foreach ( $this->option_rows as $name => $value ) {
				foreach ( $m[1] as $prefix ) {
					if ( 0 === strpos( $name, stripcslashes( stripslashes( $prefix ) ) ) ) {
						$rows[] = (object) array(
							'option_name'  => $name,
							'option_value' => $value,
						);
						break;
					}
				}
			}
			return $rows;
		}

		return (array) $this->handle( 'get_results', $sql );
	}

	/**
	 * Read one column.
	 *
	 * @param string $sql Query.
	 * @return array
	 */
	public function get_col( $sql ) {
		$this->queries[] = $sql;

		return (array) $this->handle( 'get_col', $sql );
	}

	/**
	 * Pass a query to the handler.
	 *
	 * @param string $method Method name.
	 * @param string $sql    Query.
	 * @return mixed
	 */
	private function handle( $method, $sql ) {
		if ( null === $this->handler ) {
			return null;
		}

		return call_user_func( $this->handler, $method, $sql );
	}
}
