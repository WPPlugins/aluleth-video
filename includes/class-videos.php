<?php
/**
 * Videos: a private post type (aluleth_video) whose settings are one post meta. A video plays a file
 * of the media library, a YouTube or Vimeo video, or an address (MP4, WebM, HLS .m3u8, MP3…).
 *
 * @package Aluleth\Video
 */

namespace Aluleth\Video;

defined( 'ABSPATH' ) || exit;

/**
 * Videos.
 */
final class Videos {

	/**
	 * Post type.
	 */
	const TYPE = 'aluleth_video';

	/**
	 * Settings of a video.
	 */
	const META = '_aluleth_video';

	/**
	 * Registers the post type.
	 *
	 * @return void
	 */
	public static function register() {
		register_post_type(
			self::TYPE,
			array(
				'label'           => __( 'Videos', 'aluleth-video' ),
				'public'          => false,
				'show_ui'         => false,
				'show_in_rest'    => false,
				'rewrite'         => false,
				'query_var'       => false,
				'supports'        => array( 'title' ),
				'capability_type' => 'post',
				'map_meta_cap'    => true,
			)
		);
	}

	/**
	 * Defaults of a video.
	 *
	 * @return array
	 */
	public static function defaults() {
		$d = array(
			'source'    => 'file',
			'file_id'   => 0,
			'url'       => '',
			'remote'    => '',
			'kind'      => 'video',
			'poster_id' => 0,
			'chapters'  => '',
			'tracks'    => array(),
			'ratio'     => 'auto',
			'autoplay'  => false,
			'muted'     => false,
			'loop'      => false,
			'start'     => 0,
			'sticky'    => 'default',
			'access'    => 'all',
			'roles'     => array(),
			'levels'    => array(),
			'denied'    => '',
			'protect'   => true,
			'duration'  => 0,
		);
		/**
		 * Defaults of a video (Pro adds its own fields).
		 *
		 * @param array $d Defaults.
		 */
		return (array) apply_filters( 'aluleth_video/defaults', $d );
	}

	/**
	 * One video, or null.
	 *
	 * @param int $id Video.
	 * @return array|null
	 */
	public static function get( $id ) {
		$post = get_post( (int) $id );
		if ( ! $post || self::TYPE !== $post->post_type || 'trash' === $post->post_status ) {
			return null;
		}
		$meta          = get_post_meta( $post->ID, self::META, true );
		$v             = array_merge( self::defaults(), is_array( $meta ) ? $meta : array() );
		$v['id']       = (int) $post->ID;
		$v['title']    = $post->post_title;
		$v['status']   = $post->post_status;
		$v['modified'] = $post->post_modified_gmt;
		return $v;
	}

	/**
	 * Videos, newest first.
	 *
	 * @param array $args search, number, offset.
	 * @return array[]
	 */
	public static function all( array $args = array() ) {
		$q   = array(
			'post_type'      => self::TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => isset( $args['number'] ) ? (int) $args['number'] : 200,
			'offset'         => isset( $args['offset'] ) ? (int) $args['offset'] : 0,
			'orderby'        => 'date',
			'order'          => 'DESC',
			's'              => isset( $args['search'] ) ? (string) $args['search'] : '',
			'no_found_rows'  => true,
			'fields'         => 'ids',
		);
		$out = array();
		foreach ( get_posts( $q ) as $id ) {
			$v = self::get( $id );
			if ( $v ) {
				$out[] = $v;
			}
		}
		return $out;
	}

	/**
	 * Number of videos.
	 *
	 * @return int
	 */
	public static function count() {
		$c = wp_count_posts( self::TYPE );
		return isset( $c->publish ) ? (int) $c->publish : 0;
	}

