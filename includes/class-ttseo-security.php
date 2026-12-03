<?php
/**
 * Security headers module (ported from WP FabKit Pro).
 *
 * Same mechanism: each header is an on/off toggle, applied on `send_headers`
 * (front-end responses) with header_remove() + header() so our value replaces
 * any value set earlier by the server or another plugin.
 *
 * @package XeraF7SEOTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class TTSEO_Security {

	const OPTION = 'ttseo_security';

	/**
	 * Header catalogue: key => [ header name, short label, description, value, advanced ].
	 * Header values are identical to WP FabKit Pro.
	 */
	public static function catalog() {
		return array(
			'hsts'        => array(
				'Strict-Transport-Security',
				'HSTS',
				__( 'Forces browsers to use HTTPS only. Prevents downgrade attacks and cookie hijacking. Sent only on HTTPS requests. Includes "preload": only enable if every subdomain supports HTTPS.', 'xeraf7-seo-tools' ),
				'max-age=31536000; includeSubDomains; preload',
				false,
			),
			'x_frame'     => array(
				'X-Frame-Options',
				'',
				__( 'Prevents your site from being embedded in iframes on other websites. Protects against clickjacking.', 'xeraf7-seo-tools' ),
				'SAMEORIGIN',
				false,
			),
			'x_content'   => array(
				'X-Content-Type-Options',
				'',
				__( 'Stops browsers from guessing file types. Prevents MIME-sniffing attacks where malicious files are disguised.', 'xeraf7-seo-tools' ),
				'nosniff',
				false,
			),
			'referrer'    => array(
				'Referrer-Policy',
				'',
				__( 'Controls how much referrer information is shared when visitors leave your site. Protects privacy and sensitive URLs.', 'xeraf7-seo-tools' ),
				'strict-origin-when-cross-origin',
				false,
			),
			'permissions' => array(
				'Permissions-Policy',
				'',
				__( 'Restricts access to browser features like camera, microphone and geolocation.', 'xeraf7-seo-tools' ),
				'geolocation=(), microphone=(), camera=()',
				false,
			),
			'xss'         => array(
				'X-XSS-Protection',
				'',
				__( 'Enables the built-in XSS filter in older browsers. Modern browsers ignore it, but legacy support remains useful.', 'xeraf7-seo-tools' ),
				'1; mode=block',
				false,
			),
			'csp'         => array(
				'Content-Security-Policy',
				__( 'CSP Standard', 'xeraf7-seo-tools' ),
				__( 'WordPress-compatible and permissive: allows inline and eval scripts so most themes and plugins keep working. Mainly adds frame-ancestors protection. May cap your grade at A.', 'xeraf7-seo-tools' ),
				"default-src * data: blob: 'unsafe-inline' 'unsafe-eval'; img-src * data: blob:; connect-src * wss: ws:; frame-src *; worker-src * blob:; frame-ancestors 'self';",
				true,
			),
			'csp_strict'  => array(
				'Content-Security-Policy',
				__( 'CSP Strict', 'xeraf7-seo-tools' ),
				__( 'Removes unsafe-inline from script-src for an A+ grade. Can break sites that rely on inline JavaScript. Test before enabling. If both CSP options are on, Strict wins.', 'xeraf7-seo-tools' ),
				"default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: https:; font-src 'self' data: https:; connect-src 'self'; frame-ancestors 'self';",
				true,
			),
		);
	}

	public static function defaults() {
		return array_fill_keys( array_keys( self::catalog() ), 0 );
	}

	public static function options() {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? array_intersect_key( $saved, self::defaults() ) : array() );
	}

	/** Strict whitelist: only known keys, only 0/1. */
	public static function sanitize( $in ) {
		$in  = is_array( $in ) ? $in : array();
		$out = array();
		foreach ( array_keys( self::catalog() ) as $key ) {
			// Scalars only: (int) of a non-empty array would otherwise be 1.
			$out[ $key ] = ( isset( $in[ $key ] ) && is_scalar( $in[ $key ] ) && 1 === (int) $in[ $key ] ) ? 1 : 0;
		}
		return $out;
	}

	public static function save( $in ) {
		update_option( self::OPTION, self::sanitize( $in ) );
	}

	public static function enabled_count() {
		return (int) array_sum( self::options() );
	}

	public static function init() {
		add_action( 'send_headers', array( __CLASS__, 'send' ) );
	}

	/**
	 * Work out which headers to send: name => value.
	 *
	 * @param array|null $o     Options (defaults to saved options).
	 * @param bool|null  $https Whether the request is HTTPS (defaults to is_ssl()).
	 */
	public static function compute( $o = null, $https = null ) {
		$o     = null === $o ? self::options() : $o;
		$https = null === $https ? is_ssl() : $https;
		$out   = array();

		foreach ( self::catalog() as $key => $def ) {
			if ( empty( $o[ $key ] ) ) {
				continue;
			}
			// Strict CSP takes precedence over the standard one.
			if ( 'csp' === $key && ! empty( $o['csp_strict'] ) ) {
				continue;
			}
			// HSTS is meaningless (and ignored) over plain HTTP.
			if ( 'hsts' === $key && ! $https ) {
				continue;
			}
			$out[ $def[0] ] = $def[3];
		}
		return $out;
	}

	public static function send() {
		if ( headers_sent() ) {
			return;
		}
		foreach ( self::compute() as $name => $value ) {
			header_remove( $name );
			header( $name . ': ' . $value );
		}
	}
}
