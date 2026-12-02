<?php
/**
 * Plugin Name:       Open Now Japan
 * Description:       Display real-time Open/Closed status, Japanese national holidays, Nth-weekday closures, temporary closures, and LocalBusiness JSON-LD.
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Version:           0.1.0
 * Author:            kanta13jp1
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       open-now-japan
 *
 * @package OpenNowJapan
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ONJ_VERSION', '0.1.0' );
define( 'ONJ_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );

require_once ONJ_PLUGIN_DIR . 'includes/class-onj-holidays.php';
require_once ONJ_PLUGIN_DIR . 'includes/class-onj-evaluator.php';
require_once ONJ_PLUGIN_DIR . 'includes/class-onj-jsonld.php';
require_once ONJ_PLUGIN_DIR . 'includes/class-onj-settings.php';
require_once ONJ_PLUGIN_DIR . 'includes/class-onj-renderer.php';

/**
 * Register Gutenberg block and initialize plugin modules.
 *
 * @return void
 */
function onj_plugin_init() {
	$block_dir = ONJ_PLUGIN_DIR . 'build/open-now-japan';
	if ( file_exists( $block_dir . '/block.json' ) ) {
		register_block_type( $block_dir );
	}
	ONJ_Settings::init();
	ONJ_Renderer::init();
}
add_action( 'init', 'onj_plugin_init' );

add_action( 'wp_head', array( 'ONJ_Jsonld', 'print_head_jsonld' ), 5 );
