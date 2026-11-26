<?php
/**
 * Streaming of protected files. The page holds no address of the file: when the play button is
 * pressed, the player asks for a short-lived link (admin-ajax "aluleth_video_source"), given only to a
 * person allowed to watch, and tied to a cookie of this browser. The link is a REST route that sends
 * the file in pieces (HTTP ranges), refuses to be opened as a page or from another site, and never
 * offers it as a download.
 *
 * This stops the easy ways to save or share a video. Nothing in a browser can stop a screen
 * recording.
 *
 * @package Aluleth\Video
 */

namespace Aluleth\Video;

defined( 'ABSPATH' ) || exit;

/**
 * Stream.
 */
final class Stream {

	/**
	 * Cookie that ties the links to this browser.
	 */
	const COOKIE = 'alvid_s';

	/**
	 * Largest piece sent in one answer (the player asks for the next one).
	 */
	const PIECE = 4194304;

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function hooks() {
		add_action( 'wp_ajax_aluleth_video_source', array( __CLASS__, 'source' ) );
		add_action( 'wp_ajax_nopriv_aluleth_video_source', array( __CLASS__, 'source' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'route' ) );
	}

	/**
	 * The REST route.
	 *
	 * @return void
	 */
	public static function route() {
		register_rest_route(
			'aluleth-video/v1',
			'/stream/(?P<id>\d+)',
			array(
				'methods'             => array( 'GET', 'HEAD' ),
				'callback'            => array( __CLASS__, 'serve' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'id' => array( 'sanitize_callback' => 'absint' ),
					't'  => array( 'sanitize_callback' => 'sanitize_text_field' ),
				),
			)
		);
	}