	/**
	 * Saves a video (new when $id is 0).
	 *
	 * @param int   $id   Video.
	 * @param array $data Fields (see defaults(), plus title).
	 * @return int|\WP_Error Video id.
	 */
	public static function save( $id, array $data ) {
		$old   = $id ? self::get( $id ) : null;
		$v     = array_merge( $old ? $old : self::defaults(), self::clean( $data ) );
		$title = isset( $data['title'] ) ? sanitize_text_field( (string) $data['title'] ) : ( $old ? $old['title'] : '' );
		if ( 'file' === $v['source'] && ! $v['file_id'] ) {
			return new \WP_Error( 'aluleth_video_source', __( 'Choose a video or audio file of the media library.', 'aluleth-video' ) );
		}
		if ( in_array( $v['source'], array( 'youtube', 'vimeo' ), true ) && '' === $v['remote'] ) {
			return new \WP_Error( 'aluleth_video_source', __( 'This YouTube or Vimeo address was not recognised.', 'aluleth-video' ) );
		}
		if ( 'url' === $v['source'] && '' === $v['url'] ) {
			return new \WP_Error( 'aluleth_video_source', __( 'Enter the address of the video.', 'aluleth-video' ) );
		}
		/**
		 * Checks a video before it is saved (Pro checks its streaming services).
		 *
		 * @param \WP_Error|null $error Error, or null.
		 * @param array          $v     Video.
		 */
		$error = apply_filters( 'aluleth_video/check', null, $v );
		if ( is_wp_error( $error ) ) {
			return $error;
		}
		if ( 'file' === $v['source'] ) {
			$mime = (string) get_post_mime_type( $v['file_id'] );
			if ( 0 !== strpos( $mime, 'video/' ) && 0 !== strpos( $mime, 'audio/' ) ) {
				return new \WP_Error( 'aluleth_video_source', __( 'This file is not a video or audio file.', 'aluleth-video' ) );
			}
			$v['kind']     = 0 === strpos( $mime, 'audio/' ) ? 'audio' : 'video';
			$meta          = wp_get_attachment_metadata( $v['file_id'] );
			$v['duration'] = isset( $meta['length'] ) ? (int) $meta['length'] : 0;
			if ( '' === $title ) {
				$title = get_the_title( $v['file_id'] );
			}
		} elseif ( 'url' === $v['source'] ) {
			$v['kind'] = preg_match( '/\.(mp3|m4a|aac|ogg|oga|wav|flac)(\?|$)/i', $v['url'] ) ? 'audio' : 'video';
		} else {
			$v['kind'] = 'video';
		}
		if ( '' === $title ) {
			$title = __( 'Untitled video', 'aluleth-video' );
		}
		$postarr = array(
			'post_type'   => self::TYPE,
			'post_status' => 'publish',
			'post_title'  => $title,
		);
		if ( $old ) {
			$postarr['ID'] = $old['id'];
			$id            = wp_update_post( $postarr, true );
		} else {
			$id = wp_insert_post( $postarr, true );
		}
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		unset( $v['id'], $v['title'], $v['status'], $v['modified'] );
		update_post_meta( (int) $id, self::META, $v );
		/**
		 * A video was saved.
		 *
		 * @param int   $id  Video.
		 * @param array $old Old video (null when new).
		 */
		do_action( 'aluleth_video/saved', (int) $id, $old );
		return (int) $id;
	}

