<?php
/**
 * Display labels of overview rows for the admin screens.
 *
 * @package PostMetaEAC_RotiStudio
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Turns raw overview rows into the labelled payload the admin table shows.
 *
 * The service layer returns raw values (integers, lists); numbers are
 * formatted for the user's locale only here, at the edge.
 *
 * @internal
 */
final class RSPMEAC_Row_Formatter {

	/**
	 * Format a byte size as megabytes for the overview table.
	 *
	 * The "MB" unit is never translated.
	 *
	 * @param int $bytes Size in bytes.
	 * @return string Size with unit, e.g. "1.25 MB".
	 */
	public static function format_size_mb( $bytes ) {
		$rspmeac_bytes = max( 0, (int) $bytes );
		$rspmeac_mb    = $rspmeac_bytes / ( 1024 * 1024 );

		return number_format_i18n( $rspmeac_mb, 2 ) . ' MB';
	}

	/**
	 * Labelled payload of one raw row.
	 *
	 * @param array $row Raw row from RSPMEAC_Overview.
	 * @return array<string, mixed> Row payload for the admin table.
	 */
	public static function format_row( array $row ) {
		if ( empty( $row['exists'] ) ) {
			return array(
				'exists'   => false,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- JSON/API payload key, not a database query argument.
				'meta_key' => (string) $row['meta_key'],
			);
		}

		$rspmeac_types   = $row['post_types'];
		$rspmeac_details = array();

		foreach ( $rspmeac_types as $rspmeac_post_type ) {
			$rspmeac_c         = isset( $row['counts'][ $rspmeac_post_type ] ) ? (int) $row['counts'][ $rspmeac_post_type ] : 0;
			$rspmeac_details[] = $rspmeac_post_type . ': ' . number_format_i18n( $rspmeac_c );
		}

		return array(
			'exists'        => true,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- JSON/API payload key, not a database query argument.
			'meta_key'      => (string) $row['meta_key'],
			'source'        => (string) $row['source'],
			'post_types'    => implode( ', ', $rspmeac_types ),
			'count'         => number_format_i18n( (int) $row['count'] ),
			'count_details' => ( count( $rspmeac_types ) > 1 ) ? implode( ', ', $rspmeac_details ) : '',
			'size'          => self::format_size_mb( (int) $row['size_bytes'] ),
			'sample'        => (string) $row['sample'],
		);
	}
}