	/**
	 * The browser's id (cookie), created when missing.
	 *
	 * @param bool $create Create it.
	 * @return string
	 */
	public static function browser( $create = false ) {
		$c = isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_key( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '';
		if ( preg_match( '/^[a-z0-9]{32}$/', $c ) ) {
			return $c;
		}
		if ( ! $create ) {
			return '';
		}
		$c = strtolower( wp_generate_password( 32, false, false ) );
		/**
		 * Whether the browser cookie must also work inside a frame on another site (Pro embeds). It is
		 * then sent with SameSite=None and Partitioned, on HTTPS only.
		 *
		 * @param bool $cross Cross-site.
		 */
		$cross = is_ssl() && apply_filters( 'aluleth_video/cookie_cross_site', false );
		if ( $cross && ! headers_sent() ) {
			header( 'Set-Cookie: ' . self::COOKIE . '=' . $c . '; Path=' . ( COOKIEPATH ? COOKIEPATH : '/' ) . ( COOKIE_DOMAIN ? '; Domain=' . COOKIE_DOMAIN : '' ) . '; Secure; HttpOnly; SameSite=None; Partitioned', false );
		} elseif ( ! headers_sent() ) {
			setcookie(
				self::COOKIE,
				$c,
				array(
					'expires'  => 0,
					'path'     => COOKIEPATH ? COOKIEPATH : '/',
					'domain'   => COOKIE_DOMAIN,
					'secure'   => is_ssl(),
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
		}
		$_COOKIE[ self::COOKIE ] = $c;
		return $c;
	}

	/**
	 * A link to the file of a video, for this person and this browser.
	 *
	 * @param int    $id      Video.
	 * @param int    $user_id User.
	 * @param string $browser Browser id.
	 * @param int    $expires Unix time ('' = now + the setting).
	 * @return string
	 */
	public static function link( $id, $user_id, $browser, $expires = 0 ) {
		return add_query_arg( 't', self::token( $id, $user_id, $browser, $expires ), rest_url( 'aluleth-video/v1/stream/' . (int) $id ) );
	}

	/**
	 * Short-lived token of a video for a user and a browser (read() checks it).
	 *
	 * @param int    $id      Video.
	 * @param int    $user_id User (0 for a visitor).
	 * @param string $browser Browser id.
	 * @param int    $expires Timestamp (0 for the setting).
	 * @return string
	 */
	public static function token( $id, $user_id, $browser, $expires = 0 ) {
		$expires = $expires ? (int) $expires : time() + 60 * (int) Settings::get( 'link_minutes' );
		$payload = (int) $id . '.' . $expires . '.' . (int) $user_id;
		return rtrim( strtr( base64_encode( $payload ), '+/', '-_' ), '=' ) . '.' . self::sign( $payload, $browser ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Signature of a link.
	 *
	 * @param string $payload id.expires.user.
	 * @param string $browser Browser id.
	 * @return string
	 */
	private static function sign( $payload, $browser ) {
		return substr( hash_hmac( 'sha256', $payload . '|' . $browser, wp_salt( 'auth' ) . 'aluleth-video' ), 0, 32 );
	}

	/**
	 * Reads a link: video and user, or an error.
	 *
	 * @param int    $id      Video of the address.
	 * @param string $token   Token.
	 * @param string $browser Browser id.
	 * @return array|\WP_Error id, user.
	 */
	public static function read( $id, $token, $browser ) {
		$parts = explode( '.', (string) $token );
		if ( 2 !== count( $parts ) || '' === $browser ) {
			return new \WP_Error( 'aluleth_video_link', 'Not allowed.', array( 'status' => 403 ) );
		}
		$payload = base64_decode( strtr( $parts[0], '-_', '+/' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( ! $payload || ! preg_match( '/^(\d+)\.(\d+)\.(\d+)$/', $payload, $m ) || ! hash_equals( self::sign( $payload, $browser ), $parts[1] ) ) {
			return new \WP_Error( 'aluleth_video_link', 'Not allowed.', array( 'status' => 403 ) );
		}
		if ( (int) $m[1] !== (int) $id ) {
			return new \WP_Error( 'aluleth_video_link', 'Not allowed.', array( 'status' => 403 ) );
		}
		if ( (int) $m[2] < time() ) {
			return new \WP_Error( 'aluleth_video_expired', 'This link has expired.', array( 'status' => 410 ) );
		}
		return array(
			'id'   => (int) $m[1],
			'user' => (int) $m[3],
		);
	}

	/**
	 * Admin-ajax: a fresh link for the player.
	 *
	 * @return void
	 */
	public static function source() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- public and read-only; the answer depends on who asks.
		$id    = isset( $_POST['video'] ) ? absint( $_POST['video'] ) : 0;
		$video = $id ? Videos::get( $id ) : null;
		nocache_headers();
		if ( ! $video || ! Videos::published( $video ) || ! Videos::streamed( $video ) ) {
			wp_send_json_error( array( 'message' => __( 'This video is not available.', 'aluleth-video' ) ), 404 );
		}
		if ( ! Videos::can_watch( $video, get_current_user_id() ) ) {
			wp_send_json_error( array( 'message' => self::denied_text( $video ) ), 403 );
		}
		$browser = self::browser( true );
		$data    = array(
			'src'  => '',
			'type' => '',
		);
		if ( 'file' === $video['source'] ) {
			$data = array(
				'src'  => self::link( $id, get_current_user_id(), $browser ),
				'type' => (string) get_post_mime_type( $video['file_id'] ),
			);
		}
		/**
		 * The answer that starts a protected video (Pro adds the watermark and the HLS key).
		 *
		 * @param array $data    src, type.
		 * @param array $video   Video.
		 * @param int   $user_id User.
		 */
		$data = apply_filters( 'aluleth_video/source', $data, $video, get_current_user_id() );
		if ( is_wp_error( $data ) ) {
			wp_send_json_error( array( 'message' => $data->get_error_message() ), 403 );
		}
		if ( empty( $data['src'] ) ) {
			wp_send_json_error( array( 'message' => __( 'This video is not available.', 'aluleth-video' ) ), 404 );
		}
		wp_send_json_success( $data );
	}

	/**
	 * Text shown to a person who may not watch.
	 *
	 * @param array $video Video.
	 * @return string
	 */
	public static function denied_text( array $video ) {
		if ( '' !== $video['denied'] ) {
			return $video['denied'];
		}
		$text = is_user_logged_in() ? __( 'This video is for members only.', 'aluleth-video' ) : __( 'Log in to watch this video.', 'aluleth-video' );
		/**
		 * Text for a person who may not watch, when the video has none of its own (Pro: buyers).
		 *
		 * @param string $text  Text.
		 * @param array  $video Video.
		 */
		return (string) apply_filters( 'aluleth_video/denied_text', $text, $video );
	}

	/**
	 * Whether the request comes from a video or audio element of this site (not a page opened in a
	 * tab, not another site).
	 *
	 * @return bool
	 */
	public static function from_player() {
		$dest = isset( $_SERVER['HTTP_SEC_FETCH_DEST'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_SEC_FETCH_DEST'] ) ) ) : '';
		if ( in_array( $dest, array( 'document', 'iframe', 'frame', 'embed', 'object' ), true ) ) {
			return false;
		}
		$site = isset( $_SERVER['HTTP_SEC_FETCH_SITE'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_SEC_FETCH_SITE'] ) ) ) : '';
		if ( 'cross-site' === $site ) {
			return false;
		}
		$ref = isset( $_SERVER['HTTP_REFERER'] ) ? (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ), PHP_URL_HOST ) : '';
		if ( '' !== $ref && strtolower( $ref ) !== strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Parses a Range header.
	 *
	 * @param string $header Header.
	 * @param int    $size   File size.
	 * @return array|null|false [ start, end ], null = whole file, false = not satisfiable.
	 */
	public static function range( $header, $size ) {
		if ( '' === $header ) {
			return null;
		}
		if ( ! preg_match( '/^bytes=(\d*)-(\d*)$/', trim( $header ), $m ) || ( '' === $m[1] && '' === $m[2] ) ) {
			return null;
		}
		if ( '' === $m[1] ) {
			$start = max( 0, $size - (int) $m[2] );
			$end   = $size - 1;
		} else {
			$start = (int) $m[1];
			$end   = '' === $m[2] ? $size - 1 : min( (int) $m[2], $size - 1 );
		}
		if ( $start >= $size || $start > $end ) {
			return false;
		}
		return array( $start, $end );
	}

	/**
	 * REST: sends the file.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_Error|void
	 */
	public static function serve( $request ) {
		$id = self::route_id( $request );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$read = self::read( $id, (string) $request->get_param( 't' ), self::browser() );
		if ( is_wp_error( $read ) ) {
			return $read;
		}
		if ( ! self::from_player() ) {
			return new \WP_Error( 'aluleth_video_place', 'Not allowed.', array( 'status' => 403 ) );
		}
		$video = Videos::get( $id );
		// The same rules as when the link was given: published, and the person may still watch it.
		$path = $video && Videos::published( $video ) && Videos::streamed( $video ) && Videos::can_watch( $video, $read['user'] ) ? get_attached_file( $video['file_id'] ) : '';
		if ( ! $path || ! is_file( $path ) || ! is_readable( $path ) ) {
			return new \WP_Error( 'aluleth_video_file', 'Not found.', array( 'status' => 404 ) );
		}
		/**
		 * Last check before a protected file is sent (Pro: devices playing at once).
		 *
		 * @param true|\WP_Error $ok    Ok.
		 * @param array          $video Video.
		 * @param int            $user  User the link was made for.
		 */
		$ok = apply_filters( 'aluleth_video/stream_allowed', true, $video, $read['user'] );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		self::send( $path, (string) get_post_mime_type( $video['file_id'] ), 'HEAD' === $request->get_method() );
		exit;
	}

	/**
	 * The video of a request, from the address of the route only: a query or body that names a video
	 * too is refused.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return int|\WP_Error
	 */
	public static function route_id( $request ) {
		foreach ( array( $request->get_query_params(), $request->get_body_params(), (array) $request->get_json_params() ) as $extra ) {
			if ( isset( $extra['id'] ) ) {
				return new \WP_Error( 'aluleth_video_request', 'Bad request.', array( 'status' => 400 ) );
			}
		}
		$url = $request->get_url_params();
		$id  = isset( $url['id'] ) && is_scalar( $url['id'] ) ? (string) $url['id'] : '';
		if ( ! preg_match( '/^[1-9]\d{0,19}$/', $id ) ) {
			return new \WP_Error( 'aluleth_video_file', 'Not found.', array( 'status' => 404 ) );
		}
		return (int) $id;
	}

	/**
	 * Sends a file with HTTP ranges, or hands it to the web server.
	 *
	 * @param string $path Path.
	 * @param string $mime Type.
	 * @param bool   $head Headers only.
	 * @return void
	 */
	public static function send( $path, $mime, $head = false ) {
		$size = (int) filesize( $path );
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		header_remove( 'Content-Type' );
		header( 'Content-Type: ' . ( '' !== $mime ? $mime : 'application/octet-stream' ) );
		header( 'Content-Disposition: inline' );
		header( 'Cache-Control: private, no-store, max-age=0' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Accept-Ranges: bytes' );
		$mode = (string) Settings::get( 'sendfile' );
		if ( 'x-sendfile' === $mode ) {
			header( 'X-Sendfile: ' . $path );
			return;
		}
		if ( 'x-accel' === $mode ) {
			header( 'X-Accel-Redirect: /aluleth-video-internal/' . rawurlencode( basename( $path ) ) );
			return;
		}
		$range = self::range( isset( $_SERVER['HTTP_RANGE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_RANGE'] ) ) : '', $size );
		if ( false === $range ) {
			status_header( 416 );
			header( 'Content-Range: bytes */' . $size );
			return;
		}
		if ( null === $range ) {
			$start = 0;
			$end   = $size - 1;
			status_header( 200 );
		} else {
			list( $start, $end ) = $range;
			$end                 = min( $end, $start + self::PIECE - 1 );
			status_header( 206 );
			header( 'Content-Range: bytes ' . $start . '-' . $end . '/' . $size );
		}
		$length = $end - $start + 1;
		header( 'Content-Length: ' . $length );
		if ( $head ) {
			return;
		}
		$fh = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! $fh ) {
			return;
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- long files are sent in one request.
		}
		fseek( $fh, $start );
		$left = $length;
		while ( $left > 0 && ! feof( $fh ) && ! connection_aborted() ) {
			$chunk = fread( $fh, (int) min( 262144, $left ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
			if ( false === $chunk || '' === $chunk ) {
				break;
			}
			echo $chunk; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary file content.
			flush();
			$left -= strlen( $chunk );
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
	}
}
