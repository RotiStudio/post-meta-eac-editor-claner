<?php
/**
 * Atomic option locks and the cleanup of abandoned locks and checkpoints.
 *
 * @package PostMetaEAC_RotiStudio
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Atomic locks stored as rows of the options table.
 *
 * @internal
 */
final class RSPMEAC_Lock {

	/**
	 * Option name of the overview rebuild lock.
	 */
	const OVERVIEW = 'rspmeac_lock_overview';

	/**
	 * Option name of the short lock around writes of the cached overview.
	 */
	const OVERVIEW_WRITE = 'rspmeac_lock_overview_write';

	/**
	 * Lock of a search in stored values (a full scan of the postmeta table):
	 * one at a time per site, so parallel searches cannot pile up scans.
	 */
	const FIELD_SEARCH = 'rspmeac_lock_field_search';

	/**
	 * Abandon timeout of the field search lock, in seconds.
	 */
	const FIELD_SEARCH_TTL = 120;

	/**
	 * Seconds after which a batch lock counts as abandoned (the request that held it died).
	 */
	const TTL = 300;

	/**
	 * Seconds after which the overview rebuild lock counts as abandoned.
	 *
	 * Longer than the batch lock: on Linux the PHP time limit does not count the
	 * time spent waiting for the database, so a scan of a large catalog can run
	 * past 5 minutes of wall-clock time while it is still alive.
	 */
	const OVERVIEW_TTL = 900;

	/**
	 * Seconds after which the overview write lock counts as abandoned (it guards one option write).
	 */
	const OVERVIEW_WRITE_TTL = 30;

	/**
	 * Locks held by this request: name => token.
	 *
	 * @var array<string, string>
	 */
	private static $held = array();

	/**
	 * Whether the shutdown callback is registered.
	 *
	 * @var bool
	 */
	private static $shutdown_registered = false;

	/**
	 * Name of the batch lock of a meta key.
	 *
	 * @param string $meta_key Meta key.
	 * @return string Lock option name.
	 */
	public static function batch_lock_name( $meta_key ) {
		return 'rspmeac_lock_op_' . md5( $meta_key );
	}

	/**
	 * Abandon timeout of a lock.
	 *
	 * @param string $name Lock option name.
	 * @return int Seconds.
	 */
	public static function ttl( $name ) {
		if ( self::OVERVIEW === $name ) {
			return self::OVERVIEW_TTL;
		}

		if ( self::FIELD_SEARCH === $name ) {
			return self::FIELD_SEARCH_TTL;
		}

		return ( self::OVERVIEW_WRITE === $name ) ? self::OVERVIEW_WRITE_TTL : self::TTL;
	}

	/**
	 * Read the raw value of a lock row, bypassing the options cache.
	 *
	 * @param string $name Lock option name.
	 * @return string|null Lock token, or null when there is no lock.
	 */
	public static function token( $name ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Lock rows must be read from the database, never from a cache.
		return $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
	}

	/**
	 * Whether a lock token is still fresh (its request may still be running).
	 *
	 * @param string|null $token Lock token ("<timestamp>:<random>").
	 * @param int         $ttl   Abandon timeout in seconds.
	 * @return bool True when the lock is held and not abandoned.
	 */
	public static function is_fresh( $token, $ttl ) {
		return null !== $token && (int) $token > time() - $ttl;
	}

	/**
	 * Whether a lock is currently held by a running request.
	 *
	 * @param string $name Lock option name.
	 * @return bool
	 */
	public static function is_held( $name ) {
		return self::is_fresh( self::token( $name ), self::ttl( $name ) );
	}

	/**
	 * Acquire a lock atomically.
	 *
	 * Same pattern as WordPress core (WP_Upgrader::create_lock()): an
	 * INSERT IGNORE into the options table succeeds for exactly one request,
	 * even when several arrive at the same moment. The Options API cannot do
	 * this, because add_option() runs INSERT ... ON DUPLICATE KEY UPDATE. An
	 * abandoned lock (older than ttl()) is taken over with a delete that only
	 * matches the old token, so only one request can win it.
	 *
	 * Release it with release() as soon as the work is done. One shutdown
	 * callback releases every lock still held when the request ends (fatal
	 * error, wp_send_json_*() / exit); a second release is harmless.
	 *
	 * @param string $name Lock option name.
	 * @return string|false Lock token when this request now holds the lock, false otherwise.
	 */
	public static function acquire( $name ) {
		global $wpdb;

		$rspmeac_token  = time() . ':' . wp_generate_password( 12, false );
		$rspmeac_insert = $wpdb->prepare(
			"INSERT IGNORE INTO {$wpdb->options} ( option_name, option_value, autoload ) VALUES ( %s, %s, 'off' )",
			$name,
			$rspmeac_token
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Atomic lock (core WP_Upgrader pattern); query prepared above.
		$rspmeac_acquired = ( 1 === (int) $wpdb->query( $rspmeac_insert ) );

		if ( ! $rspmeac_acquired ) {
			$rspmeac_held = self::token( $name );

			if ( self::is_fresh( $rspmeac_held, self::ttl( $name ) ) ) {
				return false;
			}

			if ( null !== $rspmeac_held ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Takes over an abandoned lock; matches the old token only.
				$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $name, $rspmeac_held ) );
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Atomic lock (core WP_Upgrader pattern); query prepared above.
			$rspmeac_acquired = ( 1 === (int) $wpdb->query( $rspmeac_insert ) );
		}

		if ( ! $rspmeac_acquired ) {
			return false;
		}

		self::$held[ $name ] = $rspmeac_token;

		if ( ! self::$shutdown_registered ) {
			self::$shutdown_registered = true;
			register_shutdown_function( array( __CLASS__, 'release_all' ) );
		}

		return $rspmeac_token;
	}

