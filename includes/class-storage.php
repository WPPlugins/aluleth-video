<?php
/**
 * The protected folder: files of protected videos are moved there from the media library (their
 * library entry stays and points to the new place). The web server must refuse every direct request
 * to it; the plugin streams the files itself (Stream).
 *
 * @package Aluleth\Video
 */

namespace Aluleth\Video;

defined( 'ABSPATH' ) || exit;

/**
 * Storage.
 */
final class Storage {

	/**
	 * Option: name of the folder (random, under uploads).
	 */
	const OPTION = 'aluleth_video_dir';

	/**
	 * Option: result of the last direct-access check.
	 */
	const CHECK = 'aluleth_video_dir_check';

	/**
	 * Name of the folder under uploads.
	 *
	 * @return string
	 */
	public static function name() {
		$name = (string) get_option( self::OPTION, '' );
		if ( ! preg_match( '/^aluleth-video-private-[a-z0-9]{12}$/', $name ) ) {
			$name = 'aluleth-video-private-' . strtolower( wp_generate_password( 12, false, false ) );
			update_option( self::OPTION, $name, false );
		}
		return $name;
	}

	/**
	 * The uploads folder of the site, as WordPress gives it with wp_upload_dir().
	 *
	 * @return string Absolute path without a trailing slash, or '' when WordPress gives no usable
	 *                folder (an error, an empty or a relative path): nothing is then written anywhere.
	 */
	public static function uploads() {
		$up   = wp_upload_dir( null, false );
		$base = isset( $up['basedir'] ) ? (string) $up['basedir'] : '';
		$base = untrailingslashit( wp_normalize_path( $base ) );
		if ( ! empty( $up['error'] ) || '' === $base || ! preg_match( '#^(/|[A-Za-z]:/)#', $base ) ) {
			return '';
		}
		return $base;
	}

	/**
	 * Absolute path of the folder, inside the uploads folder.
	 *
	 * @return string '' when the uploads folder is not usable.
	 */
	public static function dir() {
		$base = self::uploads();
		return '' === $base ? '' : $base . '/' . self::name();
	}