	/**
	 * Cleans posted fields.
	 *
	 * @param array $d Fields.
	 * @return array
	 */
	private static function clean( array $d ) {
		$out = array();
		if ( isset( $d['address'] ) && '' !== trim( (string) $d['address'] ) ) {
			$p = self::parse( (string) $d['address'] );
			if ( $p ) {
				$out = array_merge( $out, $p );
			} else {
				$out['source'] = 'url';
				$out['url']    = '';
			}
		}
		if ( isset( $d['source'] ) && in_array( $d['source'], self::sources(), true ) && ! isset( $out['source'] ) ) {
			$out['source'] = $d['source'];
		}
		foreach ( array( 'file_id', 'poster_id', 'start' ) as $k ) {
			if ( isset( $d[ $k ] ) ) {
				$out[ $k ] = max( 0, (int) $d[ $k ] );
			}
		}
		foreach ( array( 'autoplay', 'muted', 'loop', 'protect' ) as $k ) {
			if ( array_key_exists( $k, $d ) ) {
				$out[ $k ] = (bool) $d[ $k ];
			}
		}
		if ( isset( $d['chapters'] ) ) {
			$out['chapters'] = sanitize_textarea_field( (string) $d['chapters'] );
		}
		if ( isset( $d['ratio'] ) ) {
			$out['ratio'] = in_array( $d['ratio'], array( 'auto', '16:9', '4:3', '1:1', '9:16', '21:9' ), true ) ? $d['ratio'] : 'auto';
		}
		if ( isset( $d['sticky'] ) ) {
			$out['sticky'] = in_array( $d['sticky'], array( 'default', 'on', 'off' ), true ) ? $d['sticky'] : 'default';
		}
		if ( isset( $d['access'] ) ) {
			/**
			 * Kinds of "Who may watch" (Pro: buyers of a product).
			 *
			 * @param string[] $modes Modes.
			 */
			$modes         = array_merge( array( 'all', 'users', 'roles', 'levels' ), (array) apply_filters( 'aluleth_video/access_modes', array() ) );
			$out['access'] = in_array( $d['access'], $modes, true ) ? $d['access'] : 'all';
		}
		if ( isset( $d['roles'] ) ) {
			$roles        = array_keys( wp_roles()->get_names() );
			$out['roles'] = array_values( array_intersect( array_map( 'sanitize_key', (array) $d['roles'] ), $roles ) );
		}
		if ( isset( $d['levels'] ) ) {
			$out['levels'] = array_values( array_filter( array_map( 'intval', (array) $d['levels'] ) ) );
		}
		if ( isset( $d['denied'] ) ) {
			$out['denied'] = mb_substr( sanitize_textarea_field( (string) $d['denied'] ), 0, 500 );
		}
		if ( isset( $d['tracks'] ) && is_array( $d['tracks'] ) ) {
			$tracks = array();
			foreach ( $d['tracks'] as $t ) {
				$fid = isset( $t['id'] ) ? (int) $t['id'] : 0;
				if ( ! $fid || ! preg_match( '/\.vtt$/i', (string) get_attached_file( $fid ) ) ) {
					continue;
				}
				$lang     = isset( $t['lang'] ) ? strtolower( preg_replace( '/[^A-Za-z-]/', '', (string) $t['lang'] ) ) : '';
				$label    = isset( $t['label'] ) ? sanitize_text_field( (string) $t['label'] ) : '';
				$tracks[] = array(
					'id'    => $fid,
					'lang'  => substr( '' !== $lang ? $lang : 'en', 0, 10 ),
					'label' => '' !== $label ? mb_substr( $label, 0, 40 ) : strtoupper( '' !== $lang ? $lang : 'en' ),
				);
			}
			$out['tracks'] = array_slice( $tracks, 0, 10 );
		}
		/**
		 * Cleaned fields of a video (Pro cleans its own).
		 *
		 * @param array $out Cleaned fields.
		 * @param array $d   Fields as given.
		 */
		return (array) apply_filters( 'aluleth_video/clean', $out, $d );
	}

	/**
	 * Kinds of source.
	 *
	 * @return string[]
	 */
	public static function sources() {
		/**
		 * Kinds of source of a video (Pro adds streaming services).
		 *
		 * @param string[] $sources Sources.
		 */
		return array_values( array_unique( array_merge( array( 'file', 'youtube', 'vimeo', 'url' ), (array) apply_filters( 'aluleth_video/sources', array() ) ) ) );
	}

	/**
	 * Recognises a YouTube or Vimeo address, else a direct address.
	 *
	 * @param string $address Address.
	 * @return array|null source, remote / url.
	 */
	public static function parse( $address ) {
		$address = trim( $address );
		if ( preg_match( '~(?:youtube(?:-nocookie)?\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/|v/)|youtu\.be/)([A-Za-z0-9_-]{11})~', $address, $m ) ) {
			return array(
				'source' => 'youtube',
				'remote' => $m[1],
				'url'    => '',
			);
		}
		if ( preg_match( '~vimeo\.com/(?:video/|channels/[^/]+/|groups/[^/]+/videos/|showcase/\d+/video/)?(\d{6,12})(?:/([0-9a-f]{6,20}))?~i', $address, $m ) ) {
			return array(
				'source' => 'vimeo',
				'remote' => $m[1] . ( ! empty( $m[2] ) ? ':' . $m[2] : '' ),
				'url'    => '',
			);
		}
		$url = esc_url_raw( $address, array( 'https', 'http' ) );
		if ( '' === $url || ! wp_http_validate_url( $url ) ) {
			return null;
		}
		return array(
			'source' => 'url',
			'url'    => $url,
			'remote' => '',
		);
	}

