<?php
/**
 * What happens to files when a video is saved: a protected file goes into the protected folder (and
 * back when the protection is turned off), and a YouTube or Vimeo video without a poster gets its
 * picture copied into the media library once, so that visitors load nothing from these platforms
 * before they press play.
 *
 * @package Aluleth\Video
 */

namespace Aluleth\Video;

defined( 'ABSPATH' ) || exit;

/**
 * Files.
 */
final class Files {

	/**
	 * Brings the files of a saved video in line with its settings.
	 *
	 * @param array|null $v Video.
	 * @return true|\WP_Error
	 */
	public static function sync( $v ) {
		if ( ! $v ) {
			return true;
		}
		$r = self::place( $v );
		if ( true === $r ) {
			/**
			 * The file of a video is where it should be (protected or not). Pro prepares its stream.
			 *
			 * @param array $v Video.
			 */
			do_action( 'aluleth_video/synced', Videos::get( $v['id'] ) );
		}
		return $r;
	}

	/**
	 * Moves the file of a video, or copies its poster.
	 *
	 * @param array $v Video.
	 * @return true|\WP_Error
	 */
	private static function place( array $v ) {
		if ( 'file' === $v['source'] && $v['file_id'] ) {
			if ( $v['protect'] && Settings::get( 'protect' ) ) {
				return Storage::protect( $v['file_id'] );
			}
			if ( Storage::is_private( $v['file_id'] ) && ! Storage::used_elsewhere( $v['file_id'], $v['id'] ) ) {
				return Storage::release( $v['file_id'] );
			}
			return true;
		}
		if ( 'file' !== $v['source'] && 'url' !== $v['source'] && ! $v['poster_id'] ) {
			$poster = self::fetch_poster( $v );
			if ( $poster ) {
				$meta              = get_post_meta( $v['id'], Videos::META, true );
				$meta              = is_array( $meta ) ? $meta : array();
				$meta['poster_id'] = $poster;
				update_post_meta( $v['id'], Videos::META, $meta );
			}
		}
		return true;
	}

	/**
	 * Address of the picture of a YouTube or Vimeo video.
	 *
	 * @param array $v Video.
	 * @return string
	 */
	public static function poster_url( array $v ) {
		if ( ! in_array( $v['source'], array( 'youtube', 'vimeo' ), true ) ) {
			/**
			 * Address of the picture of a video of another source (Pro: streaming services).
			 *
			 * @param string $url Address ('' for none).
			 * @param array  $v   Video.
			 */
			return (string) apply_filters( 'aluleth_video/poster_url', '', $v );
		}
		if ( 'youtube' === $v['source'] ) {
			foreach ( array( 'maxresdefault', 'hqdefault' ) as $size ) {
				$url = 'https://i.ytimg.com/vi/' . rawurlencode( $v['remote'] ) . '/' . $size . '.jpg';
				$r   = wp_safe_remote_head( $url, array( 'timeout' => 8 ) );
				if ( ! is_wp_error( $r ) && 200 === (int) wp_remote_retrieve_response_code( $r ) ) {
					return $url;
				}
			}
			return '';
		}
		$parts = explode( ':', (string) $v['remote'] );
		$page  = 'https://vimeo.com/' . rawurlencode( $parts[0] ) . ( isset( $parts[1] ) ? '/' . rawurlencode( $parts[1] ) : '' );
		$r     = wp_safe_remote_get( 'https://vimeo.com/api/oembed.json?width=1280&url=' . rawurlencode( $page ), array( 'timeout' => 8 ) );
		if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) {
			return '';
		}
		$d = json_decode( (string) wp_remote_retrieve_body( $r ), true );
		return isset( $d['thumbnail_url'] ) && wp_http_validate_url( (string) $d['thumbnail_url'] ) ? (string) $d['thumbnail_url'] : '';
	}

	/**
	 * Copies the picture into the media library.
	 *
	 * @param array $v Video.
	 * @return int Attachment (0 when it could not be copied).
	 */
	public static function fetch_poster( array $v ) {
		$url = self::poster_url( $v );
		if ( '' === $url ) {
			return 0;
		}
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$tmp = download_url( $url, 15 );
		if ( is_wp_error( $tmp ) ) {
			return 0;
		}
		$file = array(
			'name'     => sanitize_file_name( $v['source'] . '-' . strtok( (string) $v['remote'], ':' ) . '.jpg' ),
			'tmp_name' => $tmp,
		);
		$id   = media_handle_sideload( $file, 0, $v['title'] );
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $tmp );
			return 0;
		}
		update_post_meta( $id, '_wp_attachment_image_alt', $v['title'] );
		return (int) $id;
	}
}
