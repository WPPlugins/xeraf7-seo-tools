<?php
/**
 * Database schema, activation and upgrades.
 *
 * @package XeraF7SEOTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class TTSEO_DB {

	const DB_VERSION_OPTION = 'ttseo_db_version';
	const CRON_HOOK         = 'ttseo_daily_cleanup';

	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'ttseo_' . $name;
	}

	public static function activate() {
		self::create_tables();
		if ( false === get_option( TTSEO_Util::OPTION ) ) {
			add_option( TTSEO_Util::OPTION, TTSEO_Util::defaults(), '', 'no' );
		}
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	public static function maybe_upgrade() {
		if ( get_option( self::DB_VERSION_OPTION ) !== TTSEO_VERSION ) {
			self::create_tables();
			self::migrate_empty_defaults();
			if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
				wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
			}
		}
	}

	/**
	 * One-time: v1.0.0 saved "recent posts / search / did-you-mean" as ON. The error pages
	 * are meant to be empty until the admin adds something, so switch those off once.
	 */
	private static function migrate_empty_defaults() {
		if ( get_option( 'ttseo_empty_defaults_done' ) ) {
			return;
		}
		$o = get_option( TTSEO_Util::OPTION );
		if ( is_array( $o ) ) {
			foreach ( array( 'show_recent', 'show_search', 'show_suggest', 'show_home' ) as $k ) {
				$o[ $k ] = 0;
			}
			update_option( TTSEO_Util::OPTION, $o, false );
		}
		update_option( 'ttseo_empty_defaults_done', 1, false );
	}

	private static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$rules   = self::table( 'rules' );
		$log     = self::table( 'log' );
		$daily   = self::table( 'daily' );

		dbDelta(
			"CREATE TABLE {$rules} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  match_type varchar(10) NOT NULL DEFAULT 'exact',
  path varchar(255) NOT NULL,
  path_hash char(32) NOT NULL,
  case_ins tinyint(1) NOT NULL DEFAULT 1,
  hits bigint(20) unsigned NOT NULL DEFAULT 0,
  last_hit datetime DEFAULT NULL,
  created datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY type_hash (match_type,path_hash)
) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$log} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  path varchar(255) NOT NULL,
  path_hash char(32) NOT NULL,
  hits bigint(20) unsigned NOT NULL DEFAULT 1,
  first_seen datetime NOT NULL,
  last_seen datetime NOT NULL,
  referrer_host varchar(100) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  UNIQUE KEY path_hash (path_hash),
  KEY last_seen (last_seen),
  KEY hits (hits)
) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$daily} (
  day date NOT NULL,
  c404 int(10) unsigned NOT NULL DEFAULT 0,
  c410 int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (day)
) {$charset};"
		);

		update_option( self::DB_VERSION_OPTION, TTSEO_VERSION, false );
	}
}