	/**
	 * Acquire a lock, waiting up to a few seconds while another request holds it.
	 *
	 * For short critical sections only (a read-modify-write of one option).
	 *
	 * @param string $name    Lock option name.
	 * @param float  $timeout Seconds to wait at most.
	 * @return string|false Lock token, or false when the lock stayed busy.
	 */
	public static function acquire_wait( $name, $timeout = 5.0 ) {
		$rspmeac_deadline = microtime( true ) + $timeout;

		do {
			$rspmeac_token = self::acquire( $name );
			if ( false !== $rspmeac_token ) {
				return $rspmeac_token;
			}
			usleep( 100000 );
		} while ( microtime( true ) < $rspmeac_deadline );

		return false;
	}

	/**
	 * Renew a held lock, so a long piece of work is not taken over as abandoned.
	 *
	 * @param string $name  Lock option name.
	 * @param string $token Current token.
	 * @return string|false New token, or false when the lock no longer carries $token.
	 */
	public static function renew( $name, $token ) {
		global $wpdb;

		$rspmeac_new = time() . ':' . wp_generate_password( 12, false );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Lock rows bypass the Options API; matches the own token only.
		$rspmeac_updated = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $rspmeac_new, $name, $token ) );

		if ( 1 !== (int) $rspmeac_updated ) {
			return false;
		}

		self::$held[ $name ] = $rspmeac_new;

		return $rspmeac_new;
	}

	/**
	 * Make the next get_option() / get_transient() read an option from the database.
	 *
	 * Without a persistent object cache, a long-running process keeps its own
	 * copy of options it has read (and remembers missing ones), so a value
	 * written by another request would stay invisible. With a persistent
	 * object cache, the cache is shared and already current.
	 *
	 * @param string $name Option name (for a transient: '_transient_' . name).
	 * @return void
	 */
	public static function forget_cached_option( $name ) {
		if ( wp_using_ext_object_cache() ) {
			return;
		}

		wp_cache_delete( $name, 'options' );

		$rspmeac_notoptions = wp_cache_get( 'notoptions', 'options' );
		if ( is_array( $rspmeac_notoptions ) && isset( $rspmeac_notoptions[ $name ] ) ) {
			unset( $rspmeac_notoptions[ $name ] );
			wp_cache_set( 'notoptions', $rspmeac_notoptions, 'options' );
		}
	}

	/**
	 * Release a lock, but only when it still carries the given token.
	 *
	 * @param string $name  Lock option name.
	 * @param string $token Token returned by acquire().
	 * @return void
	 */
	public static function release( $name, $token ) {
		global $wpdb;

		if ( isset( self::$held[ $name ] ) && self::$held[ $name ] === $token ) {
			unset( self::$held[ $name ] );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Releases the own lock row only.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $name, $token ) );
	}

	/**
	 * Release every lock this request still holds (shutdown callback).
	 *
	 * @return void
	 */
	public static function release_all() {
		foreach ( self::$held as $rspmeac_name => $rspmeac_token ) {
			self::release( $rspmeac_name, $rspmeac_token );
		}
	}

	/**
	 * Delete abandoned lock rows and expired operation checkpoints.
	 *
	 * Operations that were never finished (tab closed, retries used up) leave
	 * their rspmeac_op_* checkpoint behind; it is harmless after it expires,
	 * but would stay in wp_options forever without this cleanup.
	 *
	 * @return int Number of rows removed.
	 */
	public static function purge_expired() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prefix lookup has no core API; option_name is indexed.
		$rspmeac_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( 'rspmeac_op_' ) . '%',
				$wpdb->esc_like( 'rspmeac_lock_' ) . '%'
			)
		);

		$rspmeac_removed = 0;

		foreach ( (array) $rspmeac_rows as $rspmeac_row ) {
			if ( 0 === strpos( $rspmeac_row->option_name, 'rspmeac_lock_' ) ) {
				if ( ! self::is_fresh( $rspmeac_row->option_value, self::ttl( $rspmeac_row->option_name ) ) ) {
					self::release( $rspmeac_row->option_name, $rspmeac_row->option_value );
					++$rspmeac_removed;
				}
				continue;
			}

			$rspmeac_state = RSPMEAC_Value_Replacer::unserialize( $rspmeac_row->option_value );
			$rspmeac_state = $rspmeac_state['value'];
			if ( ! is_array( $rspmeac_state ) || ! isset( $rspmeac_state['expires'] ) || (int) $rspmeac_state['expires'] < time() ) {
				delete_option( $rspmeac_row->option_name );
				++$rspmeac_removed;
			}
		}

		return $rspmeac_removed;
	}
}
