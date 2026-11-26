<?php
/**
 * Plugin Name:       Aluleth Video
 * Description:       A fast, private video player for WordPress: your own videos, YouTube and Vimeo with nothing loaded before the click, chapters, subtitles, speed, picture in picture and a sticky player. Self-hosted videos are streamed from a protected folder through short-lived links, with no download button, and are only shown to the people you choose.
 * Version:           0.1.7
 * Requires at least: 7.0
 * Requires PHP:      7.4
 * Author:            Aluleth
 * Author URI:        https://profiles.wordpress.org/aluleth/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       aluleth-video
 * Domain Path:       /languages
 *
 * @package Aluleth\Video
 */

defined( 'ABSPATH' ) || exit;

// Already running (the copy inside the complete Aluleth Video Pro, for this request only): nothing
// to load twice. Activating this plugin uses the copy that runs; from the next request on, this
// plugin runs and the included copy is not loaded.
if ( defined( 'ALULETH_VIDEO_VERSION' ) ) {
	if ( function_exists( 'aluleth_video_activate' ) ) {
		register_activation_hook( __FILE__, 'aluleth_video_activate' );
	}
	return;
}

define( 'ALULETH_VIDEO_VERSION', '0.1.7' );
define( 'ALULETH_VIDEO_FILE', __FILE__ );
define( 'ALULETH_VIDEO_DIR', __DIR__ );
define( 'ALULETH_VIDEO_CORE_MIN', '0.18.6' );

require_once __DIR__ . '/core/loader.php';

spl_autoload_register(
	static function ( $class_name ) {
		$prefix = 'Aluleth\\Video\\';
		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}
		$relative = substr( $class_name, strlen( $prefix ) );
		$file     = ALULETH_VIDEO_DIR . '/includes/class-' . strtolower( str_replace( '_', '-', $relative ) ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

require_once __DIR__ . '/includes/functions.php';

add_action( 'plugins_loaded', 'aluleth_video_boot', 10 );
register_activation_hook( __FILE__, 'aluleth_video_activate' );
register_deactivation_hook( __FILE__, 'aluleth_video_deactivate' );
