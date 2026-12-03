<?php
/**
 * 410 rules: storage and matching.
 *
 * All SQL goes through $wpdb->prepare() (table and column names use the %i identifier
 * placeholder, WordPress 6.2+). The plugin stores its data in its own custom tables, so
 * direct queries are intentional and WordPress core has no API to cache them.
 *
 * @package XeraF7SEOTools
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- custom plugin tables.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class TTSEO_Rules {

	const COUNT_OPTION = 'ttseo_rule_count';
	const MAX_REGEX    = 100;

	public static function count() {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', TTSEO_DB::table( 'rules' ) ) );
	}

	private static function refresh_count() {
		update_option( self::COUNT_OPTION, self::count(), true );
	}

	/**
	 * @return true|string True on insert, otherwise an error/skip code.
	 */
	public static function add_exact( $raw ) {
		global $wpdb;
		$path = TTSEO_Util::normalize_path( $raw );
		if ( '' === $path ) {
			return 'invalid';
		}
		if ( TTSEO_Util::is_protected_path( $path ) ) {
			return 'protected';
		}
		if ( self::count() >= TTSEO_MAX_RULES ) {
			return 'limit';
		}
		$ok = $wpdb->insert(
			TTSEO_DB::table( 'rules' ),
			array(
				'match_type' => 'exact',
				'path'       => $path,
				'path_hash'  => TTSEO_Util::path_hash( $path ),
				'case_ins'   => 1,
				'created'    => current_time( 'mysql', true ),
			),
			array( '%s', '%s', '%s', '%d', '%s' )
		);
		if ( false === $ok ) {
			return 'duplicate';
		}
		self::refresh_count();
		return true;
	}

	public static function add_regex( $pattern, $ci = true ) {
		global $wpdb;
		$pattern = trim( (string) $pattern );
		$valid   = TTSEO_Util::validate_regex( $pattern );
		if ( true !== $valid ) {
			return $valid;
		}
		$t     = TTSEO_DB::table( 'rules' );
		$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE match_type = %s', $t, 'regex' ) );
		if ( $count >= self::MAX_REGEX ) {
			return 'limit';
		}
		$ok = $wpdb->insert(
			$t,
			array(
				'match_type' => 'regex',
				'path'       => $pattern,
				'path_hash'  => md5( $pattern . ( $ci ? '|i' : '' ) ),
				'case_ins'   => $ci ? 1 : 0,
				'created'    => current_time( 'mysql', true ),
			),
			array( '%s', '%s', '%s', '%d', '%s' )
		);
		if ( false === $ok ) {
			return 'duplicate';
		}
		self::refresh_count();
		return true;
	}

	/**
	 * Delete rules by id (callers cap the list at 500 ids).
	 *
	 * @param int[] $ids Rule ids.
	 * @return int Number of deleted rows.
	 */
	public static function delete( array $ids ) {
		global $wpdb;
		$n = 0;
		foreach ( array_unique( array_filter( array_map( 'absint', $ids ) ) ) as $id ) {
			$res = $wpdb->delete( TTSEO_DB::table( 'rules' ), array( 'id' => $id ), array( '%d' ) );
			if ( $res ) {
				$n += (int) $res;
			}
		}
		self::refresh_count();
		return $n;
	}

	public static function delete_all() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', TTSEO_DB::table( 'rules' ) ) );
		self::refresh_count();
	}

	/**
	 * Find the rule matching a normalised path.
	 *
	 * @return int Rule id or 0.
	 */
	public static function match( $path ) {
		global $wpdb;
		if ( '' === $path || ! (int) get_option( self::COUNT_OPTION, 0 ) ) {
			return 0;
		}
		$t  = TTSEO_DB::table( 'rules' );
		$id = (int) $wpdb->get_var(
			$wpdb->prepare( 'SELECT id FROM %i WHERE match_type = %s AND path_hash = %s LIMIT 1', $t, 'exact', TTSEO_Util::path_hash( $path ) )
		);
		if ( $id ) {
			return $id;
		}
		$regex = $wpdb->get_results( $wpdb->prepare( 'SELECT id, path, case_ins FROM %i WHERE match_type = %s LIMIT %d', $t, 'regex', self::MAX_REGEX ) );
		foreach ( (array) $regex as $r ) {
			if ( TTSEO_Util::regex_match( $r->path, (bool) $r->case_ins, $path ) ) {
				return (int) $r->id;
			}
		}
		return 0;
	}

	public static function record_hit( $id ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET hits = hits + 1, last_hit = %s WHERE id = %d', TTSEO_DB::table( 'rules' ), current_time( 'mysql', true ), $id ) );
	}

	/**
	 * Paginated list. The sort column is chosen from a whitelist and passed as an identifier.
	 */
	public static function query( $args ) {
		global $wpdb;
		$t       = TTSEO_DB::table( 'rules' );
		$per     = max( 1, min( 100, (int) $args['per_page'] ) );
		$offset  = ( max( 1, (int) $args['page'] ) - 1 ) * $per;
		$cols    = array(
			'path'    => 'path',
			'hits'    => 'hits',
			'created' => 'created',
			'type'    => 'match_type',
		);
		$orderby = isset( $cols[ $args['orderby'] ] ) ? $cols[ $args['orderby'] ] : 'created';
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

	public static function total_hits() {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(hits),0) FROM %i', TTSEO_DB::table( 'rules' ) ) );
	}
}
