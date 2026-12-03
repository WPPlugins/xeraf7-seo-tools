<?php
/**
 * Shared helpers: settings, path normalisation, regex safety, CSV safety.
 *
 * @package XeraF7SEOTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class TTSEO_Util {

	const OPTION = 'ttseo_settings';

	/** @var array|null */
	private static $settings = null;

	public static function defaults() {
		return array(
			'custom_404'     => 1,
			'label_404'      => 'PAGE NOT FOUND',
			'title_404'      => "This page doesn't exist.",
			'msg_404'        => 'The link may be broken or the page may have moved. Pick one of the pages below or search the site.',
			'links_heading'  => 'Choose where to go next',
			'featured'       => array(),
			'show_home'      => 0,
			'show_recent'    => 0,
			'recent_count'   => 3,
			'show_search'    => 0,
			'show_suggest'   => 0,
			'accent_auto'    => 1,
			'accent'         => '#7c5cff',
			'log_enabled'    => 1,
			'log_retention'  => 30,
			'auto_410_trash' => 0,
			'noindex_header' => 1,
			'wipe_on_delete' => 0,
		);
	}

	/** Settings that shape the error pages (used by the live preview). */
	public static function page_keys() {
		return array( 'accent_auto', 'accent', 'label_404', 'title_404', 'msg_404', 'links_heading', 'featured', 'show_home', 'show_recent', 'recent_count', 'show_search', 'show_suggest' );
	}

	public static function settings() {
		if ( null === self::$settings ) {
			$saved = get_option( self::OPTION, array() );
			if ( ! is_array( $saved ) ) {
				$saved = array();
			}
			self::$settings = array_merge( self::defaults(), $saved );
		}
		return self::$settings;
	}

	public static function reset_cache() {
		self::$settings = null;
	}

	/**
	 * Whitelist-based sanitiser. Unknown keys are dropped.
	 */
	public static function sanitize_settings( $in ) {
		$d   = self::defaults();
		$in  = is_array( $in ) ? $in : array();
		$out = array();

		foreach ( array( 'custom_404', 'accent_auto', 'show_home', 'show_recent', 'show_search', 'show_suggest', 'log_enabled', 'auto_410_trash', 'noindex_header', 'wipe_on_delete' ) as $k ) {
			$out[ $k ] = empty( $in[ $k ] ) ? 0 : 1;
		}

		foreach ( array( 'label_404', 'title_404', 'links_heading' ) as $k ) {
			$v         = isset( $in[ $k ] ) ? sanitize_text_field( $in[ $k ] ) : $d[ $k ];
			$out[ $k ] = '' === $v ? $d[ $k ] : mb_substr( $v, 0, 120 );
		}

		foreach ( array( 'msg_404' ) as $k ) {
			$v         = isset( $in[ $k ] ) ? sanitize_textarea_field( $in[ $k ] ) : $d[ $k ];
			$out[ $k ] = '' === $v ? $d[ $k ] : mb_substr( $v, 0, 500 );
		}

		$out['recent_count'] = isset( $in['recent_count'] ) ? max( 0, min( 8, absint( $in['recent_count'] ) ) ) : $d['recent_count'];
		$out['log_retention'] = isset( $in['log_retention'] ) ? max( 1, min( 365, absint( $in['log_retention'] ) ) ) : $d['log_retention'];

		$accent        = isset( $in['accent'] ) ? sanitize_hex_color( $in['accent'] ) : '';
		$out['accent'] = $accent ? $accent : $d['accent'];

		$featured = array();
		if ( isset( $in['featured'] ) && is_array( $in['featured'] ) ) {
			foreach ( $in['featured'] as $id ) {
				$id = absint( $id );
				if ( $id && 'publish' === get_post_status( $id ) && is_post_type_viewable( get_post_type( $id ) ) ) {
					$featured[] = $id;
				}
			}
		}
		$out['featured'] = array_slice( array_values( array_unique( $featured ) ), 0, 8 );

		return $out;
	}

	/**
	 * Turn a URL or path into a canonical, lowercase, slash-trimmed path.
	 * Returns '' when the input is invalid, off-site, or unsafe.
	 */
	public static function normalize_path( $raw ) {
		$raw = trim( (string) $raw );
		if ( '' === $raw || strlen( $raw ) > 2000 ) {
			return '';
		}

		if ( preg_match( '#^https?://#i', $raw ) ) {
			$parts     = wp_parse_url( $raw );
			$home_host = wp_parse_url( home_url(), PHP_URL_HOST );
			if ( empty( $parts['host'] ) || empty( $home_host ) || strtolower( $parts['host'] ) !== strtolower( $home_host ) ) {
				return '';
			}
			$raw = isset( $parts['path'] ) ? $parts['path'] : '/';
		} elseif ( preg_match( '#^[a-z][a-z0-9+.\-]*:#i', $raw ) || 0 === strpos( $raw, '//' ) ) {
			// javascript:, data:, mailto:, protocol-relative etc.
			return '';
		}

		$parts = preg_split( '/[?#]/', $raw, 2 );
		$path  = rawurldecode( $parts[0] );

		if ( preg_match( '/[\x00-\x1F\x7F\\\\]/', $path ) || ! preg_match( '//u', $path ) ) {
			return '';
		}

		$path = '/' . ltrim( $path, '/' );
		$path = preg_replace( '#/{2,}#', '/', $path );

		$base = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		if ( '' !== $base && 0 === stripos( $path, $base . '/' ) ) {
			$path = substr( $path, strlen( $base ) );
		} elseif ( '' !== $base && 0 === strcasecmp( $path, $base ) ) {
			$path = '/';
		}

		$path = '/' . trim( $path, '/' );
		$path = strtolower( $path );

		if ( strlen( $path ) > 255 ) {
			return '';
		}
		return $path;
	}

	/** Paths that must never be blocked (prevents locking yourself out). */
	public static function is_protected_path( $path ) {
		if ( '/' === $path ) {
			return true;
		}
		foreach ( array( '/wp-admin', '/wp-login.php', '/wp-json', '/wp-cron.php', '/xmlrpc.php' ) as $p ) {
			if ( 0 === strpos( $path, $p ) ) {
				return true;
			}
		}
		return false;
	}

	public static function path_hash( $path ) {
		return md5( $path );
	}

	public static function current_path() {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		return self::normalize_path( $uri );
	}


	/* ------------------------------------------------------------------ */
	/* Theme accent colour                                                */
	/* ------------------------------------------------------------------ */

	/** Accent used on the error pages: the theme colour unless a custom one is chosen. */
	public static function accent( $s = null ) {
		$s = is_array( $s ) ? $s : self::settings();
		if ( ! empty( $s['accent_auto'] ) ) {
			$t = self::theme_accent();
			if ( $t ) {
				return $t;
			}
		}
		$c = isset( $s['accent'] ) ? sanitize_hex_color( $s['accent'] ) : '';
		return $c ? $c : '#7c5cff';
	}

	/** Cached (1 hour, one key per theme) so 404 hits stay cheap. */
	public static function theme_accent() {
		$key = 'ttseo_theme_accent_' . md5( get_stylesheet() );
		$c   = get_transient( $key );
		if ( is_string( $c ) && '' !== $c ) {
			return '-' === $c ? '' : $c;
		}
		$found = self::detect_theme_accent();
		set_transient( $key, $found ? $found : '-', HOUR_IN_SECONDS );
		return $found;
	}

	public static function clear_theme_accent() {
		delete_transient( 'ttseo_theme_accent_' . md5( get_stylesheet() ) );
	}

	private static function detect_theme_accent() {
		$palette = array();

		// Kadence stores its global palette as JSON in an option.
		$k = get_option( 'kadence_global_palette' );
		if ( is_string( $k ) ) {
			$k = json_decode( $k, true );
		}
		if ( is_array( $k ) ) {
			$active = ( isset( $k['active'] ) && is_string( $k['active'] ) && isset( $k[ $k['active'] ]['palette'] ) ) ? $k['active'] : 'palette';
			$list   = isset( $k[ $active ] ) ? $k[ $active ] : ( isset( $k['palette'] ) ? $k['palette'] : array() );
			if ( isset( $list['palette'] ) ) {
				$list = $list['palette'];
			}
			if ( is_array( $list ) ) {
				$palette = array_merge( $palette, $list );
			}
		}

		// Standard WordPress: theme.json / add_theme_support( 'editor-color-palette' ).
		if ( function_exists( 'wp_get_global_settings' ) ) {
			$g = wp_get_global_settings( array( 'color', 'palette' ) );
			foreach ( array( 'theme', 'custom' ) as $origin ) {
				if ( is_array( $g ) && ! empty( $g[ $origin ] ) && is_array( $g[ $origin ] ) ) {
					$palette = array_merge( $palette, $g[ $origin ] );
				}
			}
		}
		if ( ! $palette ) {
			$sup = get_theme_support( 'editor-color-palette' );
			if ( is_array( $sup ) && ! empty( $sup[0] ) && is_array( $sup[0] ) ) {
				$palette = $sup[0];
			}
		}

		$colours = array();
		foreach ( $palette as $item ) {
			if ( ! is_array( $item ) || empty( $item['color'] ) || ! is_string( $item['color'] ) ) {
				continue;
			}
			$hex = sanitize_hex_color( trim( $item['color'] ) );
			if ( $hex ) {
				$colours[] = array( 'slug' => isset( $item['slug'] ) ? (string) $item['slug'] : '', 'hex' => $hex );
			}
		}

		// 1) A clearly named brand colour.
		foreach ( $colours as $c ) {
			if ( preg_match( '/(^|[-_])(primary|accent|brand)([-_]|$)|palette-?1$|^theme-?1$|^color-?1$/i', $c['slug'] ) ) {
				return strtolower( $c['hex'] );
			}
		}
		// 2) First reasonably saturated, mid-tone colour.
		foreach ( $colours as $c ) {
			list( $sat, $light ) = self::hex_sat_light( $c['hex'] );
			if ( $sat >= 0.3 && $light >= 0.25 && $light <= 0.75 ) {
				return strtolower( $c['hex'] );
			}
		}
		// 3) Theme link colour from global styles.
		if ( function_exists( 'wp_get_global_styles' ) ) {
			$link = wp_get_global_styles( array( 'elements', 'link', 'color', 'text' ) );
			if ( is_string( $link ) ) {
				$hex = sanitize_hex_color( $link );
				if ( $hex ) {
					return strtolower( $hex );
				}
			}
		}
		return '';
	}

	/** @return array [ saturation 0-1, lightness 0-1 ] */
	private static function hex_sat_light( $hex ) {
		$hex = ltrim( $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		$r = hexdec( substr( $hex, 0, 2 ) ) / 255;
		$g = hexdec( substr( $hex, 2, 2 ) ) / 255;
		$b = hexdec( substr( $hex, 4, 2 ) ) / 255;
		$max = max( $r, $g, $b );
		$min = min( $r, $g, $b );
		$l   = ( $max + $min ) / 2;
		$d   = $max - $min;
		$sat = 0 === (int) round( $d * 1000 ) ? 0 : $d / ( 1 - abs( 2 * $l - 1 ) );
		return array( $sat, $l );
	}

	/* ------------------------------------------------------------------ */
	/* Regex safety                                                       */
	/* ------------------------------------------------------------------ */

	private static function wrap_regex( $pattern, $ci ) {
		$pattern = preg_replace( '/(?<!\\\\)#/', '\\#', $pattern );
		return '#' . $pattern . '#' . ( $ci ? 'i' : '' );
	}

	/**
	 * Returns true when valid, or an error code string.
	 */
	public static function validate_regex( $pattern ) {
		$pattern = (string) $pattern;
		if ( '' === $pattern || strlen( $pattern ) > 200 ) {
			return 'regex_len';
		}
		if ( preg_match( '/[\x00-\x1F\x7F]/', $pattern ) ) {
			return 'regex_bad';
		}
		// Heuristic guard against catastrophic backtracking, e.g. (a+)+ or (.*)*.
		if ( preg_match( '/\((?:[^()\\\\]|\\\\.)*[*+](?:[^()\\\\]|\\\\.)*\)\s*(?:[*+]|\{\d*,\d*\})/', $pattern ) ) {
			return 'regex_risky';
		}
		// An invalid pattern raises a PHP warning; it is expected here and reported through $res below.
		$res = @preg_match( self::wrap_regex( $pattern, false ), '/test' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- an invalid pattern only raises a warning; the result is checked.
		if ( false === $res || PREG_NO_ERROR !== preg_last_error() ) {
			return 'regex_bad';
		}
		return true;
	}

	public static function regex_match( $pattern, $ci, $path ) {
		// Patterns were validated when saved; the subject is a normalised path of at most 255 characters.
		$res = @preg_match( self::wrap_regex( $pattern, $ci ), $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- an invalid pattern only raises a warning; the result is checked.
		return 1 === $res;
	}

	/* ------------------------------------------------------------------ */
	/* CSV                                                                */
	/* ------------------------------------------------------------------ */

	/** Neutralise spreadsheet formula injection in exported cells. */
	public static function csv_safe( $value ) {
		$value = (string) $value;
		if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			return "'" . $value;
		}
		return $value;
	}

	public static function referrer_host( $ref ) {
		$host = wp_parse_url( (string) $ref, PHP_URL_HOST );
		if ( ! is_string( $host ) ) {
			return '';
		}
		$host = strtolower( $host );
		return preg_match( '/^[a-z0-9.\-]{1,100}$/', $host ) ? $host : '';
	}
}
