<?php
/**
 * Plugin Name: Rakkor
 * Plugin URI: https://lynxhub.cloud
 * Description: Constructeur de pages visuel (MVP modulaire) : éditeur plein écran drag & drop, import du contenu WordPress existant, stockage JSON structuré (_rakkor_layout) et rendu PHP pur sans JavaScript en frontend.
 * Version: 1.4.0
 * Requires at least: 6.2
 * Requires PHP: 8.0
 * Author: Lynxhub
 * Author URI: https://lynxhub.cloud
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: rakkor
 *
 * @package Rakkor
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'RAKKOR_VERSION', '1.4.0' );
define( 'RAKKOR_PLUGIN_FILE', __FILE__ );
define( 'RAKKOR_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'RAKKOR_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'RAKKOR_META_LAYOUT', '_rakkor_layout' );
define( 'RAKKOR_META_ENABLED', '_rakkor_enabled' );

require_once RAKKOR_PLUGIN_DIR . 'includes/widgets/class-rakkor-carousel-widget.php';
require_once RAKKOR_PLUGIN_DIR . 'includes/widgets/class-rakkor-particles-widget.php';
require_once RAKKOR_PLUGIN_DIR . 'includes/class-rakkor-sanitizer.php';
require_once RAKKOR_PLUGIN_DIR . 'includes/class-rakkor-importer.php';
require_once RAKKOR_PLUGIN_DIR . 'includes/class-rakkor-rest-api.php';
require_once RAKKOR_PLUGIN_DIR . 'includes/class-rakkor-renderer.php';
require_once RAKKOR_PLUGIN_DIR . 'includes/class-rakkor-admin.php';

/**
 * Bootstrap Rakkor modules.
 */
function rakkor_bootstrap() {
	Rakkor_REST_API::init();
	Rakkor_Renderer::init();
	Rakkor_Admin::init();
}
add_action( 'plugins_loaded', 'rakkor_bootstrap' );