	/**
	 * Chapters from the text "0:00 Intro" (one per line, times as s, m:ss or h:mm:ss).
	 *
	 * @param string $text Text.
	 * @return array[] [ time (seconds), title ], in order.
	 */
	public static function chapters( $text ) {
		$out = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $line ) {
			if ( ! preg_match( '/^\s*(\d{1,2}(?::\d{1,2}){0,2})\s*[-–—:]?\s*(.+)$/u', $line, $m ) ) {
				continue;
			}
			$parts = array_reverse( array_map( 'intval', explode( ':', $m[1] ) ) );
			$t     = $parts[0] + ( isset( $parts[1] ) ? 60 * $parts[1] : 0 ) + ( isset( $parts[2] ) ? 3600 * $parts[2] : 0 );
			$out[] = array( $t, mb_substr( trim( $m[2] ), 0, 120 ) );
		}
		usort(
			$out,
			static function ( $a, $b ) {
				return $a[0] - $b[0];
			}
		);
		return array_slice( $out, 0, 100 );
	}

	/**
	 * Whether a person may watch a video.
	 *
	 * @param array $video   Video.
	 * @param int   $user_id User (0 = visitor).
	 * @return bool
	 */
	public static function can_watch( array $video, $user_id ) {
		$user_id = (int) $user_id;
		$ok      = true;
		if ( 'users' === $video['access'] ) {
			$ok = $user_id > 0;
		} elseif ( 'roles' === $video['access'] ) {
			$user = $user_id ? get_userdata( $user_id ) : null;
			$ok   = $user && ( array_intersect( (array) $user->roles, (array) $video['roles'] ) || user_can( $user, 'manage_options' ) );
		} elseif ( 'levels' === $video['access'] ) {
			$ok = false;
			if ( $user_id && class_exists( '\Aluleth\Membership\Members' ) ) {
				foreach ( (array) $video['levels'] as $level ) {
					if ( \Aluleth\Membership\Members::has_level( $user_id, (int) $level ) ) {
						$ok = true;
						break;
					}
				}
			}
			$ok = $ok || ( $user_id && user_can( $user_id, 'manage_options' ) );
		} elseif ( 'all' !== $video['access'] ) {
			// A kind of access of an add-on that is not running (buyers, say): closed, not open to all.
			$ok = $user_id && user_can( $user_id, 'manage_options' );
		}
		/**
		 * Whether a person may watch a video (Pro: pay per view).
		 *
		 * @param bool  $ok      May watch.
		 * @param array $video   Video.
		 * @param int   $user_id User.
		 */
		return (bool) apply_filters( 'aluleth_video/can_watch', $ok, $video, $user_id );
	}

	/**
	 * Membership levels to choose from (Aluleth Membership).
	 *
	 * @return array id => name.
	 */
	public static function levels() {
		$out = array();
		if ( class_exists( '\Aluleth\Membership\Levels' ) ) {
			foreach ( \Aluleth\Membership\Levels::all() as $id => $l ) {
				$out[ (int) $id ] = isset( $l['name'] ) ? (string) $l['name'] : '#' . (int) $id;
			}
		}
		return $out;
	}

	/**
	 * Whether a video is published. Nothing of an unpublished video plays: no link to its file or
	 * stream is given, to anyone (there is no preview of unpublished videos).
	 *
	 * @param array|null $video Video.
	 * @return bool
	 */
	public static function published( $video ) {
		return is_array( $video ) && isset( $video['status'] ) && 'publish' === $video['status'];
	}

	/**
	 * Whether the file of a video is streamed by the plugin: a protected file of the media library,
	 * and any file that is in the protected folder, even when protection was turned off since (it
	 * has no public address until it is moved back, when the video is saved).
	 *
	 * @param array $video Video.
	 * @return bool
	 */
	public static function streamed( array $video ) {
		$on = 'file' === $video['source'] && $video['file_id'] && ( ( $video['protect'] && Settings::get( 'protect' ) ) || Storage::is_private( $video['file_id'] ) );
		/**
		 * Whether the player asks the site for the address of a video when it starts (protected files,
		 * Pro streaming services).
		 *
		 * @param bool  $on    Streamed.
		 * @param array $video Video.
		 */
		return (bool) apply_filters( 'aluleth_video/streamed', (bool) $on, $video );
	}
}