	/**
	 * Whether a path is inside a folder: it starts with the whole folder path and a slash, and no
	 * part after it is empty, "." or ".." (nothing goes back up out of the folder).
	 *
	 * @param string $path   Absolute path.
	 * @param string $folder Absolute folder.
	 * @return bool
	 */
	public static function inside( $path, $folder ) {
		$path   = wp_normalize_path( (string) $path );
		$folder = untrailingslashit( wp_normalize_path( (string) $folder ) );
		// Absolute once normalised: "/..." or a Windows drive "C:/..." (path_is_absolute() only knows "C:\\").
		$absolute = '#^(/|[A-Za-z]:/)#';
		if ( '' === $folder || '' === $path || ! preg_match( $absolute, $path ) || ! preg_match( $absolute, $folder ) || 0 !== strpos( $path, $folder . '/' ) ) {
			return false;
		}
		foreach ( explode( '/', substr( $path, strlen( $folder ) + 1 ) ) as $part ) {
			if ( '' === $part || '.' === $part || '..' === $part ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Content of the index.php that versions before 0.1.6 put in the folder (removed at the next
	 * check: no PHP file is written in the uploads folder any more).
	 */
	const LEGACY_INDEX = "<?php\n// Silence is golden.\n";

	/**
	 * Marker in the test files: a direct request that gets it back means the folder is open.
	 */
	const MARKER = 'aluleth-video-check';

	/**
	 * A check older than this is made again before a file is protected or encrypted.
	 */
	const FRESH = 7 * DAY_IN_SECONDS;

	/**
	 * Files that close the folder to the web (Apache, LiteSpeed, IIS) and keep it from being listed.
	 *
	 * @return array name => content.
	 */
	public static function guards() {
		return array(
			'.htaccess'  => "# Aluleth Video: protected videos, streamed by the plugin only.\n<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tOrder deny,allow\n\tDeny from all\n</IfModule>\n",
			'web.config' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n",
			'index.html' => '',
		);
	}

	/**
	 * Test files asked for over the web by the check: one of each kind the folder holds (an
	 * original file, and in a sub-folder like those of encrypted streams, a segment and a key file).
	 *
	 * @return string[] Names in the folder.
	 */
	public static function probes() {
		return array( 'check.txt', 'check.mp4', 'check/seg0000.ts', 'check/enc.key' );
	}

	/**
	 * Creates the folder, the files that close it to the web and the test files, and checks that each
	 * one is really written.
	 *
	 * @return true|\WP_Error
	 */
	public static function prepare() {
		$dir = self::dir();
		if ( '' === $dir ) {
			return new \WP_Error( 'aluleth_video_dir', __( 'WordPress gives no usable uploads folder (Settings › Media, or the UPLOADS setting of the site), so the protected folder cannot be made.', 'aluleth-video' ) );
		}
		if ( ! wp_mkdir_p( $dir . '/check' ) ) {
			return new \WP_Error( 'aluleth_video_dir', __( 'The protected folder could not be created in wp-content/uploads.', 'aluleth-video' ) );
		}
		$files = self::guards();
		foreach ( self::probes() as $probe ) {
			$files[ $probe ] = self::MARKER;
		}
		foreach ( $files as $file => $body ) {
			$path = $dir . '/' . $file;
			if ( is_file( $path ) && ! is_link( $path ) && file_get_contents( $path ) === $body ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
				continue;
			}
			$written = file_exists( $path ) && ! is_file( $path ) ? false : @file_put_contents( $path, $body ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			if ( strlen( $body ) !== $written || @file_get_contents( $path ) !== $body ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
				return new \WP_Error(
					'aluleth_video_guard',
					/* translators: 1: file name, 2: folder */
					sprintf( __( 'The file %1$s of the protected folder could not be written. Check that WordPress may write in %2$s, then check the folder again.', 'aluleth-video' ), $file, 'wp-content/uploads/' . self::name() )
				);
			}
		}
		// The index.php of earlier versions: only removed when it is exactly the one they wrote.
		$legacy = $dir . '/index.php';
		if ( is_file( $legacy ) && ! is_link( $legacy ) && @file_get_contents( $legacy ) === self::LEGACY_INDEX ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			wp_delete_file( $legacy );
		}
		return true;
	}

	/**
	 * Keeps the address of protected files out of public pages: their attachment page (which
	 * WordPress turns into a redirect to the file) and the media of the REST API, for people who
	 * cannot edit them.
	 *
	 * @return void
	 */
	public static function hooks() {
		add_action( 'template_redirect', array( __CLASS__, 'attachment_page' ), 0 );
		add_filter( 'rest_attachment_query', array( __CLASS__, 'rest_query' ) );
		add_filter( 'rest_prepare_attachment', array( __CLASS__, 'rest_item' ), 10, 2 );
	}

	/**
	 * Whether the current person may not see the address of a protected file.
	 *
	 * @param int $file_id Attachment.
	 * @return bool
	 */
	public static function hidden( $file_id ) {
		return self::is_private( $file_id ) && ! current_user_can( 'edit_post', (int) $file_id );
	}

	/**
	 * Attachment page of a protected file: not found.
	 *
	 * @return void
	 */
	public static function attachment_page() {
		if ( ! is_attachment() || ! self::hidden( (int) get_queried_object_id() ) ) {
			return;
		}
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
	}

	/**
	 * Ids of the files in the protected folder.
	 *
	 * @return int[]
	 */
	public static function private_ids() {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT post_id FROM %i WHERE meta_key = %s AND meta_value LIKE %s LIMIT 5000', $wpdb->postmeta, '_wp_attached_file', $wpdb->esc_like( self::name() . '/' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Lists of media of the REST API: without the protected files, for people who cannot edit them.
	 *
	 * @param array $args Query.
	 * @return array
	 */
	public static function rest_query( $args ) {
		if ( current_user_can( 'edit_others_posts' ) ) {
			return $args;
		}
		$hide = array_values( array_filter( self::private_ids(), array( __CLASS__, 'hidden' ) ) );
		if ( $hide ) {
			$args['post__not_in'] = array_merge( isset( $args['post__not_in'] ) ? (array) $args['post__not_in'] : array(), $hide ); // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- only the few protected files, only for people who cannot edit them.
		}
		return $args;
	}

	/**
	 * One media of the REST API: not found when it is a protected file the person cannot edit.
	 *
	 * @param \WP_REST_Response $response Response.
	 * @param \WP_Post          $post     Attachment.
	 * @return \WP_REST_Response
	 */
	public static function rest_item( $response, $post ) {
		if ( ! $post || ! self::hidden( (int) $post->ID ) ) {
			return $response;
		}
		return new \WP_REST_Response(
			array(
				'code'    => 'rest_post_invalid_id',
				'message' => __( 'This media was not found.', 'aluleth-video' ),
				'data'    => array( 'status' => 404 ),
			),
			404
		);
	}

	/**
	 * Whether a file of the media library is in the protected folder.
	 *
	 * @param int $file_id Attachment.
	 * @return bool
	 */
	public static function is_private( $file_id ) {
		$rel = (string) get_post_meta( (int) $file_id, '_wp_attached_file', true );
		return 0 === strpos( $rel, self::name() . '/' );
	}

	/**
	 * Moves a file of the media library into the protected folder.
	 *
	 * @param int $file_id Attachment.
	 * @return true|\WP_Error
	 */
	public static function protect( $file_id ) {
		$file_id = (int) $file_id;
		if ( self::is_private( $file_id ) ) {
			return true;
		}
		$path = get_attached_file( $file_id );
		if ( ! $path || ! is_file( $path ) ) {
			return new \WP_Error( 'aluleth_video_file', __( 'The file of this video was not found on the server.', 'aluleth-video' ) );
		}
		$ready = self::ready();
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}
		$dir  = self::dir();
		$name = wp_unique_filename( $dir, strtolower( wp_generate_password( 8, false, false ) ) . '-' . basename( $path ) );
		$dest = $dir . '/' . $name;
		if ( ! self::inside( $dest, $dir ) || ! self::inside( $path, self::uploads() ) ) {
			return new \WP_Error( 'aluleth_video_move', __( 'The file could not be moved to the protected folder.', 'aluleth-video' ) );
		}
		if ( ! @rename( $path, $dest ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename
			return new \WP_Error( 'aluleth_video_move', __( 'The file could not be moved to the protected folder.', 'aluleth-video' ) );
		}
		update_post_meta( $file_id, '_aluleth_video_was', _wp_relative_upload_path( $path ) );
		update_attached_file( $file_id, $dest );
		return true;
	}

	/**
	 * Moves a protected file back to the media library's own folder.
	 *
	 * @param int $file_id Attachment.
	 * @return true|\WP_Error
	 */
	public static function release( $file_id ) {
		$file_id = (int) $file_id;
		if ( ! self::is_private( $file_id ) ) {
			return true;
		}
		$path    = (string) get_attached_file( $file_id );
		$was     = (string) get_post_meta( $file_id, '_aluleth_video_was', true );
		$uploads = self::uploads();
		$up      = wp_upload_dir( null, false );
		$dir     = '' !== $was ? dirname( $uploads . '/' . ltrim( wp_normalize_path( $was ), '/' ) ) : wp_normalize_path( (string) $up['path'] );
		$fail    = new \WP_Error( 'aluleth_video_move', __( 'The file could not be moved back to the media library.', 'aluleth-video' ) );
		// The file must come from the protected folder and go back to a folder of the uploads.
		if ( '' === $uploads || ! self::inside( $path, self::dir() ) || ! self::inside( $dir . '/x', $uploads ) || self::inside( $dir . '/x', self::dir() ) ) {
			return $fail;
		}
		if ( ! wp_mkdir_p( $dir ) || ! is_file( $path ) ) {
			return $fail;
		}
		$base = preg_replace( '/^[a-z0-9]{8}-/', '', basename( $path ) );
		$dest = trailingslashit( $dir ) . wp_unique_filename( $dir, $base );
		if ( ! self::inside( $dest, $uploads ) ) {
			return $fail;
		}
		if ( ! @rename( $path, $dest ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename
			return new \WP_Error( 'aluleth_video_move', __( 'The file could not be moved back to the media library.', 'aluleth-video' ) );
		}
		delete_post_meta( $file_id, '_aluleth_video_was' );
		update_attached_file( $file_id, $dest );
		return true;
	}

	/**
	 * Whether another protected video still uses a file.
	 *
	 * @param int $file_id Attachment.
	 * @param int $except  Video to leave out.
	 * @return bool
	 */
	public static function used_elsewhere( $file_id, $except ) {
		foreach ( Videos::all( array( 'number' => 1000 ) ) as $v ) {
			if ( (int) $v['id'] !== (int) $except && 'file' === $v['source'] && (int) $v['file_id'] === (int) $file_id && $v['protect'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Asks for each test file of the folder over the web, as a visitor would, and keeps the result.
	 * Over HTTPS, the certificate of the site is checked as for any request of WordPress: the
	 * answers of a server that cannot prove it is the site are not used.
	 *
	 * - closed: every test file was refused (401, 403, 404 or 410, without its content), with the
	 *   certificate checked when the address is https;
	 * - open: at least one came back;
	 * - unknown: no clear answer (the site could not reach itself, its certificate could not be
	 *   checked or the check of certificates was turned off, an error, a redirect, a page without
	 *   the file...), so the folder is not taken as closed. Redirects are not followed: the answer
	 *   must come from the address of the test file itself;
	 * - guard: the files that close the folder could not be written.
	 *
	 * @return string closed, open, unknown or guard.
	 */
	public static function check() {
		$ready   = self::prepare();
		$state   = 'closed';
		$answers = array();
		$error   = '';
		$tls     = '';
		if ( is_wp_error( $ready ) ) {
			$state = 'guard';
			$error = $ready->get_error_message();
		} else {
			$up    = wp_upload_dir( null, false );
			$base  = trailingslashit( $up['baseurl'] ) . self::name() . '/';
			$https = 0 === stripos( $base, 'https://' );
			// What WordPress really uses for these requests, after every filter of other code.
			$off   = false;
			$watch = function ( $value, $url ) use ( $base, &$off ) {
				if ( 0 === strpos( (string) $url, $base ) && ( false === $value || ( is_array( $value ) && empty( $value['sslverify'] ) ) ) ) {
					$off = true;
				}
				return $value;
			};
			add_filter( 'http_request_args', $watch, PHP_INT_MAX, 2 );
			add_filter( 'https_ssl_verify', $watch, PHP_INT_MAX, 2 );
			foreach ( self::probes() as $probe ) {
				$r                 = wp_remote_get(
					$base . $probe . '?nocache=' . wp_rand(),
					array(
						'timeout'     => 10,
						'redirection' => 0,
						'headers'     => array( 'Cache-Control' => 'no-cache' ),
					)
				);
				$code              = is_wp_error( $r ) ? 0 : (int) wp_remote_retrieve_response_code( $r );
				$answers[ $probe ] = $code;
				if ( $code >= 200 && $code < 300 && false !== strpos( (string) wp_remote_retrieve_body( $r ), self::MARKER ) ) {
					$state = 'open';
				} elseif ( ! in_array( $code, array( 401, 403, 404, 410 ), true ) && 'open' !== $state ) {
					$state   = 'unknown';
					$message = is_wp_error( $r ) ? $r->get_error_message() : '';
					// The error shown is the first one about the certificate, else the first one.
					if ( $https && '' !== $message && self::tls_error( $message ) && 'error' !== $tls ) {
						$tls   = 'error';
						$error = $message;
					} elseif ( '' === $error ) {
						$error = $message;
					}
				}
			}
			if ( 'open' === $state ) {
				$tls   = '';
				$error = '';
			}
			remove_filter( 'http_request_args', $watch, PHP_INT_MAX );
			remove_filter( 'https_ssl_verify', $watch, PHP_INT_MAX );
			if ( $https && $off ) {
				$tls = 'off';
				if ( 'closed' === $state ) {
					$state = 'unknown';
				}
			}
		}
		update_option(
			self::CHECK,
			array(
				'state'    => $state,
				'time'     => time(),
				'dir'      => self::name(),
				'answers'  => $answers,
				'error'    => $error,
				'tls'      => $tls,
				'verified' => '' === $tls,
			),
			false
		);
		return $state;
	}

	/**
	 * Whether an error of a request comes from TLS: a certificate that is not valid for the
	 * address, not trusted, expired, or a handshake that failed.
	 *
	 * @param string $message Error.
	 * @return bool
	 */
	public static function tls_error( $message ) {
		return (bool) preg_match( '/cURL error (35|51|53|54|58|59|60|64|66|77|80|82|83|90|91)\b|SSL certificate|SSL connect|SSL operation|SSL: |certificate (verify|problem|has expired)|handshake|unable to get local issuer|stream_socket_enable_crypto/i', (string) $message );
	}

	/**
	 * Result of the last check.
	 *
	 * @return array state, time, answers (HTTP status per test file, 0 when there was no answer), error.
	 */
	public static function last_check() {
		$c = get_option( self::CHECK );
		$c = is_array( $c ) ? $c : array();
		if ( ! isset( $c['dir'], $c['verified'] ) || self::name() !== $c['dir'] ) {
			// A check of another folder says nothing, nor one made before 0.1.5: 0.1.4 did not check
			// the certificate of the site, 0.1.3 asked for one test file and took any error as closed.
			$c = array();
		}
		return array_merge(
			array(
				'state'    => '',
				'time'     => 0,
				'answers'  => array(),
				'error'    => '',
				'tls'      => '',
				'verified' => false,
			),
			$c
		);
	}

	/**
	 * Whether files may be put in the folder: its closing files are written and a recent check found
	 * it closed to the web. A missing or old check is made again first.
	 *
	 * @return true|\WP_Error Why not.
	 */
	public static function ready() {
		$ready = self::prepare();
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}
		$c = self::last_check();
		if ( 'closed' !== $c['state'] || time() - (int) $c['time'] > self::FRESH ) {
			self::check();
			$c = self::last_check();
		}
		/**
		 * Whether the protected folder is closed to the web. Only for servers where the site cannot ask
		 * itself, or cannot verify its own certificate (the check then says "unknown"), and the test
		 * addresses were checked another way (each one refused with 403 or 404).
		 *
		 * @param bool  $closed Closed.
		 * @param array $check  Last check.
		 */
		if ( (bool) apply_filters( 'aluleth_video/folder_closed', 'closed' === $c['state'], $c ) ) {
			return true;
		}
		return new \WP_Error( 'aluleth_video_open', self::check_text( $c ) . ' ' . __( 'The file was not protected. Fix the folder in Aluleth › Video › Settings, check it again, then save the video again.', 'aluleth-video' ) );
	}

	/**
	 * What a state of the check means, for the screens.
	 *
	 * @param string $state closed, open, unknown, guard or ''.
	 * @return string
	 */
	public static function state_text( $state ) {
		switch ( $state ) {
			case 'closed':
				return __( 'Checked: the protected folder cannot be opened from the web.', 'aluleth-video' );
			case 'open':
				return __( 'The protected folder can be opened from the web, so its files are not protected. Your server does not read .htaccess files (Nginx?): add the rule shown in the settings, then check again.', 'aluleth-video' );
			case 'guard':
				return __( 'The files that close the protected folder could not be written.', 'aluleth-video' );
			case 'unknown':
				return __( 'The check gave no clear answer (the site could not reach itself, or the server answered with an error or a redirect), so the protected folder is not taken as closed.', 'aluleth-video' );
		}
		return __( 'The protected folder has not been checked yet.', 'aluleth-video' );
	}

	/**
	 * What a check found, for the screens: the state, and why when the folder could not be checked.
	 *
	 * @param array $c Check (last_check()).
	 * @return string
	 */
	public static function check_text( array $c ) {
		$state = isset( $c['state'] ) ? (string) $c['state'] : '';
		$tls   = isset( $c['tls'] ) ? (string) $c['tls'] : '';
		if ( 'guard' === $state && ! empty( $c['error'] ) ) {
			return (string) $c['error'];
		}
		if ( 'unknown' === $state && 'error' === $tls ) {
			/* translators: %s: error of the request */
			return sprintf( __( 'The site could not verify its own HTTPS certificate when it asked for the test files (%s), so the protected folder is not taken as closed. Open the addresses under "Check it yourself" in a private window: each one must be refused (403 or 404). Then give the site a valid certificate for its address and check again.', 'aluleth-video' ), (string) $c['error'] );
		}
		$codes = isset( $c['answers'] ) ? array_map( 'intval', (array) $c['answers'] ) : array();
		if ( 'unknown' === $state && '' === $tls && array_filter(
			$codes,
			function ( $code ) {
				return $code >= 300 && $code < 400;
			}
		) ) {
			return __( 'The check gave no clear answer: the addresses of the test files redirect to another address (for example from http to https), so the answer does not come from the folder itself and it is not taken as closed. The address of the uploads must be the one visitors use: check the WordPress Address and Site Address in Settings › General, or open the addresses under "Check it yourself" in a private window: each one must be refused (403 or 404).', 'aluleth-video' );
		}
		if ( 'unknown' === $state && 'off' === $tls ) {
			return __( 'Another plugin or a setting of the site turned off the verification of HTTPS certificates for these requests, so their answers cannot be trusted and the protected folder is not taken as closed. Turn it back on, or open the addresses under "Check it yourself" in a private window: each one must be refused (403 or 404).', 'aluleth-video' );
		}
		return self::state_text( $state );
	}

	/**
	 * Addresses of the test files, for a check by hand.
	 *
	 * @return string[]
	 */
	public static function probe_urls() {
		if ( '' === self::dir() ) {
			return array();
		}
		$up   = wp_upload_dir( null, false );
		$base = trailingslashit( $up['baseurl'] ) . self::name() . '/';
		return array_map(
			function ( $p ) use ( $base ) {
				return $base . $p;
			},
			self::probes()
		);
	}

	/**
	 * Nginx rule that closes the folder (Nginx does not read .htaccess files).
	 *
	 * @return string
	 */
	public static function nginx_rule() {
		if ( '' === self::dir() ) {
			return '';
		}
		$up   = wp_upload_dir( null, false );
		$path = wp_parse_url( trailingslashit( $up['baseurl'] ) . self::name() . '/', PHP_URL_PATH );
		$rule = 'location ^~ ' . $path . " {\n    deny all;\n}";
		if ( 'x-accel' === Settings::get( 'sendfile' ) ) {
			$rule .= "\nlocation ^~ /aluleth-video-internal/ {\n    internal;\n    alias " . trailingslashit( self::dir() ) . ";\n}";
		}
		return $rule;
	}
}
