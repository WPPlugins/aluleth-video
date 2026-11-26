<?php
/**
 * Aluleth Video: wiring.
 *
 * @package Aluleth\Video
 */

namespace Aluleth\Video;

defined( 'ABSPATH' ) || exit;

/**
 * Plugin.
 */
final class Plugin {

	/**
	 * Daily task (old views).
	 */
	const DAILY = 'aluleth_video_daily';

	/**
	 * Instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Returns the instance.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Hooks everything.
	 *
	 * @return void
	 */
	public function boot() {
		add_action( 'init', array( $this, 'load_textdomain' ), 0 );
		add_action( 'change_locale', array( $this, 'load_textdomain' ) );
		add_action( 'init', array( $this, 'maybe_upgrade' ), 6 );
		add_action( 'init', array( Videos::class, 'register' ), 5 );
		add_action( 'init', array( $this, 'block' ), 20 );
		add_action( 'init', array( $this, 'schedule' ) );
		add_filter( 'upload_mimes', array( $this, 'mimes' ) );
		add_filter( 'aluleth/access/areas', array( $this, 'access_area' ) );
		add_filter( 'aluleth/settings/uninstall', array( $this, 'uninstall_choice' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( ALULETH_VIDEO_FILE ), array( $this, 'action_links' ) );
		Player::hooks();
		Storage::hooks();
		Stream::hooks();
		Stats::hooks();
		Privacy::hooks();
		if ( is_admin() ) {
			Admin::register();
		}
	}

	/**
	 * Translations: a WordPress.org language pack when there is one, else the files shipped in the
	 * plugin's own languages folder (also when it runs from the free/ folder of the complete Pro copy).
	 *
	 * @param string $locale Locale (the current one when empty).
	 * @return void
	 */
	public function load_textdomain( $locale = '' ) {
		if ( is_textdomain_loaded( 'aluleth-video' ) ) {
			return;
		}
		$locale = is_string( $locale ) && '' !== $locale ? $locale : determine_locale();
		foreach ( array( WP_LANG_DIR . '/plugins', ALULETH_VIDEO_DIR . '/languages' ) as $dir ) {
			$mo = $dir . '/aluleth-video-' . $locale . '.mo';
			if ( is_readable( $mo ) || is_readable( substr( $mo, 0, -3 ) . '.l10n.php' ) ) {
				load_textdomain( 'aluleth-video', $mo, $locale );
				return;
			}
		}
	}

	/**
	 * Updates the tables when the plugin was updated.
	 *
	 * @return void
	 */
	public function maybe_upgrade() {
		if ( get_option( 'aluleth_video_db_version' ) === Installer::DB_VERSION ) {
			return;
		}
		$lock = 'aluleth_video_db_lock';
		if ( ! add_option( $lock, time(), '', false ) ) {
			if ( time() - (int) get_option( $lock ) < 10 * MINUTE_IN_SECONDS ) {
				return;
			}
			update_option( $lock, time(), false );
		}
		Installer::install();
		Storage::prepare();
		delete_option( $lock );
	}

	/**
	 * The "Video player" block.
	 *
	 * @return void
	 */
	public function block() {
		wp_register_script( 'aluleth-video-block', plugins_url( 'blocks/player/editor.js', ALULETH_VIDEO_FILE ), array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n' ), ALULETH_VIDEO_VERSION, true );
		wp_set_script_translations( 'aluleth-video-block', 'aluleth-video', ALULETH_VIDEO_DIR . '/languages' );
		register_block_type(
			ALULETH_VIDEO_DIR . '/blocks/player',
			array(
				'render_callback' => static function ( $attrs ) {
					return Player::render( isset( $attrs['id'] ) ? (int) $attrs['id'] : 0, array( 'width' => isset( $attrs['width'] ) ? (string) $attrs['width'] : '' ) );
				},
			)
		);
	}

	/**
	 * Keeps the daily task scheduled.
	 *
	 * @return void
	 */
	public function schedule() {
		if ( ! wp_next_scheduled( self::DAILY ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::DAILY );
		}
	}

	/**
	 * Subtitle files (.vtt) in the media library, for people who manage videos.
	 *
	 * @param array $mimes Types.
	 * @return array
	 */
	public function mimes( $mimes ) {
		if ( current_user_can( Admin::cap() ) ) {
			$mimes['vtt'] = 'text/vtt';
		}
		return $mimes;
	}

	/**
	 * Access area "video" in Aluleth › Settings › Access.
	 *
	 * @param array $areas Areas.
	 * @return array
	 */
	public function access_area( $areas ) {
		$areas['video'] = array(
			'label'   => __( 'Video: add and change videos, see their statistics and settings', 'aluleth-video' ),
			'default' => array(),
			'help'    => __( 'People with this access choose who may watch each video.', 'aluleth-video' ),
		);
		return $areas;
	}

	/**
	 * "Delete on uninstall" choice in Aluleth › Settings.
	 *
	 * @param array $choices Choices.
	 * @return array
	 */
	public function uninstall_choice( $choices ) {
		$choices['video'] = array(
			'option' => 'aluleth_video_delete_data',
			'label'  => __( 'Aluleth Video: videos, statistics and settings', 'aluleth-video' ),
			'help'   => __( 'Deleted with the plugin. Protected files are first moved back to the media library, which keeps every file.', 'aluleth-video' ),
		);
		return $choices;
	}

	/**
	 * Links on the Plugins screen.
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( Admin::url( 'settings' ) ) . '">' . esc_html__( 'Settings', 'aluleth-video' ) . '</a>' );
		return $links;
	}
}
