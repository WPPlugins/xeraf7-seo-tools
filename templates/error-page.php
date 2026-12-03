<?php
/**
 * Standalone 404 page (410 responses are plain text, see TTSEO_Frontend::serve_gone()). All variables come from TTSEO_Frontend::render().
 *
 * @package XeraF7SEOTools
 * @var array $data
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$ttseo = $data;
?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr( $ttseo['lang'] ); ?>">
<head>
<meta charset="<?php echo esc_attr( get_option( 'blog_charset' ) ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( $ttseo['code'] . ' – ' . $ttseo['site_name'] ); ?></title>
<?php
$ttseo_css_ver = (string) filemtime( TTSEO_DIR . 'assets/error-page.css' );
wp_register_style( 'ttseo-error-page', TTSEO_URL . 'assets/error-page.css', array(), $ttseo_css_ver ? $ttseo_css_ver : TTSEO_VERSION );
$ttseo_accent = sanitize_hex_color( $ttseo['accent'] );
wp_add_inline_style( 'ttseo-error-page', ':root{--accent:' . ( $ttseo_accent ? $ttseo_accent : '#7c5cff' ) . ';}' );
wp_print_styles( 'ttseo-error-page' );
?>
</head>
<body>
<div class="wrap">
	<a class="brand" href="<?php echo esc_url( $ttseo['home_url'] ); ?>">
		<?php if ( $ttseo['icon'] ) : ?><img src="<?php echo esc_url( $ttseo['icon'] ); ?>" alt=""><?php else : ?><i></i><?php endif; ?>
		<?php echo esc_html( $ttseo['site_name'] ); ?>
	</a>

	<section class="hero">
		<div class="num" aria-hidden="true"><?php echo esc_html( $ttseo['code'] ); ?></div>
		<div>
			<span class="tag"><?php echo esc_html( $ttseo['label'] ); ?></span>
			<h1><?php echo esc_html( $ttseo['title'] ); ?></h1>
			<p class="msg"><?php echo esc_html( $ttseo['message'] ); ?></p>
		</div>
	</section>

	<?php if ( $ttseo['show_search'] ) : ?>
	<form class="s" role="search" method="get" action="<?php echo esc_url( $ttseo['home_url'] ); ?>">
		<input type="search" name="s" placeholder="<?php esc_attr_e( 'Search the site…', 'xeraf7-seo-tools' ); ?>" aria-label="<?php esc_attr_e( 'Search', 'xeraf7-seo-tools' ); ?>" maxlength="80">
		<button type="submit"><?php esc_html_e( 'Search', 'xeraf7-seo-tools' ); ?></button>
	</form>
	<?php endif; ?>

	<?php if ( $ttseo['suggestions'] ) : ?>
	<div class="dym">
		<div class="sec"><span><?php esc_html_e( 'Did you mean', 'xeraf7-seo-tools' ); ?></span></div>
		<div class="list">
			<?php foreach ( $ttseo['suggestions'] as $ttseo_row ) : ?>
			<a class="row" href="<?php echo esc_url( $ttseo_row['url'] ); ?>"><b><?php echo esc_html( $ttseo_row['title'] ); ?></b><code><?php echo esc_html( $ttseo_row['path'] ); ?> ↗</code></a>
			<?php endforeach; ?>
		</div>
	</div>
	<?php endif; ?>

	<?php if ( $ttseo['groups']['recent'] ) : ?>
	<section class="grp">
		<div class="sec"><span><?php esc_html_e( 'Recent posts', 'xeraf7-seo-tools' ); ?></span></div>
		<nav class="list" aria-label="<?php esc_attr_e( 'Recent posts', 'xeraf7-seo-tools' ); ?>">
			<?php foreach ( $ttseo['groups']['recent'] as $ttseo_row ) : ?>
			<a class="row" href="<?php echo esc_url( $ttseo_row['url'] ); ?>">
				<b><?php echo esc_html( $ttseo_row['title'] ); ?></b>
				<span><?php echo esc_html( $ttseo_row['desc'] ); ?></span>
				<code><?php echo esc_html( $ttseo_row['path'] ); ?> ↗</code>
			</a>
			<?php endforeach; ?>
		</nav>
	</section>
	<?php endif; ?>

	<?php if ( $ttseo['groups']['pages'] ) : ?>
	<section class="grp">
		<div class="sec"><span><?php echo esc_html( $ttseo['heading'] ); ?></span></div>
		<nav class="list" aria-label="<?php echo esc_attr( $ttseo['heading'] ); ?>">
			<?php foreach ( $ttseo['groups']['pages'] as $ttseo_row ) : ?>
			<a class="row" href="<?php echo esc_url( $ttseo_row['url'] ); ?>">
				<b><?php echo esc_html( $ttseo_row['title'] ); ?></b>
				<span><?php echo esc_html( $ttseo_row['desc'] ); ?></span>
				<code><?php echo esc_html( $ttseo_row['path'] ); ?> ↗</code>
			</a>
			<?php endforeach; ?>
		</nav>
	</section>
	<?php endif; ?>

	<p class="foot">HTTP <?php echo esc_html( $ttseo['code'] ); ?> ·
		<?php if ( $ttseo['home_link'] ) : ?>
			<a href="<?php echo esc_url( $ttseo['home_url'] ); ?>"><?php echo esc_html( $ttseo['site_name'] ); ?></a>
		<?php else : ?>
			<?php echo esc_html( $ttseo['site_name'] ); ?>
		<?php endif; ?>
	</p>
</div>
</body>
</html>
