<?php
/**
 * Aluleth Video admin: one screen with tabs (videos, add or edit a video, statistics, settings) and
 * the actions behind its forms. People with the "video" access use it.
 *
 * @package Aluleth\Video
 */

namespace Aluleth\Video;

use Aluleth\Core\Admin as Core_Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Admin.
 */
final class Admin {

	/**
	 * Screen slug.
	 */
	const PAGE = 'aluleth-video';

	/**
	 * Form actions (admin-post.php?action=aluleth_video_{name}).
	 */
	const ACTIONS = array( 'save', 'delete', 'settings', 'check' );

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 49 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'block_assets' ) );
		add_filter( 'aluleth/dashboard/tools', array( __CLASS__, 'tool' ) );
		foreach ( self::ACTIONS as $action ) {
			add_action( 'admin_post_aluleth_video_' . $action, array( __CLASS__, 'do_' . $action ) );
		}
	}

	/**
	 * Capability of the people who manage videos.
	 *
	 * @return string
	 */
	public static function cap() {
		return Core_Admin::cap( 'video' );
	}

	/**
	 * Menu entry under Aluleth.
	 *
	 * @return void
	 */
	public static function menu() {
		if ( current_user_can( self::cap() ) ) {
			add_submenu_page( Core_Admin::MENU, __( 'Video', 'aluleth-video' ), __( 'Video', 'aluleth-video' ), self::cap(), self::PAGE, array( __CLASS__, 'page' ) );
		}
	}

	/**
	 * Aluleth Video in the tools of the Aluleth dashboard.
	 *
	 * @param array $tools Tools.
	 * @return array
	 */
	public static function tool( $tools ) {
		$tools[] = array(
			'name'  => 'Video',
			'text'  => __( 'Plays and protects your videos', 'aluleth-video' ),
			'state' => 'active',
		);
		return $tools;
	}

	/**
	 * Styles and scripts of the screen.
	 *
	 * @param string $hook Screen.
	 * @return void
	 */
	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, self::PAGE ) ) {
			return;
		}
		if ( defined( 'ALULETH_CORE_PATH' ) && ! wp_style_is( 'aluleth-core-admin' ) ) {
			wp_enqueue_style( 'aluleth-core-admin', plugins_url( 'assets/admin.css', ALULETH_CORE_PATH . '/bootstrap.php' ), array(), defined( 'ALULETH_CORE_VERSION' ) ? ALULETH_CORE_VERSION : ALULETH_VIDEO_VERSION );
		}
		wp_enqueue_style( 'aluleth-video-admin', plugins_url( 'assets/admin.css', ALULETH_VIDEO_FILE ), array(), ALULETH_VIDEO_VERSION );
		wp_enqueue_media();
		wp_enqueue_script( 'aluleth-video-admin', plugins_url( 'assets/admin.js', ALULETH_VIDEO_FILE ), array(), ALULETH_VIDEO_VERSION, true );
		wp_localize_script(
			'aluleth-video-admin',
			'alulethVideoAdmin',
			array(
				'chooseFile'    => __( 'Choose a video or audio file', 'aluleth-video' ),
				'chooseImage'   => __( 'Choose an image', 'aluleth-video' ),
				'chooseTrack'   => __( 'Choose a subtitle file (.vtt)', 'aluleth-video' ),
				'use'           => __( 'Use this file', 'aluleth-video' ),
				'remove'        => __( 'Remove', 'aluleth-video' ),
				'language'      => __( 'Language code', 'aluleth-video' ),
				'label'         => __( 'Name in the menu', 'aluleth-video' ),
				'confirmDelete' => __( 'Delete this video? Its statistics are deleted too. The file stays in the media library.', 'aluleth-video' ),
				'copied'        => __( 'Copied', 'aluleth-video' ),
			)
		);
	}

	/**
	 * The block's editor script, with the list of videos.
	 *
	 * @return void
	 */
	public static function block_assets() {
		$videos = array();
		foreach ( Videos::all( array( 'number' => 500 ) ) as $v ) {
			$videos[] = array(
				'id'    => $v['id'],
				'title' => $v['title'],
			);
		}
		wp_localize_script(
			'aluleth-video-block',
			'alulethVideoBlock',
			array(
				'videos' => $videos,
				'add'    => current_user_can( self::cap() ) ? self::url( 'edit' ) : '',
			)
		);
	}

	/**
	 * Tabs.
	 *
	 * @return array key => label.
	 */
	public static function tabs() {
		$tabs = array(
			'videos'   => __( 'Videos', 'aluleth-video' ),
			'edit'     => __( 'Add a video', 'aluleth-video' ),
			'stats'    => __( 'Statistics', 'aluleth-video' ),
			'settings' => __( 'Settings', 'aluleth-video' ),
		);
		/**
		 * Tabs of the screen (Pro adds its own). A tab that is not a Screens method is drawn by the
		 * aluleth_video/admin_tab_{key} action.
		 *
		 * @param array $tabs key => label.
		 */
		return (array) apply_filters( 'aluleth_video/admin_tabs', $tabs );
	}

	/**
	 * The screen.
	 *
	 * @return void
	 */
	public static function page() {
		if ( ! current_user_can( self::cap() ) ) {
			wp_die( esc_html__( 'You are not allowed to see this page.', 'aluleth-video' ) );
		}
		$tabs = self::tabs();
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'videos'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab  = isset( $tabs[ $tab ] ) ? $tab : 'videos';
		$id   = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		echo '<div class="wrap al-wrap alvid-admin"><div class="al-head"><h1 class="al-title">' . esc_html__( 'Video', 'aluleth-video' ) . '</h1>';
		echo '<nav class="alvid-tabs" aria-label="' . esc_attr__( 'Video', 'aluleth-video' ) . '">';
		foreach ( $tabs as $key => $label ) {
			if ( 'edit' === $key && $id && 'edit' === $tab ) {
				$label = __( 'Edit the video', 'aluleth-video' );
			}
			echo '<a href="' . esc_url( self::url( $key ) ) . '"' . ( $key === $tab ? ' aria-current="page" class="is-current"' : '' ) . '>' . esc_html( $label ) . '</a>';
		}
		echo '</nav></div>';
		self::notice();
		if ( method_exists( Screens::class, $tab ) ) {
			call_user_func( array( Screens::class, $tab ) );
			/**
			 * More sections under a tab of Aluleth Video.
			 */
			do_action( 'aluleth_video/after_tab_' . $tab );
		} else {
			do_action( 'aluleth_video/admin_tab_' . $tab );
		}
		echo '</div>';
	}

	/**
	 * Address of a tab.
	 *
	 * @param string $tab  Tab.
	 * @param array  $args More arguments.
	 * @return string
	 */
	public static function url( $tab = 'videos', array $args = array() ) {
		return add_query_arg(
			array_merge(
				array(
					'page' => self::PAGE,
					'tab'  => $tab,
				),
				$args
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Form opening for an action.
	 *
	 * @param string $action Action.
	 * @param string $css    CSS class.
	 * @return string
	 */
	public static function form( $action, $css = '' ) {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( $css ? ' class="' . esc_attr( $css ) . '"' : '' ) . '><input type="hidden" name="action" value="aluleth_video_' . esc_attr( $action ) . '">' . wp_nonce_field( 'aluleth_video_' . $action, '_wpnonce', true, false );
	}

	/**
	 * Message after an action.
	 *
	 * @return void
	 */
	private static function notice() {
		$key = 'alvid_notice_' . get_current_user_id();
		$n   = get_transient( $key );
		if ( is_array( $n ) ) {
			delete_transient( $key );
			echo '<div class="notice notice-' . ( 'ok' === $n[0] ? 'success' : 'error' ) . ' is-dismissible"><p>' . esc_html( $n[1] ) . '</p></div>';
		}
	}

	/**
	 * Checks the request (capability and nonce) and returns the posted fields, each value already
	 * cleaned: an address (a value that starts with http:// or https://) with esc_url_raw(), which
	 * keeps its %xx characters, any other value as text with sanitize_textarea_field() (line breaks
	 * kept). Each field is then read with its own rule (integers, keys, lists...).
	 *
	 * @param string $action Action.
	 * @return array
	 */
	public static function guard( $action ) {
		if ( ! current_user_can( self::cap() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'aluleth-video' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'aluleth_video_' . $action );
		$text = map_deep( wp_unslash( $_POST ), 'sanitize_textarea_field' );
		$urls = map_deep( wp_unslash( $_POST ), 'esc_url_raw' );
		return self::keep_urls( $text, $urls );
	}

	/**
	 * Puts back the esc_url_raw() value of each field that is an address (sanitize_textarea_field()
	 * removes the %xx characters of addresses).
	 *
	 * @param mixed $text Value cleaned as text.
	 * @param mixed $urls The same value cleaned as an address.
	 * @return mixed
	 */
	private static function keep_urls( $text, $urls ) {
		if ( is_array( $text ) ) {
			foreach ( $text as $key => $value ) {
				$text[ $key ] = self::keep_urls( $value, is_array( $urls ) && isset( $urls[ $key ] ) ? $urls[ $key ] : '' );
			}
			return $text;
		}
		if ( is_string( $text ) && is_string( $urls ) && '' !== $urls && preg_match( '#^https?://#i', trim( $text ) ) ) {
			// Spaces typed after a pasted address would end up as %20.
			return (string) preg_replace( '/(%20)+$/', '', $urls );
		}
		return $text;
	}

	/**
	 * An address of the fields returned by guard(), http or https only. An address typed without
	 * its scheme ("youtu.be/…") gets http://.
	 *
	 * @param array  $p    Fields returned by guard().
	 * @param string $name Field.
	 * @return string
	 */
	public static function posted_url( array $p, $name ) {
		$value = isset( $p[ $name ] ) && is_string( $p[ $name ] ) ? trim( $p[ $name ] ) : '';
		return '' === $value ? '' : esc_url_raw( $value, array( 'http', 'https' ) );
	}

	/**
	 * Back to a tab with a message.
	 *
	 * @param string $tab  Tab.
	 * @param array  $args Arguments.
	 * @param string $kind ok or error.
	 * @param string $text Message.
	 * @return void
	 */
	public static function back( $tab, array $args, $kind, $text ) {
		set_transient( 'alvid_notice_' . get_current_user_id(), array( $kind, $text ), 120 );
		wp_safe_redirect( self::url( $tab, $args ) );
		exit;
	}

	/**
	 * A time typed as s, m:ss or h:mm:ss, in seconds.
	 *
	 * @param string $text Text.
	 * @return int
	 */
	public static function seconds( $text ) {
		$text = trim( (string) $text );
		if ( ! preg_match( '/^\d{1,2}(:\d{1,2}){0,2}$|^\d+$/', $text ) ) {
			return 0;
		}
		$parts = array_reverse( array_map( 'intval', explode( ':', $text ) ) );
		return $parts[0] + ( isset( $parts[1] ) ? 60 * $parts[1] : 0 ) + ( isset( $parts[2] ) ? 3600 * $parts[2] : 0 );
	}

	/**
	 * Action: save a video.
	 *
	 * @return void
	 */
	public static function do_save() {
		$p    = self::guard( 'save' );
		$id   = isset( $p['id'] ) ? (int) $p['id'] : 0;
		$kind = isset( $p['source_kind'] ) ? sanitize_key( (string) $p['source_kind'] ) : 'file';
		$data = array(
			'title'     => isset( $p['title'] ) ? (string) $p['title'] : '',
			'poster_id' => isset( $p['poster_id'] ) ? (int) $p['poster_id'] : 0,
			'chapters'  => isset( $p['chapters'] ) ? (string) $p['chapters'] : '',
			'ratio'     => isset( $p['ratio'] ) ? (string) $p['ratio'] : 'auto',
			'autoplay'  => ! empty( $p['autoplay'] ),
			'muted'     => ! empty( $p['muted'] ),
			'loop'      => ! empty( $p['loop'] ),
			'start'     => self::seconds( isset( $p['start'] ) ? (string) $p['start'] : '' ),
			'sticky'    => isset( $p['sticky'] ) ? (string) $p['sticky'] : 'default',
			'access'    => isset( $p['access'] ) ? (string) $p['access'] : 'all',
			'roles'     => isset( $p['roles'] ) ? (array) $p['roles'] : array(),
			'levels'    => isset( $p['levels'] ) ? (array) $p['levels'] : array(),
			'denied'    => isset( $p['denied'] ) ? (string) $p['denied'] : '',
			'protect'   => ! empty( $p['protect'] ),
			'tracks'    => array(),
		);
		if ( 'file' === $kind ) {
			$data['source']  = 'file';
			$data['file_id'] = isset( $p['file_id'] ) ? (int) $p['file_id'] : 0;
		} elseif ( 'address' === $kind ) {
			$data['address'] = self::posted_url( $p, 'address' );
			if ( '' === trim( $data['address'] ) ) {
				$data['source'] = 'url';
			}
		}
		if ( isset( $p['tracks'] ) && is_array( $p['tracks'] ) ) {
			foreach ( $p['tracks'] as $t ) {
				$data['tracks'][] = array(
					'id'    => isset( $t['id'] ) ? (int) $t['id'] : 0,
					'lang'  => isset( $t['lang'] ) ? (string) $t['lang'] : '',
					'label' => isset( $t['label'] ) ? (string) $t['label'] : '',
				);
			}
		}
		/**
		 * Fields of a video before it is saved (Pro adds its own).
		 *
		 * @param array $data Fields.
		 * @param array $p    Posted fields, already cleaned by guard() (addresses with esc_url_raw(), other values with sanitize_textarea_field()).
		 */
		$data = (array) apply_filters( 'aluleth_video/save_data', $data, $p );
		$r    = Videos::save( $id, $data );
		if ( is_wp_error( $r ) ) {
			self::back( 'edit', $id ? array( 'id' => $id ) : array(), 'error', $r->get_error_message() );
		}
		$v    = Videos::get( $r );
		$note = Files::sync( $v );
		self::back( 'edit', array( 'id' => $r ), is_wp_error( $note ) ? 'error' : 'ok', is_wp_error( $note ) ? $note->get_error_message() : __( 'Video saved.', 'aluleth-video' ) );
	}

	/**
	 * Action: delete a video (its file stays in the media library).
	 *
	 * @return void
	 */
	public static function do_delete() {
		$p  = self::guard( 'delete' );
		$id = isset( $p['id'] ) ? (int) $p['id'] : 0;
		$v  = Videos::get( $id );
		if ( ! $v ) {
			self::back( 'videos', array(), 'error', __( 'This video was not found.', 'aluleth-video' ) );
		}
		if ( 'file' === $v['source'] && $v['file_id'] && Storage::is_private( $v['file_id'] ) && ! Storage::used_elsewhere( $v['file_id'], $id ) ) {
			Storage::release( $v['file_id'] );
		}
		wp_delete_post( $id, true );
		Stats::forget( $id );
		/* translators: %s: title */
		self::back( 'videos', array(), 'ok', sprintf( __( '%s is deleted. Its file is back in the media library.', 'aluleth-video' ), $v['title'] ) );
	}

	/**
	 * Action: settings.
	 *
	 * @return void
	 */
	public static function do_settings() {
		$p = self::guard( 'settings' );
		Settings::save(
			array(
				'accent'       => isset( $p['accent'] ) ? (string) $p['accent'] : '',
				'logo_id'      => isset( $p['logo_id'] ) ? (int) $p['logo_id'] : 0,
				'logo_link'    => self::posted_url( $p, 'logo_link' ),
				'speeds'       => isset( $p['speeds'] ) ? (string) $p['speeds'] : '',
				'sticky'       => ! empty( $p['sticky'] ),
				'keyboard'     => ! empty( $p['keyboard'] ),
				'no_menu'      => ! empty( $p['no_menu'] ),
				'protect'      => ! empty( $p['protect'] ),
				'link_minutes' => isset( $p['link_minutes'] ) ? (int) $p['link_minutes'] : 240,
				'sendfile'     => isset( $p['sendfile'] ) ? (string) $p['sendfile'] : 'php',
				'stats'        => ! empty( $p['stats'] ),
				'stats_days'   => isset( $p['stats_days'] ) ? (int) $p['stats_days'] : 365,
			)
		);
		/**
		 * Settings saved (Pro saves its own). The capability and the nonce were checked.
		 *
		 * @param array $p Posted fields, already cleaned by guard() (addresses with esc_url_raw(), other values with sanitize_textarea_field()).
		 */
		do_action( 'aluleth_video/settings_saved', $p );
		self::back( 'settings', array(), 'ok', __( 'Settings saved.', 'aluleth-video' ) );
	}

	/**
	 * Action: check that the protected folder is closed to the web.
	 *
	 * @return void
	 */
	public static function do_check() {
		self::guard( 'check' );
		$state = Storage::check();
		$text  = Storage::check_text( Storage::last_check() );
		self::back( 'settings', array(), 'closed' === $state ? 'ok' : 'error', $text );
	}
}
