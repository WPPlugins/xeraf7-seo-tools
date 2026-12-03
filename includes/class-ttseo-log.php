<?php
/**
 * 404 monitor. Privacy-first: no IP address, no user agent, no query string.
 * Only the path, a hit counter and the referrer *hostname* are stored.
 *
 * All SQL goes through $wpdb->prepare() (identifiers use %i, WordPress 6.2+). Data lives in
 * the plugin's own custom tables, so direct queries are intentional.
 *
 * @package XeraF7SEOTools
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- custom plugin tables.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class TTSEO_Log {

	public static function init() {
		add_action( TTSEO_DB::CRON_HOOK, array( __CLASS__, 'cleanup' ) );
	}

	public static function record( $path ) {
		global $wpdb;
		$s = TTSEO_Util::settings();
		if ( empty( $s['log_enabled'] ) || '' === $path ) {
			return;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) {
			return;
		}

		$ref  = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';
		$host = TTSEO_Util::referrer_host( $ref );
		$now  = current_time( 'mysql', true );
		$t    = TTSEO_DB::table( 'log' );
		$hash = TTSEO_Util::path_hash( $path );

		// Hard cap: when full, only existing rows are updated (blocks log-flood DoS).
		$count = get_transient( 'ttseo_log_count' );
		if ( false === $count ) {
			$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $t ) );
			set_transient( 'ttseo_log_count', $count, 5 * MINUTE_IN_SECONDS );
		}

		if ( (int) $count >= TTSEO_MAX_LOG_ROWS ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET hits = hits + 1, last_seen = %s WHERE path_hash = %s', $t, $now, $hash ) );
			return;
		}

		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO %i (path, path_hash, hits, first_seen, last_seen, referrer_host) VALUES (%s, %s, 1, %s, %s, %s)
				ON DUPLICATE KEY UPDATE hits = hits + 1, last_seen = VALUES(last_seen), referrer_host = IF(VALUES(referrer_host) <> '', VALUES(referrer_host), referrer_host)",
				$t,
				$path,
				$hash,
				$now,
				$now,
				$host
			)
		);
	}

	public static function daily( $type ) {
		global $wpdb;
		$t   = TTSEO_DB::table( 'daily' );
		$day = current_time( 'Y-m-d', true );
		if ( '410' === $type ) {
			$wpdb->query( $wpdb->prepare( 'INSERT INTO %i (day, c404, c410) VALUES (%s, 0, 1) ON DUPLICATE KEY UPDATE c410 = c410 + 1', $t, $day ) );
		} else {
			$wpdb->query( $wpdb->prepare( 'INSERT INTO %i (day, c404, c410) VALUES (%s, 1, 0) ON DUPLICATE KEY UPDATE c404 = c404 + 1', $t, $day ) );
		}
	}

	public static function cleanup() {
		global $wpdb;
		$s    = TTSEO_Util::settings();
		$days = max( 1, (int) $s['log_retention'] );
		$cut  = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE last_seen < %s', TTSEO_DB::table( 'log' ), $cut ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE day < %s', TTSEO_DB::table( 'daily' ), gmdate( 'Y-m-d', time() - 90 * DAY_IN_SECONDS ) ) );
		delete_transient( 'ttseo_log_count' );
	}

	/**
	 * Delete log rows by id (callers cap the list at 500 ids).
	 *
	 * @param int[] $ids Row ids.
	 * @return int Number of deleted rows.
	 */
	public static function delete( array $ids ) {
		global $wpdb;
		$n = 0;
		foreach ( array_unique( array_filter( array_map( 'absint', $ids ) ) ) as $id ) {
			$res = $wpdb->delete( TTSEO_DB::table( 'log' ), array( 'id' => $id ), array( '%d' ) );
			if ( $res ) {
				$n += (int) $res;
			}
		}
		delete_transient( 'ttseo_log_count' );
		return $n;
	}

	public static function clear() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', TTSEO_DB::table( 'log' ) ) );
		delete_transient( 'ttseo_log_count' );
	}

	public static function get_by_ids( array $ids ) {
		global $wpdb;
		$out = array();
		foreach ( array_unique( array_filter( array_map( 'absint', $ids ) ) ) as $id ) {
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', TTSEO_DB::table( 'log' ), $id ) );
			if ( $row ) {
				$out[] = $row;
			}
		}
		return $out;
	}

	public static function query( $args ) {
		global $wpdb;
		$t       = TTSEO_DB::table( 'log' );
		$per     = max( 1, min( 100, (int) $args['per_page'] ) );
		$offset  = ( max( 1, (int) $args['page'] ) - 1 ) * $per;
		$cols    = array(
			'path'       => 'path',
			'hits'       => 'hits',
			'last_seen'  => 'last_seen',
			'first_seen' => 'first_seen',
		);
		$orderby = isset( $cols[ $args['orderby'] ] ) ? $cols[ $args['orderby'] ] : 'hits';
		$like    = '%' . $wpdb->esc_like( (string) $args['search'] ) . '%';

		$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE path LIKE %s', $t, $like ) );
		if ( 'ASC' === strtoupper( (string) $args['order'] ) ) {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE path LIKE %s ORDER BY %i ASC, id DESC LIMIT %d OFFSET %d', $t, $like, $orderby, $per, $offset ) );
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE path LIKE %s ORDER BY %i DESC, id DESC LIMIT %d OFFSET %d', $t, $like, $orderby, $per, $offset ) );
		}
		return array(
			'rows'  => (array) $rows,
			'total' => $total,
		);
	}

	public static function stats() {
		global $wpdb;
		$r = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*) AS urls, COALESCE(SUM(hits),0) AS hits FROM %i', TTSEO_DB::table( 'log' ) ) );
		return array(
			'urls' => $r ? (int) $r->urls : 0,
			'hits' => $r ? (int) $r->hits : 0,
		);
	}

	public static function top( $limit = 5 ) {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY hits DESC, id DESC LIMIT %d', TTSEO_DB::table( 'log' ), $limit ) );
	}

	/** Last $days days of counts, oldest first, zero-filled. */
	public static function series( $days = 14 ) {
		global $wpdb;
		$from = gmdate( 'Y-m-d', time() - ( $days - 1 ) * DAY_IN_SECONDS );
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT day, c404, c410 FROM %i WHERE day >= %s', TTSEO_DB::table( 'daily' ), $from ) );
		$map  = array();
		foreach ( (array) $rows as $r ) {
			$map[ $r->day ] = $r;
		}
		$out = array();
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$d     = gmdate( 'Y-m-d', time() - $i * DAY_IN_SECONDS );
			$out[] = array(
				'day'  => $d,
				'c404' => isset( $map[ $d ] ) ? (int) $map[ $d ]->c404 : 0,
				'c410' => isset( $map[ $d ] ) ? (int) $map[ $d ]->c410 : 0,
			);
		}
		return $out;
	}
}
