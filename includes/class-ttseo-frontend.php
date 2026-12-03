<?php
/**
 * Front-end: serves plain 410 Gone responses (no page, like Ultimate 410) and the custom 404 page.
 *
 * @package XeraF7SEOTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class TTSEO_Frontend {

	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_preview' ), 0 );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_410' ), 1 );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_404' ), 20 );
		add_action( 'wp_trash_post', array( __CLASS__, 'on_post_removed' ) );
		add_action( 'before_delete_post', array( __CLASS__, 'on_post_removed' ) );
		add_action( 'pre_delete_term', array( __CLASS__, 'on_term_removed' ), 10, 2 );
		add_action( 'customize_save_after', array( 'TTSEO_Util', 'clear_theme_accent' ) );
		add_action( 'update_option_kadence_global_palette', array( 'TTSEO_Util', 'clear_theme_accent' ) );
	}

	private static function is_read_request() {
		$m = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		return in_array( $m, array( 'GET', 'HEAD' ), true );
	}

	/**
	 * Public preview URL: /404. It returns a real 404 with the same page visitors see.
	 * A logged-in admin who pressed "Open in new tab" sees their unsaved settings
	 * (kept for 10 minutes, per user); everybody else sees the saved ones.
	 * A real page/post that already lives at /404 is never overridden.
	 */
	public static function maybe_preview() {
		if ( ! self::is_read_request() ) {
			return;
		}
		if ( '/404' !== TTSEO_Util::current_path() || ! is_404() ) {
			return;
		}
		$s = TTSEO_Util::settings();
		if ( is_user_logged_in() && current_user_can( 'manage_options' ) ) {
			$saved = get_transient( 'ttseo_pv_u' . get_current_user_id() );
			if ( is_array( $saved ) ) {
				$s = array_merge( $s, $saved );
			}
		}
		self::serve( 404, $s );
	}

	public static function maybe_410() {
		if ( ! self::is_read_request() ) {
			return;
		}
		$path = TTSEO_Util::current_path();
		$id   = TTSEO_Rules::match( $path );
		if ( ! $id ) {
			return;
		}
		TTSEO_Rules::record_hit( $id );
		TTSEO_Log::daily( '410' );
		self::serve_gone();
	}

	public static function maybe_404() {
		if ( ! is_404() || ! self::is_read_request() ) {
			return;
		}
		$path = TTSEO_Util::current_path();
		TTSEO_Log::record( $path );
		TTSEO_Log::daily( '404' );

		$s = TTSEO_Util::settings();
		if ( ! empty( $s['custom_404'] ) ) {
			self::serve( 404 );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Auto-410 when content is trashed / deleted                          */
	/* ------------------------------------------------------------------ */

	public static function on_post_removed( $post_id ) {
		$s = TTSEO_Util::settings();
		if ( empty( $s['auto_410_trash'] ) ) {
			return;
		}
		$post = get_post( $post_id );
		if ( ! $post || 'publish' !== $post->post_status || ! is_post_type_viewable( $post->post_type ) ) {
			return;
		}
		$url = get_permalink( $post );
		if ( $url ) {
			TTSEO_Rules::add_exact( $url );
		}
	}

	public static function on_term_removed( $term_id, $taxonomy ) {
		$s = TTSEO_Util::settings();
		if ( empty( $s['auto_410_trash'] ) || ! is_taxonomy_viewable( $taxonomy ) ) {
			return;
		}
		$url = get_term_link( (int) $term_id, $taxonomy );
		if ( ! is_wp_error( $url ) ) {
			TTSEO_Rules::add_exact( $url );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Rendering                                                           */
	/* ------------------------------------------------------------------ */

	public static function send_headers( $status ) {
		if ( headers_sent() ) {
			return;
		}
		status_header( $status );
		nocache_headers();
		header( 'X-LiteSpeed-Cache-Control: no-cache' ); // Tells LiteSpeed Cache not to store this response.
		header( 'Content-Type: text/html; charset=' . get_option( 'blog_charset' ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Referrer-Policy: strict-origin-when-cross-origin' );
		header( "Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; img-src 'self' https: data:; form-action 'self'; base-uri 'none'; frame-ancestors 'self'" );
		$s = TTSEO_Util::settings();
		if ( 200 !== $status && ! empty( $s['noindex_header'] ) ) {
			header( 'X-Robots-Tag: noindex, nofollow' );
		}
	}

	/**
	 * 410 Gone: status + headers + a plain-text body. No designed page on purpose
	 * (same as Ultimate 410: error responses should cost as little bandwidth as possible).
	 */
	public static function serve_gone() {
		if ( ! headers_sent() ) {
			status_header( 410, 'Gone' );
			nocache_headers();
			header( 'X-LiteSpeed-Cache-Control: no-cache' ); // Tells LiteSpeed Cache not to store this response.
			header( 'Content-Type: text/plain; charset=utf-8' );
			header( 'X-Content-Type-Options: nosniff' );
			header( 'X-Robots-Tag: noindex, follow' );
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : 'GET';
		if ( 'HEAD' !== $method ) {
			echo '410 - Gone';
		}
		exit;
	}

	public static function serve( $code, $settings = null ) {
		self::send_headers( $code );
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : 'GET';
		if ( 'HEAD' !== $method ) {
			self::render( $code, is_array( $settings ), $settings );
		}
		exit;
	}

	/**
	 * Output the error page. Everything is escaped inside the template.
	 *
	 * @param int  $code    Always 404.
	 * @param bool $preview Admin preview (no suggestions based on a request path).
	 * @param array|null $settings Optional unsaved settings (admin live preview).
	 */
	public static function render( $code, $preview = false, $settings = null ) {
		$code = 404; // Only the 404 page is designed; 410 is plain text (see serve_gone()).
		$s    = is_array( $settings ) ? $settings : TTSEO_Util::settings();

		$data = array(
			'code'        => $code,
			'label'       => $s['label_404'],
			'title'       => $s['title_404'],
			'message'     => $s['msg_404'],
			'heading'     => $s['links_heading'],
			'accent'      => TTSEO_Util::accent( $s ),
			'show_search' => ! empty( $s['show_search'] ),
			'site_name'   => get_bloginfo( 'name' ),
			'home_url'    => home_url( '/' ),
			'icon'        => get_site_icon_url( 64 ),
			'groups'      => self::build_links( $s ),
			'home_link'   => ! empty( $s['show_home'] ),
			'suggestions' => ( ! $preview && ! empty( $s['show_suggest'] ) ) ? self::suggestions() : array(),
			'lang'        => get_bloginfo( 'language' ),
		);

		include TTSEO_DIR . 'templates/error-page.php';
	}

	private static function link_row( $title, $desc, $url ) {
		$path = wp_parse_url( $url, PHP_URL_PATH );
		return array(
			'title' => $title,
			'desc'  => $desc,
			'url'   => $url,
			'path'  => $path ? $path : '/',
		);
	}

	/**
	 * Link boxes shown on the 404 page.
	 *
	 * @return array { pages: array, recent: array } Two separate lists.
	 */
	private static function build_links( $s ) {
		$pages  = array();
		$recent = array();
		$used   = array();

		foreach ( (array) $s['featured'] as $id ) {
			$post = get_post( (int) $id );
			if ( ! $post || 'publish' !== $post->post_status ) {
				continue;
			}
			$used[]  = $post->ID;
			$desc    = wp_trim_words( wp_strip_all_tags( get_the_excerpt( $post ) ), 14, '…' );
			$pages[] = self::link_row( get_the_title( $post ), $desc, get_permalink( $post ) );
		}

		$n = (int) $s['recent_count'];
		if ( ! empty( $s['show_recent'] ) && $n > 0 ) {
			// Ask for a few extra posts, then drop the ones already listed (avoids a post__not_in query).
			$posts = get_posts(
				array(
					'numberposts'      => $n + count( $used ),
					'post_status'      => 'publish',
					'suppress_filters' => false,
					'no_found_rows'    => true,
				)
			);
			$posts = array_slice(
				array_filter(
					$posts,
					static function ( $p ) use ( $used ) {
						return ! in_array( $p->ID, $used, true );
					}
				),
				0,
				$n
			);
			foreach ( $posts as $post ) {
				$desc     = wp_trim_words( wp_strip_all_tags( get_the_excerpt( $post ) ), 14, '…' );
				$recent[] = self::link_row( get_the_title( $post ), $desc, get_permalink( $post ) );
			}
		}

		return array(
			'pages'  => $pages,
			'recent' => $recent,
		);
	}

	/** "Did you mean" – built only from sanitised words of the requested slug. */
	private static function suggestions() {
		$path = TTSEO_Util::current_path();
		if ( '' === $path || '/' === $path ) {
			return array();
		}
		$slug  = basename( $path );
		$words = preg_split( '/[^a-z0-9]+/', strtolower( $slug ), -1, PREG_SPLIT_NO_EMPTY );
		$words = array_slice( array_filter( (array) $words, static function ( $w ) {
			return strlen( $w ) >= 3;
		} ), 0, 6 );
		if ( ! $words ) {
			return array();
		}
		$q = new WP_Query(
			array(
				's'                   => implode( ' ', $words ),
				'post_status'         => 'publish',
				'post_type'           => 'any',
				'posts_per_page'      => 3,
				'no_found_rows'       => true,
				'ignore_sticky_posts' => true,
			)
		);
		$out = array();
		foreach ( $q->posts as $p ) {
			$out[] = self::link_row( get_the_title( $p ), '', get_permalink( $p ) );
		}
		return $out;
	}
}
