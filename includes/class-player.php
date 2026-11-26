<?php
/**
 * The player on the site: the [aluleth_video] shortcode and the block draw a light frame (poster and
 * play button); the player script builds the player when it is needed. YouTube and Vimeo are loaded
 * only after the click, and protected files get their short-lived link at that moment.
 *
 * @package Aluleth\Video
 */

namespace Aluleth\Video;

defined( 'ABSPATH' ) || exit;

/**
 * Player.
 */
final class Player {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function hooks() {
		add_action( 'init', array( __CLASS__, 'register_assets' ) );
		add_shortcode( 'aluleth_video', array( __CLASS__, 'shortcode' ) );
	}

	/**
	 * Scripts and styles (loaded only on pages with a player).
	 *
	 * @return void
	 */
	public static function register_assets() {
		$url = plugins_url( 'assets/', ALULETH_VIDEO_FILE );
		wp_register_style( 'aluleth-video', $url . 'player.css', array(), ALULETH_VIDEO_VERSION );
		wp_register_script( 'aluleth-video-hls', $url . 'vendor/hls.light.min.js', array(), '1.6.2', true );
		wp_register_script(
			'aluleth-video',
			$url . 'player.js',
			array(),
			ALULETH_VIDEO_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_localize_script(
			'aluleth-video',
			'alulethVideo',
			array(
				'ajax' => admin_url( 'admin-ajax.php' ),
				// Signed-in viewers send the REST code, so their views are theirs (privacy tools, Pro).
				'beat' => is_user_logged_in() ? add_query_arg( '_wpnonce', wp_create_nonce( 'wp_rest' ), rest_url( 'aluleth-video/v1/beat' ) ) : rest_url( 'aluleth-video/v1/beat' ),
				'hls'  => $url . 'vendor/hls.light.min.js?ver=1.6.2',
				'i18n' => array(
					'play'       => __( 'Play', 'aluleth-video' ),
					'pause'      => __( 'Pause', 'aluleth-video' ),
					'mute'       => __( 'Mute', 'aluleth-video' ),
					'unmute'     => __( 'Unmute', 'aluleth-video' ),
					'volume'     => __( 'Volume', 'aluleth-video' ),
					'seek'       => __( 'Seek', 'aluleth-video' ),
					'speed'      => __( 'Speed', 'aluleth-video' ),
					'normal'     => __( 'Normal', 'aluleth-video' ),
					'captions'   => __( 'Subtitles', 'aluleth-video' ),
					'off'        => __( 'Off', 'aluleth-video' ),
					'chapters'   => __( 'Chapters', 'aluleth-video' ),
					'pip'        => __( 'Picture in picture', 'aluleth-video' ),
					'fullscreen' => __( 'Full screen', 'aluleth-video' ),
					'exitFull'   => __( 'Exit full screen', 'aluleth-video' ),
					'settings'   => __( 'Settings', 'aluleth-video' ),
					'close'      => __( 'Close', 'aluleth-video' ),
					'back10'     => __( 'Back 10 seconds', 'aluleth-video' ),
					'fwd10'      => __( 'Forward 10 seconds', 'aluleth-video' ),
					'error'      => __( 'The video could not be played.', 'aluleth-video' ),
					'expired'    => __( 'The video was paused for too long. Press play again.', 'aluleth-video' ),
					'loading'    => __( 'Loading', 'aluleth-video' ),
				),
			)
		);
	}

	/**
	 * Shortcode [aluleth_video id="12"].
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'id'    => 0,
				'width' => '',
			),
			$atts,
			'aluleth_video'
		);
		return self::render( (int) $atts['id'], array( 'width' => $atts['width'] ) );
	}

	/**
	 * Options of the player for a video, as the script reads them.
	 *
	 * @param array $v Video.
	 * @return array
	 */
	public static function config( array $v ) {
		$sticky = 'default' === $v['sticky'] ? (bool) Settings::get( 'sticky' ) : 'on' === $v['sticky'];
		$c      = array(
			'id'       => $v['id'],
			'title'    => $v['title'],
			'kind'     => $v['kind'],
			'source'   => $v['source'],
			'autoplay' => (bool) $v['autoplay'],
			'muted'    => (bool) ( $v['muted'] || $v['autoplay'] ),
			'loop'     => (bool) $v['loop'],
			'start'    => (int) $v['start'],
			'sticky'   => 'video' === $v['kind'] && $sticky,
			'keyboard' => (bool) Settings::get( 'keyboard' ),
			'noMenu'   => (bool) Settings::get( 'no_menu' ),
			'speeds'   => array_values( array_map( 'floatval', (array) Settings::get( 'speeds' ) ) ),
			'chapters' => Videos::chapters( $v['chapters'] ),
			'tracks'   => array(),
			'stats'    => (bool) Settings::get( 'stats' ),
			/**
			 * Whether the player sends where the viewer is even when the statistics are off: Pro, for
			 * signed-in viewers (where they stopped, lessons of courses).
			 *
			 * @param bool  $beats   Send beats.
			 * @param array $v       Video.
			 * @param int   $user_id User.
			 */
			'beats'    => (bool) Settings::get( 'stats' ) || (bool) apply_filters( 'aluleth_video/track_progress', false, $v, get_current_user_id() ),
			'bt'       => Stats::ticket( $v['id'], get_current_user_id() ),
			'page'     => (int) get_queried_object_id(),
		);
		if ( 'youtube' === $v['source'] || 'vimeo' === $v['source'] ) {
			$c['remote'] = $v['remote'];
		} elseif ( 'url' === $v['source'] ) {
			$c['src']  = $v['url'];
			$c['type'] = preg_match( '/\.m3u8(\?|$)/i', $v['url'] ) ? 'hls' : '';
		} elseif ( Videos::streamed( $v ) ) {
			$c['streamed'] = true;
		} else {
			$c['src']  = (string) wp_get_attachment_url( $v['file_id'] );
			$c['type'] = (string) get_post_mime_type( $v['file_id'] );
		}
		foreach ( (array) $v['tracks'] as $t ) {
			$src = wp_get_attachment_url( (int) $t['id'] );
			if ( $src ) {
				$c['tracks'][] = array(
					'src'   => $src,
					'lang'  => $t['lang'],
					'label' => $t['label'],
				);
			}
		}
		$logo = (int) Settings::get( 'logo_id' );
		if ( $logo && wp_get_attachment_image_url( $logo, 'medium' ) ) {
			$c['logo'] = array(
				'src'  => wp_get_attachment_image_url( $logo, 'medium' ),
				'link' => (string) Settings::get( 'logo_link' ),
			);
		}
		/**
		 * Options of the player (Pro adds its own).
		 *
		 * @param array $c Options.
		 * @param array $v Video.
		 */
		return (array) apply_filters( 'aluleth_video/player_config', $c, $v );
	}

	/**
	 * HTML of a player.
	 *
	 * @param int   $id   Video.
	 * @param array $args width (CSS max width).
	 * @return string
	 */
	public static function render( $id, array $args = array() ) {
		$v = $id ? Videos::get( $id ) : null;
		if ( ! $v || 'publish' !== $v['status'] ) {
			return current_user_can( 'edit_posts' ) ? '<p class="alvid-missing">' . esc_html__( 'This video was not found. Choose another one in the block or shortcode.', 'aluleth-video' ) . '</p>' : '';
		}
		wp_enqueue_style( 'aluleth-video' );
		wp_enqueue_script( 'aluleth-video' );
		$allowed = Videos::can_watch( $v, get_current_user_id() );
		$ratio   = 'auto' === $v['ratio'] ? '16 / 9' : str_replace( ':', ' / ', $v['ratio'] );
		$style   = '--alvid-accent:' . (string) Settings::get( 'accent' ) . ';--alvid-ratio:' . $ratio . ';';
		$width   = isset( $args['width'] ) ? trim( (string) $args['width'] ) : '';
		if ( '' !== $width && preg_match( '/^\d{2,4}(px|%|rem|em|vw)?$/', $width ) ) {
			$style .= 'max-width:' . ( ctype_digit( $width ) ? $width . 'px' : $width ) . ';';
		}
		$poster = $v['poster_id'] ? wp_get_attachment_image(
			(int) $v['poster_id'],
			'large',
			false,
			array(
				'class'    => 'alvid__poster',
				'alt'      => '',
				'loading'  => 'lazy',
				'decoding' => 'async',
			)
		) : '';
		$class  = 'alvid alvid--' . ( 'audio' === $v['kind'] ? 'audio' : 'video' ) . ( $allowed ? '' : ' alvid--denied' ) . ( $poster ? '' : ' alvid--noposter' );
		$out    = '<figure class="' . esc_attr( $class ) . '" style="' . esc_attr( $style ) . '"' . ( $allowed ? ' data-alvid="' . esc_attr( wp_json_encode( self::config( $v ) ) ) . '"' : '' ) . '>';
		if ( 'audio' === $v['kind'] ) {
			$out .= '<div class="alvid__bar">' . ( $poster ? '<span class="alvid__cover">' . $poster . '</span>' : '' ) . '<span class="alvid__title">' . esc_html( $v['title'] ) . '</span>';
			$out .= $allowed ? '<button type="button" class="alvid__big alvid__big--audio" aria-label="' . esc_attr( sprintf( /* translators: %s: title */ __( 'Play: %s', 'aluleth-video' ), $v['title'] ) ) . '"><span aria-hidden="true"></span></button>' : '';
			$out .= '</div>';
		} else {
			$out .= '<div class="alvid__stage">' . $poster;
			if ( $allowed ) {
				$out .= '<button type="button" class="alvid__big" aria-label="' . esc_attr( sprintf( /* translators: %s: title */ __( 'Play: %s', 'aluleth-video' ), $v['title'] ) ) . '"><span aria-hidden="true"></span></button>';
				if ( ! $poster ) {
					$out .= '<span class="alvid__name">' . esc_html( $v['title'] ) . '</span>';
				}
				if ( 'youtube' === $v['source'] || 'vimeo' === $v['source'] ) {
					/* translators: %s: name of the platform (YouTube, Vimeo) */
					$out .= '<p class="alvid__note">' . esc_html( sprintf( __( 'Playing loads the video from %s.', 'aluleth-video' ), 'youtube' === $v['source'] ? 'YouTube' : 'Vimeo' ) ) . '</p>';
				}
			}
			$out .= '</div>';
		}
		if ( ! $allowed ) {
			$text  = Stream::denied_text( $v );
			$login = is_user_logged_in() ? '' : ' <a href="' . esc_url( wp_login_url( get_permalink() ? get_permalink() : home_url( '/' ) ) ) . '">' . esc_html__( 'Log in', 'aluleth-video' ) . '</a>';
			/**
			 * More in the box of a person who may not watch (Pro: a buy button). Markup, escaped.
			 *
			 * @param string $more Markup.
			 * @param array  $v    Video.
			 */
			$more = (string) apply_filters( 'aluleth_video/denied_more', '', $v );
			$out .= '<div class="alvid__denied" role="note"><p>' . esc_html( $text ) . $login . '</p>' . wp_kses_post( $more ) . '</div>';
		}
		$out .= '</figure>';
		return $out;
	}
}
