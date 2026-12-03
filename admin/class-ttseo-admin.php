<?php
/**
 * Admin UI and form handlers.
 *
 * Every state-changing handler: capability check + nonce, input whitelisted,
 * output escaped, redirects via wp_safe_redirect() with fixed notice codes.
 *
 * @package XeraF7SEOTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class TTSEO_Admin {

	const SLUG       = 'xeraf7-seo-tools';
	const CAP        = 'manage_options';
	const MAX_CSV    = 1048576; // 1 MB.
	const MAX_CSV_ROWS = 5000;

	private static $hook = '';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'privacy_policy' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( TTSEO_FILE ), array( __CLASS__, 'action_links' ) );

		foreach ( array( 'save_settings', 'add_rules', 'rules_bulk', 'import_csv', 'export_csv', 'log_bulk', 'preview', 'save_security', 'save_theme' ) as $a ) {
			add_action( 'admin_post_ttseo_' . $a, array( __CLASS__, 'handle_' . $a ) );
		}
	}

	/** Suggested text for Settings > Privacy > Policy Guide. */
	public static function privacy_policy() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text = '<h2>' . esc_html__( 'Missing page (404) log', 'xeraf7-seo-tools' ) . '</h2><p>' . esc_html__( 'When a visitor requests a page that does not exist, XeraF7 SEO Tools stores the requested path without its query string, a hit counter, the first and last time it was requested, and the hostname of the referring website. It does not store IP addresses, user agents, cookies or user names, and it does not send data to other websites. Entries are deleted automatically after the retention period set in the plugin settings.', 'xeraf7-seo-tools' ) . '</p>';
		wp_add_privacy_policy_content( 'XeraF7 SEO Tools', wp_kses_post( wpautop( $text, false ) ) );
	}

	public static function menu() {
		self::$hook = add_menu_page(
			'XeraF7 SEO Tools',
			'XeraF7 SEO Tools',
			self::CAP,
			self::SLUG,
			array( __CLASS__, 'render_page' ),
			'dashicons-shield',
			80
		);
	}

	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url( 'dashboard' ) ) . '">' . esc_html__( 'Open', 'xeraf7-seo-tools' ) . '</a>' );
		return $links;
	}

	public static function assets( $hook ) {
		if ( $hook !== self::$hook ) {
			return;
		}
		// File mtime as version: cache busting even when the plugin version number does not change.
		$css_file = TTSEO_DIR . 'assets/admin.css';
		$js_file  = TTSEO_DIR . 'assets/admin.js';
		$css_v    = file_exists( $css_file ) ? (string) filemtime( $css_file ) : '';
		$js_v     = file_exists( $js_file ) ? (string) filemtime( $js_file ) : '';
		wp_enqueue_style( 'ttseo-admin', TTSEO_URL . 'assets/admin.css', array(), $css_v ? $css_v : TTSEO_VERSION );
		wp_enqueue_script( 'ttseo-admin', TTSEO_URL . 'assets/admin.js', array(), $js_v ? $js_v : TTSEO_VERSION, true );
	}

	/* ------------------------------------------------------------------ */
	/* Helpers                                                             */
	/* ------------------------------------------------------------------ */

	/** Static, trusted SVG path markup (24x24 stroke icons). */
	private static function icon( $name ) {
		$i = array(
			'dashboard' => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
			'page'      => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/>',
			'rules'     => '<circle cx="12" cy="12" r="9"/><path d="M5.6 5.6l12.8 12.8"/>',
			'log'       => '<path d="M3 12h4l3-8 4 16 3-8h4"/>',
			'security'  => '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/>',
			'settings'  => '<path d="M4 6h8M18 6h2M4 12h2M12 12h8M4 18h10M20 18h0"/><circle cx="15" cy="6" r="2"/><circle cx="9" cy="12" r="2"/><circle cx="17" cy="18" r="2"/>',
			'broken'    => '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1"/><path d="M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>',
			'eye'       => '<path d="M3 12s3.5-7 9-7 9 7 9 7-3.5 7-9 7-9-7-9-7z"/><circle cx="12" cy="12" r="3"/>',
			'arrow'     => '<path d="M5 12h14M13 6l6 6-6 6"/>',
		);
		return isset( $i[ $name ] ) ? $i[ $name ] : '';
	}

	/** Allow-list used when printing the plugin's own SVG icons. */
	private static function svg_allowed() {
		return array(
			'svg'    => array(
				'viewbox'     => true,
				'aria-hidden' => true,
			),
			'path'   => array( 'd' => true ),
			'rect'   => array(
				'x'      => true,
				'y'      => true,
				'width'  => true,
				'height' => true,
				'rx'     => true,
			),
			'circle' => array(
				'cx' => true,
				'cy' => true,
				'r'  => true,
			),
		);
	}

	private static function svg( $name ) {
		return '<svg viewBox="0 0 24 24" aria-hidden="true">' . self::icon( $name ) . '</svg>';
	}

	private static function tabs() {
		return array(
			'dashboard' => __( 'Dashboard', 'xeraf7-seo-tools' ),
			'page'      => __( '404 Page', 'xeraf7-seo-tools' ),
			'rules'     => __( '410 Manager', 'xeraf7-seo-tools' ),
			'log'       => __( '404 Monitor', 'xeraf7-seo-tools' ),
			'security'  => __( 'Security Headers', 'xeraf7-seo-tools' ),
			'settings'  =>__( 'Settings', 'xeraf7-seo-tools' ),
		);
	}

	private static function url( $tab, $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG, 'tab' => $tab ), $args ), admin_url( 'admin.php' ) );
	}

	private static function require_cap() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'xeraf7-seo-tools' ), '', array( 'response' => 403 ) );
		}
	}

	private static function back( $tab, $code, $n = 0 ) {
		wp_safe_redirect( self::url( $tab, array( 'tt' => $code, 'n' => absint( $n ) ) ) );
		exit;
	}

	private static function post_ids() {
		$ids = isset( $_POST['ids'] ) && is_array( $_POST['ids'] ) ? array_map( 'absint', wp_unslash( $_POST['ids'] ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification -- read-only navigation parameter, no state is changed
		return array_slice( array_filter( $ids ), 0, 500 );
	}

	private static function notice_text( $code, $n ) {
		$map = array(
			'saved'        => __( 'Settings saved.', 'xeraf7-seo-tools' ),
			'sec_saved'    => __( 'Security headers updated. Purge any page cache so the new headers reach visitors.', 'xeraf7-seo-tools' ),
			/* translators: %d: number */
			'rules_added'  => sprintf( _n( '%d URL set to 410 Gone.', '%d URLs set to 410 Gone.', $n, 'xeraf7-seo-tools' ), $n ),
			/* translators: %d: number */
			'rules_deleted' => sprintf( _n( '%d rule removed.', '%d rules removed.', $n, 'xeraf7-seo-tools' ), $n ),
			'rules_cleared' => __( 'All 410 rules removed.', 'xeraf7-seo-tools' ),
			/* translators: %d: number */
			'imported'     => sprintf( _n( 'Import finished: %d URL added.', 'Import finished: %d URLs added.', $n, 'xeraf7-seo-tools' ), $n ),
			/* translators: %d: number */
			'log_deleted'  => sprintf( _n( '%d log entry removed.', '%d log entries removed.', $n, 'xeraf7-seo-tools' ), $n ),
			'log_cleared'  => __( '404 log cleared.', 'xeraf7-seo-tools' ),
			/* translators: %d: number */
			'log_to_410'   => sprintf( _n( '%d URL moved to 410 Gone.', '%d URLs moved to 410 Gone.', $n, 'xeraf7-seo-tools' ), $n ),
		);
		$err = array(
			'invalid'     => __( 'That is not a valid URL or path on this site.', 'xeraf7-seo-tools' ),
			'protected'   => __( 'That path is protected and cannot be set to 410.', 'xeraf7-seo-tools' ),
			'duplicate'   => __( 'Nothing added: those URLs already exist.', 'xeraf7-seo-tools' ),
			'limit'       => __( 'Rule limit reached.', 'xeraf7-seo-tools' ),
			'regex_len'   => __( 'The pattern must be 1 to 200 characters.', 'xeraf7-seo-tools' ),
			'regex_bad'   => __( 'That regular expression is not valid.', 'xeraf7-seo-tools' ),
			'regex_risky' => __( 'That pattern looks unsafe (nested repeats can freeze the server). Please simplify it.', 'xeraf7-seo-tools' ),
			'no_file'     => __( 'Please choose a CSV file.', 'xeraf7-seo-tools' ),
			'bad_file'    => __( 'The file was rejected. Upload a plain .csv or .txt file under 1 MB.', 'xeraf7-seo-tools' ),
			'empty'       => __( 'Nothing to do.', 'xeraf7-seo-tools' ),
		);
		if ( isset( $map[ $code ] ) ) {
			return array( 'ok', $map[ $code ] );
		}
		if ( isset( $err[ $code ] ) ) {
			return array( 'err', $err[ $code ] );
		}
		return null;
	}

	/* ------------------------------------------------------------------ */
	/* Handlers                                                            */
	/* ------------------------------------------------------------------ */

	public static function handle_save_settings() {
		self::require_cap();
		check_admin_referer( 'ttseo_save_settings' );
		$section = isset( $_POST['section'] ) && 'settings' === sanitize_key( wp_unslash( $_POST['section'] ) ) ? 'settings' : 'page';
		$keys    = array(
			'page'     => array_merge( array( 'custom_404' ), TTSEO_Util::page_keys() ),
			'settings' => array( 'log_enabled', 'log_retention', 'auto_410_trash', 'noindex_header', 'wipe_on_delete' ),
		);
		$in      = isset( $_POST['ttseo'] ) && is_array( $_POST['ttseo'] ) ? wp_unslash( $_POST['ttseo'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- every key is whitelisted and sanitised in TTSEO_Util::sanitize_settings()
		$clean   = TTSEO_Util::sanitize_settings( $in );
		$new     = TTSEO_Util::settings();
		foreach ( $keys[ $section ] as $k ) {
			$new[ $k ] = $clean[ $k ];
		}
		update_option( TTSEO_Util::OPTION, $new, false );
		delete_transient( 'ttseo_pv_u' . get_current_user_id() ); // Saved now: drop any stale unsaved preview.
		TTSEO_Util::reset_cache();
		self::back( $section, 'saved' );
	}

	/** Remembers the light/dark choice per user (so the page is rendered in the right theme, with no flash). */
	public static function handle_save_theme() {
		self::require_cap();
		check_admin_referer( 'ttseo_theme' );
		$theme = isset( $_POST['theme'] ) ? sanitize_key( wp_unslash( $_POST['theme'] ) ) : '';
		if ( in_array( $theme, array( 'light', 'dark' ), true ) ) {
			update_user_meta( get_current_user_id(), 'ttseo_theme', $theme );
		}
		wp_die( '', '', array( 'response' => 204 ) );
	}

	public static function handle_save_security() {
		self::require_cap();
		check_admin_referer( 'ttseo_save_security' );
		$in = isset( $_POST['sec'] ) && is_array( $_POST['sec'] ) ? wp_unslash( $_POST['sec'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- only known keys with 0/1 values are kept in TTSEO_Security::sanitize()
		TTSEO_Security::save( $in );
		self::back( 'security', 'sec_saved' );
	}

	public static function handle_add_rules() {
		self::require_cap();
		check_admin_referer( 'ttseo_add_rules' );
		$type = isset( $_POST['type'] ) && 'regex' === $_POST['type'] ? 'regex' : 'exact';

		if ( 'regex' === $type ) {
			$pattern = isset( $_POST['pattern'] ) ? trim( (string) wp_unslash( $_POST['pattern'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- validated by TTSEO_Util::validate_regex() before use
			$r       = TTSEO_Rules::add_regex( $pattern, ! empty( $_POST['ci'] ) );
			self::back( 'rules', true === $r ? 'rules_added' : $r, true === $r ? 1 : 0 );
		}

		$raw   = isset( $_POST['urls'] ) ? (string) wp_unslash( $_POST['urls'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- each line is validated by TTSEO_Util::normalize_path() before use
		$lines = array_slice( preg_split( '/\r\n|\r|\n/', $raw ), 0, 200 );
		$added = 0;
		$first = '';
		foreach ( $lines as $line ) {
			if ( '' === trim( $line ) ) {
				continue;
			}
			$r = TTSEO_Rules::add_exact( $line );
			if ( true === $r ) {
				$added++;
			} elseif ( '' === $first ) {
				$first = $r;
			}
		}
		if ( $added ) {
			self::back( 'rules', 'rules_added', $added );
		}
		self::back( 'rules', '' !== $first ? $first : 'empty' );
	}

	public static function handle_rules_bulk() {
		self::require_cap();
		check_admin_referer( 'ttseo_rules_bulk' );
		$bulk = isset( $_POST['bulk'] ) ? sanitize_key( wp_unslash( $_POST['bulk'] ) ) : '';
		if ( 'delete_all' === $bulk ) {
			TTSEO_Rules::delete_all();
			self::back( 'rules', 'rules_cleared' );
		}
		if ( 'delete' === $bulk ) {
			$n = TTSEO_Rules::delete( self::post_ids() );
			self::back( 'rules', $n ? 'rules_deleted' : 'empty', $n );
		}
		self::back( 'rules', 'empty' );
	}

	public static function handle_import_csv() {
		self::require_cap();
		check_admin_referer( 'ttseo_import_csv' );

		if ( empty( $_FILES['csv'] ) || ! is_array( $_FILES['csv'] ) || empty( $_FILES['csv']['tmp_name'] ) ) {
			self::back( 'rules', 'no_file' );
		}
		$f = $_FILES['csv']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- each field is validated below (error code, size, extension, MIME type, is_uploaded_file)

		if ( ! isset( $f['error'], $f['size'], $f['name'] ) || UPLOAD_ERR_OK !== (int) $f['error'] || ! is_uploaded_file( $f['tmp_name'] ) || (int) $f['size'] < 1 || (int) $f['size'] > self::MAX_CSV ) {
			self::back( 'rules', 'bad_file' );
		}
		$ext = strtolower( pathinfo( sanitize_file_name( wp_unslash( $f['name'] ) ), PATHINFO_EXTENSION ) );
		if ( ! in_array( $ext, array( 'csv', 'txt' ), true ) ) {
			self::back( 'rules', 'bad_file' );
		}
		$type = wp_check_filetype_and_ext(
			$f['tmp_name'],
			sanitize_file_name( wp_unslash( $f['name'] ) ),
			array(
				'csv' => 'text/csv',
				'txt' => 'text/plain',
			)
		);
		if ( empty( $type['ext'] ) ) {
			self::back( 'rules', 'bad_file' );
		}
		if ( function_exists( 'finfo_open' ) ) {
			$fi   = finfo_open( FILEINFO_MIME_TYPE );
			$mime = $fi ? finfo_file( $fi, $f['tmp_name'] ) : '';
			if ( $fi ) {
				finfo_close( $fi );
			}
			if ( $mime && 0 !== strpos( $mime, 'text/' ) && ! in_array( $mime, array( 'application/csv', 'application/vnd.ms-excel', 'application/octet-stream' ), true ) ) {
				self::back( 'rules', 'bad_file' );
			}
		}

		$h = fopen( $f['tmp_name'], 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- reading the uploaded temporary file / streaming a CSV download
		if ( ! $h ) {
			self::back( 'rules', 'bad_file' );
		}
		// Strip UTF-8 BOM.
		if ( "\xEF\xBB\xBF" !== fread( $h, 3 ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions -- reading the uploaded temporary file / streaming a CSV download
			rewind( $h );
		}

		$col        = 0;
		$has_header = ! empty( $_POST['has_header'] );
		if ( $has_header ) {
			$head = fgetcsv( $h, 4096 );
			if ( is_array( $head ) ) {
				foreach ( $head as $i => $name ) {
					if ( in_array( strtolower( trim( (string) $name ) ), array( 'url', 'path', 'uri', 'address', 'link' ), true ) ) {
						$col = $i;
						break;
					}
				}
			}
		}

		$added = 0;
		$rows  = 0;
		$first = '';
		while ( $rows < self::MAX_CSV_ROWS ) {
			$row = fgetcsv( $h, 4096 );
			if ( false === $row ) {
				break;
			}
			$rows++;
			if ( ! isset( $row[ $col ] ) || '' === trim( (string) $row[ $col ] ) ) {
				continue;
			}
			$r = TTSEO_Rules::add_exact( (string) $row[ $col ] );
			if ( true === $r ) {
				$added++;
			} elseif ( '' === $first ) {
				$first = $r;
			}
		}
		fclose( $h ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- reading the uploaded temporary file / streaming a CSV download

		if ( $added ) {
			self::back( 'rules', 'imported', $added );
		}
		self::back( 'rules', '' !== $first ? $first : 'empty' );
	}

	public static function handle_export_csv() {
		self::require_cap();
		check_admin_referer( 'ttseo_export_csv' );
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT match_type, path, hits, created FROM %i ORDER BY id ASC LIMIT %d', TTSEO_DB::table( 'rules' ), 20000 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- reading the plugin's own table.

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Disposition: attachment; filename="xeraf7-seo-tools-410-' . gmdate( 'Y-m-d' ) . '.csv"' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- reading the uploaded temporary file / streaming a CSV download
		fputcsv( $out, array( 'url', 'type', 'hits', 'added_utc' ) );
		foreach ( (array) $rows as $r ) {
			fputcsv( $out, array( TTSEO_Util::csv_safe( $r->path ), $r->match_type, (int) $r->hits, $r->created ) );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- reading the uploaded temporary file / streaming a CSV download
		exit;
	}

	public static function handle_log_bulk() {
		self::require_cap();
		check_admin_referer( 'ttseo_log_bulk' );
		$bulk = isset( $_POST['bulk'] ) ? sanitize_key( wp_unslash( $_POST['bulk'] ) ) : '';
		if ( 'clear' === $bulk ) {
			TTSEO_Log::clear();
			self::back( 'log', 'log_cleared' );
		}
		$ids = self::post_ids();
		if ( 'delete' === $bulk ) {
			$n = TTSEO_Log::delete( $ids );
			self::back( 'log', $n ? 'log_deleted' : 'empty', $n );
		}
		if ( 'to_410' === $bulk ) {
			$done = 0;
			foreach ( TTSEO_Log::get_by_ids( $ids ) as $row ) {
				$r = TTSEO_Rules::add_exact( $row->path );
				if ( true === $r || 'duplicate' === $r ) {
					$done++;
				}
			}
			TTSEO_Log::delete( $ids );
			self::back( 'log', $done ? 'log_to_410' : 'empty', $done );
		}
		self::back( 'log', 'empty' );
	}

	/**
	 * Preview of the error page. Accepts unsaved form values via POST (live preview),
	 * which are sanitised exactly like a real save but never stored.
	 */
	public static function handle_preview() {
		self::require_cap();
		check_admin_referer( 'ttseo_preview' );
		$code = 404; // Only the 404 page has a design; 410 is plain text.
		$s    = TTSEO_Util::settings();
		if ( isset( $_POST['ttseo'] ) && is_array( $_POST['ttseo'] ) ) {
			$in    = wp_unslash( $_POST['ttseo'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every key is whitelisted and sanitised in TTSEO_Util::sanitize_settings().
			$clean = TTSEO_Util::sanitize_settings( $in );
			foreach ( TTSEO_Util::page_keys() as $k ) {
				$s[ $k ] = $clean[ $k ];
			}
		}

		// "Open in new tab": keep the (sanitised) unsaved settings for 10 minutes, for this admin only,
		// then send the browser to the clean public URL (/404).
		if ( ! empty( $_POST['open'] ) ) {
			set_transient( 'ttseo_pv_u' . get_current_user_id(), array_intersect_key( $s, array_flip( TTSEO_Util::page_keys() ) ), 10 * MINUTE_IN_SECONDS );
			wp_safe_redirect( home_url( '/404' ) );
			exit;
		}

		TTSEO_Frontend::send_headers( 200 );
		TTSEO_Frontend::render( $code, true, $s );
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* Rendering                                                           */
	/* ------------------------------------------------------------------ */

	public static function render_page() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to access this page.', 'xeraf7-seo-tools' ), '', array( 'response' => 403 ) );
		}
		$tabs = self::tabs();
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'dashboard'; // phpcs:ignore WordPress.Security.NonceVerification -- read-only navigation parameter, no state is changed
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'dashboard';
		}
		$s     = TTSEO_Util::settings();
		$theme = get_user_meta( get_current_user_id(), 'ttseo_theme', true );
		$theme = in_array( $theme, array( 'light', 'dark' ), true ) ? $theme : 'auto';
		?>
		<div class="wrap tt-outer">
		<?php // WordPress moves other plugins' notices after the first h1/h2 inside .wrap: keep that anchor outside our card. ?>
		<h1 class="screen-reader-text"><?php echo esc_html( 'XeraF7 SEO Tools' ); ?></h1>
		<div class="ttw" data-tt-theme="<?php echo esc_attr( $theme ); ?>" data-theme-url="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-theme-nonce="<?php echo esc_attr( wp_create_nonce( 'ttseo_theme' ) ); ?>">
			<header class="tt-head">
				<div class="tt-brand">
					<span class="tt-logo" aria-hidden="true"></span>
					<div>
						<h1>XeraF7 SEO Tools <span class="tt-pill">v<?php echo esc_html( TTSEO_VERSION ); ?></span></h1>
						<p><?php esc_html_e( 'A custom 404 page, plain 410 Gone control and a 404 monitor.', 'xeraf7-seo-tools' ); ?></p>
					</div>
				</div>
				<div class="tt-head-r">
					<button type="button" class="tt-theme" data-theme-toggle aria-label="<?php esc_attr_e( 'Switch between light and dark theme', 'xeraf7-seo-tools' ); ?>" title="<?php esc_attr_e( 'Light / dark', 'xeraf7-seo-tools' ); ?>">
						<svg class="i-sun" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
						<svg class="i-moon" viewBox="0 0 24 24" aria-hidden="true"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>
					</button>
					<a class="tt-by" href="https://xeraf7.com" target="_blank" rel="noopener noreferrer">by XeraF7 &nearr;</a>
				</div>
			</header>

			<nav class="tt-tabs" aria-label="<?php esc_attr_e( 'Sections', 'xeraf7-seo-tools' ); ?>">
				<?php
				$counts = array(
					'rules' => TTSEO_Rules::count(),
					'log'   => TTSEO_Log::stats()['urls'],
				);
				foreach ( $tabs as $key => $label ) :
					?>
					<a href="<?php echo esc_url( self::url( $key ) ); ?>" class="<?php echo $key === $tab ? 'is-active' : ''; ?>"<?php echo $key === $tab ? ' aria-current="page"' : ''; ?>>
						<?php echo wp_kses( self::svg( $key ), self::svg_allowed() ); ?>
						<span><?php echo esc_html( $label ); ?></span>
						<?php if ( ! empty( $counts[ $key ] ) ) : ?><em class="tt-cnt"><?php echo esc_html( number_format_i18n( (int) $counts[ $key ] ) ); ?></em><?php endif; ?>
					</a>
				<?php endforeach; ?>
			</nav>

			<?php
			$code = isset( $_GET['tt'] ) ? sanitize_key( wp_unslash( $_GET['tt'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- read-only navigation parameter, no state is changed
			$n    = isset( $_GET['n'] ) ? absint( $_GET['n'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification -- read-only navigation parameter, no state is changed
			$note = $code ? self::notice_text( $code, $n ) : null;
			if ( $note ) {
				printf( '<div class="tt-notice tt-notice--%s" role="status">%s</div>', esc_attr( $note[0] ), esc_html( $note[1] ) );
			}

			switch ( $tab ) {
				case 'page':
					self::view_page( $s );
					break;
				case 'rules':
					self::view_rules();
					break;
				case 'log':
					self::view_log();
					break;
				case 'security':
					self::view_security();
					break;
				case 'settings':
					self::view_settings( $s );
					break;
				default:
					self::view_dashboard();
			}
			?>
		</div>
		</div>
		<?php
	}

	/* ---- small UI helpers ------------------------------------------- */

	private static function form_open( $action, $extra_class = '', $multipart = false ) {
		printf(
			'<form method="post" action="%s" class="%s"%s>',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr( $extra_class ),
			$multipart ? ' enctype="multipart/form-data"' : ''
		);
		echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
		wp_nonce_field( $action );
	}

	private static function switch_field( $name, $label, $desc, $checked ) {
		?>
		<label class="tt-switch">
			<input type="checkbox" name="ttseo[<?php echo esc_attr( $name ); ?>]" value="1" <?php checked( ! empty( $checked ) ); ?>>
			<span class="tt-switch__ui" aria-hidden="true"></span>
			<span class="tt-switch__txt"><b><?php echo esc_html( $label ); ?></b><small><?php echo esc_html( $desc ); ?></small></span>
		</label>
		<?php
	}

	private static function text_field( $name, $label, $value, $max = 120, $textarea = false ) {
		?>
		<label class="tt-field">
			<span><?php echo esc_html( $label ); ?></span>
			<?php if ( $textarea ) : ?>
				<textarea name="ttseo[<?php echo esc_attr( $name ); ?>]" rows="3" maxlength="<?php echo (int) $max; ?>"><?php echo esc_textarea( $value ); ?></textarea>
			<?php else : ?>
				<input type="text" name="ttseo[<?php echo esc_attr( $name ); ?>]" value="<?php echo esc_attr( $value ); ?>" maxlength="<?php echo (int) $max; ?>">
			<?php endif; ?>
		</label>
		<?php
	}

	private static function list_args( $default_orderby ) {
		// phpcs:disable WordPress.Security.NonceVerification
		return array(
			'page'     => isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1,
			'per_page' => 20,
			'search'   => isset( $_GET['s'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_GET['s'] ) ), 0, 100 ) : '',
			'orderby'  => isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : $default_orderby,
			'order'    => isset( $_GET['order'] ) && 'asc' === $_GET['order'] ? 'asc' : 'desc',
		);
		// phpcs:enable
	}

	private static function sort_link( $tab, $args, $col, $label ) {
		$next = ( $args['orderby'] === $col && 'desc' === $args['order'] ) ? 'asc' : 'desc';
		$url  = self::url( $tab, array( 'orderby' => $col, 'order' => $next, 's' => $args['search'] ) );
		$mark = $args['orderby'] === $col ? ( 'asc' === $args['order'] ? ' ↑' : ' ↓' ) : '';
		return '<a href="' . esc_url( $url ) . '">' . esc_html( $label . $mark ) . '</a>';
	}

	private static function pagination( $tab, $args, $total ) {
		$pages = (int) ceil( $total / $args['per_page'] );
		if ( $pages < 2 ) {
			return;
		}
		$links = paginate_links(
			array(
				'base'      => add_query_arg( 'paged', '%#%', self::url( $tab, array( 's' => $args['search'], 'orderby' => $args['orderby'], 'order' => $args['order'] ) ) ),
				'format'    => '',
				'current'   => $args['page'],
				'total'     => $pages,
				'prev_text' => '&larr;',
				'next_text' => '&rarr;',
			)
		);
		echo '<div class="tt-pages">' . wp_kses_post( $links ) . '</div>';
	}

	private static function search_box( $tab, $value ) {
		?>
		<form method="get" class="tt-search">
			<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>">
			<input type="hidden" name="tab" value="<?php echo esc_attr( $tab ); ?>">
			<input type="search" name="s" value="<?php echo esc_attr( $value ); ?>" placeholder="<?php esc_attr_e( 'Search paths…', 'xeraf7-seo-tools' ); ?>" maxlength="100">
			<button class="tt-btn tt-btn--ghost" type="submit"><?php esc_html_e( 'Search', 'xeraf7-seo-tools' ); ?></button>
		</form>
		<?php
	}

	private static function ago( $mysql_utc ) {
		$ts = strtotime( $mysql_utc . ' UTC' );
		return $ts ? sprintf( /* translators: %s: time span */ __( '%s ago', 'xeraf7-seo-tools' ), human_time_diff( $ts ) ) : '—';
	}

	/* ---- Dashboard --------------------------------------------------- */

	private static function view_dashboard() {
		$log    = TTSEO_Log::stats();
		$series = TTSEO_Log::series( 14 );
		$top    = TTSEO_Log::top( 5 );
		$max    = 1;
		foreach ( $series as $p ) {
			$max = max( $max, $p['c404'], $p['c410'] );
		}
		$stats = array(
			array( __( '404 URLs tracked', 'xeraf7-seo-tools' ), number_format_i18n( $log['urls'] ), 'violet', 'broken' ),
			array( __( '404 hits', 'xeraf7-seo-tools' ), number_format_i18n( $log['hits'] ), 'cyan', 'eye' ),
			array( __( '410 rules', 'xeraf7-seo-tools' ), number_format_i18n( TTSEO_Rules::count() ), 'amber', 'rules' ),
			array( __( '410 responses served', 'xeraf7-seo-tools' ), number_format_i18n( TTSEO_Rules::total_hits() ), 'rose', 'arrow' ),
			array( __( 'Security headers on', 'xeraf7-seo-tools' ), TTSEO_Security::enabled_count() . '/' . count( TTSEO_Security::catalog() ), 'green', 'security' ),
		);
		?>
		<div class="tt-stats">
			<?php foreach ( $stats as $st ) : ?>
				<div class="tt-card tt-stat tt-stat--<?php echo esc_attr( $st[2] ); ?>">
					<span class="tt-chip"><?php echo wp_kses( self::svg( $st[3] ), self::svg_allowed() ); ?></span>
					<div class="tt-stat__txt">
						<small><?php echo esc_html( $st[0] ); ?></small>
						<strong><?php echo esc_html( $st[1] ); ?></strong>
					</div>
				</div>
			<?php endforeach; ?>
		</div>

		<div class="tt-grid tt-grid--2">
			<section class="tt-card">
				<h2><?php esc_html_e( 'Last 14 days', 'xeraf7-seo-tools' ); ?></h2>
				<div class="tt-chart" role="img" aria-label="<?php esc_attr_e( 'Daily 404 and 410 responses', 'xeraf7-seo-tools' ); ?>">
					<?php
					$last = count( $series ) - 1;
					foreach ( $series as $i => $p ) :
						$h404 = $p['c404'] ? max( 4, (int) round( $p['c404'] / $max * 100 ) ) : 0;
						$h410 = $p['c410'] ? max( 4, (int) round( $p['c410'] / $max * 100 ) ) : 0;
						$tip  = sprintf( '%s — 404: %d · 410: %d', $p['day'], $p['c404'], $p['c410'] );
						?>
						<div class="tt-col<?php echo $i === $last ? ' is-today' : ''; ?>" title="<?php echo esc_attr( $tip ); ?>">
							<span class="tt-bar tt-bar--404"<?php echo $p['c404'] ? ' data-v="' . (int) $p['c404'] . '"' : ''; ?> style="height:<?php echo (int) $h404; ?>%"></span>
							<span class="tt-bar tt-bar--410"<?php echo $p['c410'] ? ' data-v="' . (int) $p['c410'] . '"' : ''; ?> style="height:<?php echo (int) $h410; ?>%"></span>
							<em><?php echo esc_html( substr( $p['day'], 8 ) ); ?></em>
						</div>
					<?php endforeach; ?>
				</div>
				<p class="tt-legend"><i class="d404"></i>404 <i class="d410"></i>410</p>
			</section>

			<section class="tt-card">
				<h2><?php esc_html_e( 'Top broken URLs', 'xeraf7-seo-tools' ); ?></h2>
				<?php if ( ! $top ) : ?>
					<p class="tt-empty"><?php esc_html_e( 'No 404s recorded yet. That is a good sign.', 'xeraf7-seo-tools' ); ?></p>
				<?php else : ?>
					<ul class="tt-toplist">
						<?php foreach ( $top as $r ) : ?>
							<li><code><?php echo esc_html( $r->path ); ?></code><span><?php echo esc_html( number_format_i18n( (int) $r->hits ) ); ?></span></li>
						<?php endforeach; ?>
					</ul>
					<a class="tt-link" href="<?php echo esc_url( self::url( 'log' ) ); ?>"><?php esc_html_e( 'Open 404 Monitor →', 'xeraf7-seo-tools' ); ?></a>
				<?php endif; ?>
			</section>
		</div>

		<div class="tt-grid tt-grid--2">
			<section class="tt-card">
				<h2><?php esc_html_e( 'When to use which status', 'xeraf7-seo-tools' ); ?></h2>
				<ul class="tt-tips">
					<li><b>404</b> <?php esc_html_e( 'Not found. Use for mistyped or unknown URLs. Google keeps re-checking for a while.', 'xeraf7-seo-tools' ); ?></li>
					<li><b>410</b> <?php esc_html_e( 'Gone for good. Use for content you deleted on purpose. Sent as a tiny plain-text response that costs almost no bandwidth, and tells search engines the page is permanently gone.', 'xeraf7-seo-tools' ); ?></li>
					<li><b>301</b> <?php esc_html_e( 'Moved. If a close replacement exists, redirect instead of 410.', 'xeraf7-seo-tools' ); ?></li>
				</ul>
			</section>
			<section class="tt-card tt-security">
				<h2><?php esc_html_e( 'Security posture', 'xeraf7-seo-tools' ); ?></h2>
				<ul class="tt-checks">
					<li><?php esc_html_e( 'Admin-only access, nonce on every action', 'xeraf7-seo-tools' ); ?></li>
					<li><?php esc_html_e( 'Prepared SQL, strict input whitelists', 'xeraf7-seo-tools' ); ?></li>
					<li><?php esc_html_e( 'ReDoS-guarded regex rules', 'xeraf7-seo-tools' ); ?></li>
					<li><?php esc_html_e( 'Validated CSV upload, formula-safe export', 'xeraf7-seo-tools' ); ?></li>
					<li><?php esc_html_e( 'No IPs or user agents stored', 'xeraf7-seo-tools' ); ?></li>
					<li><?php esc_html_e( 'Log size cap against flood attacks', 'xeraf7-seo-tools' ); ?></li>
					<li><?php esc_html_e( 'Strict CSP on error pages, zero external calls', 'xeraf7-seo-tools' ); ?></li>
				</ul>
			</section>
		</div>
		<?php
	}

	/* ---- Error pages -------------------------------------------------- */

	private static function view_page( $s ) {
		// Opening this tab starts from the saved settings: forget any older unsaved preview.
		delete_transient( 'ttseo_pv_u' . get_current_user_id() );
		$pages = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'numberposts'    => 200,
				'orderby'        => 'title',
				'order'          => 'ASC',
				'no_found_rows'  => true,
			)
		);
		$preview = wp_nonce_url( admin_url( 'admin-post.php?action=ttseo_preview&code=404' ), 'ttseo_preview' );
		?>
		<div class="tt-split">
			<?php self::form_open( 'ttseo_save_settings', 'tt-card tt-form tt-live' ); ?>
				<input type="hidden" name="section" value="page">
				<h2><?php esc_html_e( 'Custom 404 page', 'xeraf7-seo-tools' ); ?></h2>
				<?php self::switch_field( 'custom_404', __( 'Use the custom 404 page', 'xeraf7-seo-tools' ), __( 'Replaces the theme 404 with the page on the right. Status stays a real 404.', 'xeraf7-seo-tools' ), $s['custom_404'] ); ?>

				<div class="tt-two">
					<?php self::text_field( 'label_404', __( '404 label', 'xeraf7-seo-tools' ), $s['label_404'], 60 ); ?>
					<?php self::text_field( 'title_404', __( '404 headline', 'xeraf7-seo-tools' ), $s['title_404'] ); ?>
				</div>
				<?php self::text_field( 'msg_404', __( '404 message', 'xeraf7-seo-tools' ), $s['msg_404'], 500, true ); ?>

				<h3><?php esc_html_e( 'Helpful links', 'xeraf7-seo-tools' ); ?></h3>
				<?php self::text_field( 'links_heading', __( 'Links heading', 'xeraf7-seo-tools' ), $s['links_heading'] ); ?>

				<div class="tt-field">
					<span><?php esc_html_e( 'Popular pages (pick up to 8)', 'xeraf7-seo-tools' ); ?></span>
					<div class="tt-checklist" data-max="8">
						<?php foreach ( $pages as $p ) : ?>
							<label><input type="checkbox" name="ttseo[featured][]" value="<?php echo (int) $p->ID; ?>" <?php checked( in_array( $p->ID, (array) $s['featured'], true ) ); ?>><span><?php echo esc_html( get_the_title( $p ) ); ?></span></label>
						<?php endforeach; ?>
						<?php if ( ! $pages ) : ?><em><?php esc_html_e( 'No published pages yet.', 'xeraf7-seo-tools' ); ?></em><?php endif; ?>
					</div>
				</div>

				<?php self::switch_field( 'show_home', __( 'Add homepage link', 'xeraf7-seo-tools' ), __( 'Links the site name in the footer of the page to your front page.', 'xeraf7-seo-tools' ), $s['show_home'] ); ?>
				<?php self::switch_field( 'show_recent', __( 'Add recent posts', 'xeraf7-seo-tools' ), __( 'Fills the list with your newest posts.', 'xeraf7-seo-tools' ), $s['show_recent'] ); ?>
				<label class="tt-field tt-field--sm"><span><?php esc_html_e( 'How many recent posts (0–8)', 'xeraf7-seo-tools' ); ?></span>
					<input type="number" name="ttseo[recent_count]" min="0" max="8" value="<?php echo (int) $s['recent_count']; ?>"></label>
				<?php self::switch_field( 'show_search', __( 'Search box', 'xeraf7-seo-tools' ), __( 'Lets visitors search instead of leaving.', 'xeraf7-seo-tools' ), $s['show_search'] ); ?>
				<?php self::switch_field( 'show_suggest', __( '"Did you mean" suggestions', 'xeraf7-seo-tools' ), __( 'Matches words from the broken URL against your content.', 'xeraf7-seo-tools' ), $s['show_suggest'] ); ?>

				<?php self::switch_field( 'accent_auto', __( 'Use my theme colour', 'xeraf7-seo-tools' ), __( 'Picks the accent colour from your active theme automatically.', 'xeraf7-seo-tools' ), $s['accent_auto'] ); ?>
				<label class="tt-field tt-field--sm" data-accent-custom><span><?php esc_html_e( 'Custom accent colour', 'xeraf7-seo-tools' ); ?></span>
					<input type="color" name="ttseo[accent]" value="<?php echo esc_attr( $s['accent'] ); ?>"></label>

				<button class="tt-btn" type="submit"><?php esc_html_e( 'Save changes', 'xeraf7-seo-tools' ); ?></button>
			</form>

			<aside class="tt-card tt-preview" data-url="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'ttseo_preview' ) ); ?>">
				<div class="tt-preview__bar">
					<span class="tt-dots"><i></i><i></i><i></i></span>
					<span class="tt-pill">404</span>
					<button type="button" class="tt-btn tt-btn--ghost tt-btn--mini2" data-open><?php esc_html_e( 'Open in new tab ↗', 'xeraf7-seo-tools' ); ?></button>
				</div>
				<iframe class="tt-frame" name="ttseo-frame" src="<?php echo esc_url( $preview ); ?>" title="<?php esc_attr_e( 'Live preview', 'xeraf7-seo-tools' ); ?>" sandbox="allow-same-origin" loading="lazy"></iframe>
				<p class="tt-hint"><?php esc_html_e( 'Updates live as you change the form (nothing is saved until you press Save).', 'xeraf7-seo-tools' ); ?></p>
			</aside>
		</div>
		<?php
	}

	/* ---- 410 Manager -------------------------------------------------- */

	private static function view_rules() {
		$args = self::list_args( 'created' );
		$res  = TTSEO_Rules::query( $args );
		?>
		<div class="tt-grid tt-grid--2">
			<section class="tt-card">
				<h2><?php esc_html_e( 'Add 410 Gone', 'xeraf7-seo-tools' ); ?></h2>
				<?php self::form_open( 'ttseo_add_rules', 'tt-form' ); ?>
					<div class="tt-seg tt-seg--mode">
						<label><input type="radio" name="type" value="exact" checked><span><?php esc_html_e( 'URLs', 'xeraf7-seo-tools' ); ?></span></label>
						<label><input type="radio" name="type" value="regex"><span><?php esc_html_e( 'Regex pattern', 'xeraf7-seo-tools' ); ?></span></label>
					</div>
					<div data-mode="exact">
						<label class="tt-field"><span><?php esc_html_e( 'One URL or path per line (max 200)', 'xeraf7-seo-tools' ); ?></span>
							<textarea name="urls" rows="5" placeholder="/old-post/&#10;https://example.com/another-old-page/"></textarea></label>
					</div>
					<div data-mode="regex" hidden>
						<label class="tt-field"><span><?php esc_html_e( 'Pattern matched against the path', 'xeraf7-seo-tools' ); ?></span>
							<input type="text" name="pattern" maxlength="200" placeholder="^/old-section/.*"></label>
						<label class="tt-check"><input type="checkbox" name="ci" value="1" checked> <?php esc_html_e( 'Case-insensitive', 'xeraf7-seo-tools' ); ?></label>
						<p class="tt-hint"><?php esc_html_e( 'Patterns with nested repeats such as (a+)+ are rejected to protect your server.', 'xeraf7-seo-tools' ); ?></p>
					</div>
					<button class="tt-btn" type="submit"><?php esc_html_e( 'Set to 410', 'xeraf7-seo-tools' ); ?></button>
				</form>
			</section>

			<section class="tt-card">
				<h2><?php esc_html_e( 'Bulk CSV', 'xeraf7-seo-tools' ); ?></h2>
				<?php self::form_open( 'ttseo_import_csv', 'tt-form', true ); ?>
					<label class="tt-drop">
						<input type="file" name="csv" accept=".csv,.txt,text/csv,text/plain" required>
						<b><?php esc_html_e( 'Choose a CSV file', 'xeraf7-seo-tools' ); ?></b>
						<small><?php esc_html_e( '.csv or .txt · max 1 MB · 5,000 rows · first column or a "url" column', 'xeraf7-seo-tools' ); ?></small>
					</label>
					<label class="tt-check"><input type="checkbox" name="has_header" value="1" checked> <?php esc_html_e( 'This CSV has column headers', 'xeraf7-seo-tools' ); ?></label>
					<div class="tt-actions">
						<button class="tt-btn" type="submit"><?php esc_html_e( 'Upload & import', 'xeraf7-seo-tools' ); ?></button>
					</div>
				</form>
				<?php self::form_open( 'ttseo_export_csv', 'tt-inline' ); ?>
					<button class="tt-btn tt-btn--ghost" type="submit"><?php esc_html_e( 'Export all rules', 'xeraf7-seo-tools' ); ?></button>
				</form>
			</section>
		</div>

		<section class="tt-card">
			<div class="tt-toolbar">
				<h2><?php echo esc_html( sprintf( /* translators: %s: number */ __( 'Active rules (%s)', 'xeraf7-seo-tools' ), number_format_i18n( $res['total'] ) ) ); ?></h2>
				<?php self::search_box( 'rules', $args['search'] ); ?>
			</div>

			<form id="ttseo-rule-one" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ttseo_rules_bulk">
				<input type="hidden" name="bulk" value="delete">
				<?php wp_nonce_field( 'ttseo_rules_bulk' ); ?>
			</form>

			<?php self::form_open( 'ttseo_rules_bulk' ); ?>
				<table class="tt-table">
					<thead><tr>
						<th class="tt-cb"><input type="checkbox" data-all aria-label="<?php esc_attr_e( 'Select all', 'xeraf7-seo-tools' ); ?>"></th>
						<th><?php echo wp_kses_post( self::sort_link( 'rules', $args, 'path', __( 'URL / pattern', 'xeraf7-seo-tools' ) ) ); ?></th>
						<th><?php echo wp_kses_post( self::sort_link( 'rules', $args, 'type', __( 'Type', 'xeraf7-seo-tools' ) ) ); ?></th>
						<th><?php echo wp_kses_post( self::sort_link( 'rules', $args, 'hits', __( 'Hits', 'xeraf7-seo-tools' ) ) ); ?></th>
						<th><?php echo wp_kses_post( self::sort_link( 'rules', $args, 'created', __( 'Added', 'xeraf7-seo-tools' ) ) ); ?></th>
						<th></th>
					</tr></thead>
					<tbody>
					<?php foreach ( $res['rows'] as $r ) : ?>
						<tr>
							<td class="tt-cb"><input type="checkbox" name="ids[]" value="<?php echo (int) $r->id; ?>"></td>
							<td><code><?php echo esc_html( $r->path ); ?></code></td>
							<td><span class="tt-badge tt-badge--<?php echo 'regex' === $r->match_type ? 'cyan' : 'violet'; ?>"><?php echo esc_html( $r->match_type ); ?></span></td>
							<td><?php echo esc_html( number_format_i18n( (int) $r->hits ) ); ?></td>
							<td><?php echo esc_html( self::ago( $r->created ) ); ?></td>
							<td class="tt-row-actions">
								<?php if ( 'exact' === $r->match_type ) : ?>
									<a href="<?php echo esc_url( home_url( $r->path . '/' ) ); ?>" target="_blank" rel="noopener noreferrer" title="<?php esc_attr_e( 'Open', 'xeraf7-seo-tools' ); ?>">&nearr;</a>
								<?php endif; ?>
								<button type="submit" form="ttseo-rule-one" name="ids[]" value="<?php echo (int) $r->id; ?>" class="tt-x" data-confirm="<?php esc_attr_e( 'Remove this rule?', 'xeraf7-seo-tools' ); ?>" aria-label="<?php esc_attr_e( 'Remove', 'xeraf7-seo-tools' ); ?>">&times;</button>
							</td>
						</tr>
					<?php endforeach; ?>
					<?php if ( ! $res['rows'] ) : ?>
						<tr><td colspan="6" class="tt-empty"><?php esc_html_e( 'No rules yet.', 'xeraf7-seo-tools' ); ?></td></tr>
					<?php endif; ?>
					</tbody>
				</table>
				<div class="tt-bulk">
					<select name="bulk">
						<option value="delete"><?php esc_html_e( 'Delete selected', 'xeraf7-seo-tools' ); ?></option>
						<option value="delete_all"><?php esc_html_e( 'Delete ALL rules', 'xeraf7-seo-tools' ); ?></option>
					</select>
					<button class="tt-btn tt-btn--danger" type="submit" data-confirm="<?php esc_attr_e( 'Apply this bulk action? This cannot be undone.', 'xeraf7-seo-tools' ); ?>"><?php esc_html_e( 'Apply', 'xeraf7-seo-tools' ); ?></button>
				</div>
			</form>
			<?php self::pagination( 'rules', $args, $res['total'] ); ?>
		</section>
		<?php
	}

	/* ---- 404 Monitor -------------------------------------------------- */

	private static function view_log() {
		$s    = TTSEO_Util::settings();
		$args = self::list_args( 'hits' );
		$res  = TTSEO_Log::query( $args );
		?>
		<section class="tt-card">
			<div class="tt-toolbar">
				<h2><?php echo esc_html( sprintf( /* translators: %s: number */ __( 'Broken URLs (%s)', 'xeraf7-seo-tools' ), number_format_i18n( $res['total'] ) ) ); ?></h2>
				<?php self::search_box( 'log', $args['search'] ); ?>
			</div>
			<?php if ( empty( $s['log_enabled'] ) ) : ?>
				<div class="tt-notice tt-notice--warn"><?php esc_html_e( 'Logging is turned off in Settings.', 'xeraf7-seo-tools' ); ?></div>
			<?php endif; ?>

			<form id="ttseo-log-one" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ttseo_log_bulk">
				<input type="hidden" name="bulk" value="to_410">
				<?php wp_nonce_field( 'ttseo_log_bulk' ); ?>
			</form>

			<?php self::form_open( 'ttseo_log_bulk' ); ?>
				<table class="tt-table">
					<thead><tr>
						<th class="tt-cb"><input type="checkbox" data-all aria-label="<?php esc_attr_e( 'Select all', 'xeraf7-seo-tools' ); ?>"></th>
						<th><?php echo wp_kses_post( self::sort_link( 'log', $args, 'path', __( 'Path', 'xeraf7-seo-tools' ) ) ); ?></th>
						<th><?php echo wp_kses_post( self::sort_link( 'log', $args, 'hits', __( 'Hits', 'xeraf7-seo-tools' ) ) ); ?></th>
						<th><?php esc_html_e( 'Referrer', 'xeraf7-seo-tools' ); ?></th>
						<th><?php echo wp_kses_post( self::sort_link( 'log', $args, 'last_seen', __( 'Last seen', 'xeraf7-seo-tools' ) ) ); ?></th>
						<th></th>
					</tr></thead>
					<tbody>
					<?php foreach ( $res['rows'] as $r ) : ?>
						<tr>
							<td class="tt-cb"><input type="checkbox" name="ids[]" value="<?php echo (int) $r->id; ?>"></td>
							<td><code><?php echo esc_html( $r->path ); ?></code></td>
							<td><span class="tt-badge tt-badge--rose"><?php echo esc_html( number_format_i18n( (int) $r->hits ) ); ?></span></td>
							<td><?php if ( $r->referrer_host ) : echo esc_html( $r->referrer_host ); else : ?><span class="tt-mut">—</span><?php endif; ?></td>
							<td><?php echo esc_html( self::ago( $r->last_seen ) ); ?></td>
							<td class="tt-row-actions">
								<button type="submit" form="ttseo-log-one" name="ids[]" value="<?php echo (int) $r->id; ?>" class="tt-btn tt-btn--mini" data-confirm="<?php esc_attr_e( 'Serve 410 Gone for this URL?', 'xeraf7-seo-tools' ); ?>"><?php esc_html_e( 'Make 410', 'xeraf7-seo-tools' ); ?></button>
							</td>
						</tr>
					<?php endforeach; ?>
					<?php if ( ! $res['rows'] ) : ?>
						<tr><td colspan="6" class="tt-empty"><?php esc_html_e( 'Nothing logged. Broken URLs appear here as visitors and bots hit them.', 'xeraf7-seo-tools' ); ?></td></tr>
					<?php endif; ?>
					</tbody>
				</table>
				<div class="tt-bulk">
					<select name="bulk">
						<option value="to_410"><?php esc_html_e( 'Make selected 410', 'xeraf7-seo-tools' ); ?></option>
						<option value="delete"><?php esc_html_e( 'Delete selected', 'xeraf7-seo-tools' ); ?></option>
						<option value="clear"><?php esc_html_e( 'Clear the whole log', 'xeraf7-seo-tools' ); ?></option>
					</select>
					<button class="tt-btn tt-btn--danger" type="submit" data-confirm="<?php esc_attr_e( 'Apply this bulk action?', 'xeraf7-seo-tools' ); ?>"><?php esc_html_e( 'Apply', 'xeraf7-seo-tools' ); ?></button>
				</div>
			</form>
			<?php self::pagination( 'log', $args, $res['total'] ); ?>
		</section>
		<?php
	}

	/* ---- Security Headers --------------------------------------------- */

	private static function view_security() {
		$opts    = TTSEO_Security::options();
		$catalog = TTSEO_Security::catalog();
		$total   = count( $catalog );
		$on      = (int) array_sum( $opts );
		$check   = 'https://securityheaders.com/?followRedirects=on&q=' . rawurlencode( home_url() );
		?>
		<?php self::form_open( 'ttseo_save_security', 'tt-card tt-form' ); ?>
			<div class="tt-toolbar">
				<div>
					<h2><?php esc_html_e( 'HTTP security headers', 'xeraf7-seo-tools' ); ?></h2>
					<p class="tt-mut"><?php esc_html_e( 'Response headers that protect visitors from clickjacking, MIME sniffing, downgrade and injection attacks.', 'xeraf7-seo-tools' ); ?></p>
				</div>
				<div class="tt-counter" aria-live="polite"><b data-count><?php echo (int) $on; ?></b>/<?php echo (int) $total; ?> <?php esc_html_e( 'active', 'xeraf7-seo-tools' ); ?></div>
			</div>

			<div class="tt-hlist">
			<?php foreach ( $catalog as $key => $def ) :
				$name = $def[0] . ( '' !== $def[1] ? ' (' . $def[1] . ')' : '' );
				?>
				<div class="tt-hrow<?php echo $def[4] ? ' is-adv' : ''; ?>">
					<label class="tt-toggle">
						<input type="checkbox" name="sec[<?php echo esc_attr( $key ); ?>]" value="1" data-sec <?php checked( ! empty( $opts[ $key ] ) ); ?>>
						<span class="tt-switch__ui" aria-hidden="true"></span>
						<span class="screen-reader-text"><?php echo esc_html( $name ); ?></span>
					</label>
					<div class="tt-hname">
						<code><?php echo esc_html( $name ); ?></code>
						<?php if ( $def[4] ) : ?><span class="tt-badge tt-badge--amber"><?php esc_html_e( 'Advanced', 'xeraf7-seo-tools' ); ?></span><?php endif; ?>
					</div>
					<p class="tt-hdesc"><?php echo esc_html( $def[2] ); ?></p>
					<code class="tt-hval"><?php echo esc_html( $def[3] ); ?></code>
				</div>
			<?php endforeach; ?>
			</div>

			<div class="tt-notice tt-notice--warn">
				<?php esc_html_e( 'Headers apply to the public site, not wp-admin. Test your site after enabling CSP Strict or HSTS preload.', 'xeraf7-seo-tools' ); ?>
			</div>

			<div class="tt-actions">
				<button class="tt-btn" type="submit"><?php esc_html_e( 'Save security headers', 'xeraf7-seo-tools' ); ?></button>
				<a class="tt-btn tt-btn--ghost" href="<?php echo esc_url( $check ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Check grade on securityheaders.com ↗', 'xeraf7-seo-tools' ); ?></a>
			</div>
		</form>
		<?php
	}

	/* ---- Settings ----------------------------------------------------- */

	private static function view_settings( $s ) {
		?>
		<div class="tt-grid tt-grid--2">
			<?php self::form_open( 'ttseo_save_settings', 'tt-card tt-form' ); ?>
				<input type="hidden" name="section" value="settings">
				<h2><?php esc_html_e( 'Behaviour', 'xeraf7-seo-tools' ); ?></h2>
				<?php self::switch_field( 'log_enabled', __( 'Record 404 URLs', 'xeraf7-seo-tools' ), __( 'Stores the path, hit count and referrer hostname only.', 'xeraf7-seo-tools' ), $s['log_enabled'] ); ?>
				<label class="tt-field tt-field--sm"><span><?php esc_html_e( 'Keep log for (days)', 'xeraf7-seo-tools' ); ?></span>
					<input type="number" name="ttseo[log_retention]" min="1" max="365" value="<?php echo (int) $s['log_retention']; ?>"></label>
				<?php self::switch_field( 'auto_410_trash', __( 'Auto-410 deleted content', 'xeraf7-seo-tools' ), __( 'When a published post, page, category or tag is trashed or deleted, its URL is set to 410 automatically.', 'xeraf7-seo-tools' ), $s['auto_410_trash'] ); ?>
				<?php self::switch_field( 'noindex_header', __( 'Send X-Robots-Tag: noindex on the 404 page', 'xeraf7-seo-tools' ), __( 'Extra signal on 404 responses. 410 responses always send noindex, follow.', 'xeraf7-seo-tools' ), $s['noindex_header'] ); ?>
				<?php self::switch_field( 'wipe_on_delete', __( 'Remove all data on uninstall', 'xeraf7-seo-tools' ), __( 'Deletes rules, log and settings when the plugin is deleted.', 'xeraf7-seo-tools' ), $s['wipe_on_delete'] ); ?>
				<button class="tt-btn" type="submit"><?php esc_html_e( 'Save changes', 'xeraf7-seo-tools' ); ?></button>
			</form>

			<section class="tt-card">
				<h2><?php esc_html_e( 'Privacy & security', 'xeraf7-seo-tools' ); ?></h2>
				<ul class="tt-checks">
					<li><?php esc_html_e( 'No IP addresses, cookies or user agents are stored.', 'xeraf7-seo-tools' ); ?></li>
					<li><?php esc_html_e( 'Query strings are dropped before logging.', 'xeraf7-seo-tools' ); ?></li>
					<li><?php esc_html_e( 'The log holds at most 5,000 URLs, so bots cannot fill your database.', 'xeraf7-seo-tools' ); ?></li>
					<li><?php esc_html_e( 'System paths (wp-admin, wp-login, wp-json, the homepage) can never be set to 410.', 'xeraf7-seo-tools' ); ?></li>
					<li><?php esc_html_e( 'Error pages load no external scripts, fonts or trackers.', 'xeraf7-seo-tools' ); ?></li>
				</ul>
				<p class="tt-hint"><?php esc_html_e( 'Tip: if you use full-page caching, purge it after adding 410 rules.', 'xeraf7-seo-tools' ); ?></p>
			</section>
		</div>
		<?php
	}
}
