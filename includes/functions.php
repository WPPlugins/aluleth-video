<?php
/**
 * The plugin's functions: boot, core notice, activation and deactivation. In a file of their own so
 * that they are declared only by the copy of Aluleth Video that runs (PHP declares the functions of a
 * file as soon as it is included, before an early return).
 *
 * @package Aluleth\Video
 */

defined( 'ABSPATH' ) || exit;

/**
 * Starts the plugin once the core is loaded.
 *
 * @return void
 */
function aluleth_video_boot() {
	if ( ! function_exists( 'aluleth_core' ) || ! aluleth_core()->at_least( ALULETH_VIDEO_CORE_MIN ) ) {
		add_action( 'admin_notices', 'aluleth_video_core_notice' );
		return;
	}
	\Aluleth\Video\Plugin::instance()->boot();
}

/**
 * Notice shown on the Plugins screen when another Aluleth plugin ships an older core.
 *
 * @return void
 */
function aluleth_video_core_notice() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || 'plugins' !== $screen->id || ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	echo '<div class="notice notice-error"><p>' . esc_html__( 'Aluleth Video needs a newer version of your other Aluleth plugins. Please update them.', 'aluleth-video' ) . '</p></div>';
}

/**
 * Activation: tables and the protected folder.
 *
 * @return void
 */
function aluleth_video_activate() {
	aluleth_core_elect();
	if ( ! function_exists( 'aluleth_core' ) ) {
		return;
	}
	\Aluleth\Core\Installer::install();
	\Aluleth\Video\Installer::install();
	\Aluleth\Video\Storage::prepare();
}

/**
 * Deactivation: the scheduled task stops; nothing is deleted.
 *
 * @return void
 */
function aluleth_video_deactivate() {
	require_once ALULETH_VIDEO_DIR . '/core/uninstall.php';
	aluleth_core_deactivate( ALULETH_VIDEO_DIR );
	wp_clear_scheduled_hook( 'aluleth_video_daily' );
}
