<?php
/**
 * Plugin Name:       XeraF7 SEO Tools
 * Description:       A custom 404 page, a plain 410 Gone manager and a privacy-friendly 404 monitor, plus optional HTTP security headers.
 * Version:           1.0.6
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            XeraF7
 * Author URI:        https://xeraf7.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       xeraf7-seo-tools
 */

// Block direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TTSEO_VERSION', '1.0.6' );
define( 'TTSEO_FILE', __FILE__ );
define( 'TTSEO_DIR', plugin_dir_path( __FILE__ ) );
define( 'TTSEO_URL', plugin_dir_url( __FILE__ ) );
define( 'TTSEO_MAX_RULES', 20000 );
define( 'TTSEO_MAX_LOG_ROWS', 5000 );

require_once TTSEO_DIR . 'includes/class-ttseo-util.php';
require_once TTSEO_DIR . 'includes/class-ttseo-db.php';
require_once TTSEO_DIR . 'includes/class-ttseo-rules.php';
require_once TTSEO_DIR . 'includes/class-ttseo-log.php';
require_once TTSEO_DIR . 'includes/class-ttseo-frontend.php';
require_once TTSEO_DIR . 'includes/class-ttseo-security.php';

register_activation_hook( __FILE__, array( 'TTSEO_DB', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'TTSEO_DB', 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		TTSEO_DB::maybe_upgrade();
		TTSEO_Log::init();
		TTSEO_Frontend::init();
		TTSEO_Security::init();

		if ( is_admin() ) {
			require_once TTSEO_DIR . 'admin/class-ttseo-admin.php';
			TTSEO_Admin::init();
		}
	}
);
