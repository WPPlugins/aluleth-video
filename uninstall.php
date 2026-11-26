<?php
/**
 * Uninstall. Protected files go back to the media library (the plugin never deletes a file); a file
 * that cannot be moved back stays protected, with what is needed to find it again.
 * Videos, statistics and settings are deleted only when the site owner asked for it in Aluleth ›
 * Settings ("Aluleth Video: videos, statistics and settings"). Shared data is only removed when no
 * other Aluleth plugin is left.
 *
 * @package Aluleth\Video
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/core/uninstall.php';

/**
 * Whether the data stays because another copy of this plugin is still installed: the complete
 * Aluleth Video Pro (which includes it), or, for that included copy, Aluleth Video on its own.
 * The installed plugins are read with get_plugins() and recognised by their text domain, whatever
 * their folders are called.
 *
 * @return bool
 */
function aluleth_video_uninstall_kept() {
	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	// Plugins deleted together just before must not be listed from the cache.
	wp_clean_plugins_cache( false );
	// The copy inside Aluleth Video Pro has a main file without a plugin header.
	$aluleth_video_header   = get_file_data( __DIR__ . '/aluleth-video.php', array( 'name' => 'Plugin Name' ) );
	$aluleth_video_included = '' === trim( (string) $aluleth_video_header['name'] );
	foreach ( (array) get_plugins() as $aluleth_video_file => $aluleth_video_data ) {
		$aluleth_video_domain = isset( $aluleth_video_data['TextDomain'] ) ? (string) $aluleth_video_data['TextDomain'] : '';
		if ( $aluleth_video_included ) {
			// This is the copy inside Aluleth Video Pro: is Aluleth Video also installed on its own?
			if ( 'aluleth-video' === $aluleth_video_domain ) {
				return true;
			}
		} elseif ( 'aluleth-video-pro' === $aluleth_video_domain && empty( $aluleth_video_data['RequiresPlugins'] ) ) {
			// The complete Aluleth Video Pro (the add-on that needs this plugin says so in its header).
			return true;
		}
	}
	return false;
}

/**
 * Files that close the protected folder to the web.
 *
 * @return array name => content (the same as Storage::prepare()).
 */
function aluleth_video_uninstall_guards() {
	return array(
		'.htaccess'  => "# Aluleth Video: protected videos, streamed by the plugin only.\n<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tOrder deny,allow\n\tDeny from all\n</IfModule>\n",
		'web.config' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n",
		'index.html' => '',
	);
}

/**
 * Content of the index.php that versions before 0.1.6 put in the folder.
 *
 * @return string
 */
function aluleth_video_uninstall_legacy_index() {
	return "<?php\n// Silence is golden.\n";
}

/**
 * The uploads folder, as WordPress gives it.
 *
 * @return string Absolute path without a trailing slash, '' when it is not usable.
 */
function aluleth_video_uninstall_uploads() {
	$up   = wp_upload_dir( null, false );
	$base = isset( $up['basedir'] ) ? (string) $up['basedir'] : '';
	$base = untrailingslashit( wp_normalize_path( $base ) );
	if ( ! empty( $up['error'] ) || '' === $base || ! preg_match( '#^(/|[A-Za-z]:/)#', $base ) ) {
		return '';
	}
	return $base;
}

/**
 * Whether a path is inside a folder (the same rule as Storage::inside()).
 *
 * @param string $path   Absolute path.
 * @param string $folder Absolute folder.
 * @return bool
 */
function aluleth_video_uninstall_inside( $path, $folder ) {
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
 * Whether the test folder of the check holds only its test files.
 *
 * @param string $dir Folder.
 * @return bool
 */
function aluleth_video_uninstall_only_probes( $dir ) {
	foreach ( (array) scandir( $dir ) as $item ) {
		if ( ! in_array( $item, array( '.', '..', 'seg0000.ts', 'enc.key' ), true ) ) {
			return false;
		}
	}
	return true;
}

/**
 * Moves the protected files of the current site back to the media library.
 *
 * The folder is opened (its .htaccess, web.config and index.html removed) only when it is empty
 * afterwards. When a file cannot be moved back, or anything else is still inside, the folder stays
 * closed to the web, its name stays in the option aluleth_video_dir, each file keeps its
 * _aluleth_video_was meta (where it came from), and the option aluleth_video_recovery lists what
 * is left, with a RECOVERY.txt note in the folder. Installing Aluleth Video again finds the folder
 * and plays and restores those files as before.
 *
 * @return bool True when nothing is left to protect.
 */
function aluleth_video_uninstall_release() {
	global $wpdb;
	$name = (string) get_option( 'aluleth_video_dir', '' );
	if ( ! preg_match( '/^aluleth-video-private-[a-z0-9]{12}$/', $name ) ) {
		return true;
	}
	$uploads = aluleth_video_uninstall_uploads();
	if ( '' === $uploads ) {
		// No usable uploads folder: nothing is moved or written, the folder name and files stay.
		update_option(
			'aluleth_video_recovery',
			array(
				'dir'    => $name,
				'files'  => array(),
				'left'   => array(),
				'reason' => 'uploads',
				'time'   => time(),
			),
			false
		);
		return false;
	}
	$up     = wp_upload_dir( null, false );
	$base   = $uploads . '/';
	$folder = $base . $name;
	$failed = array();
	$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT post_id, meta_value FROM %i WHERE meta_key = %s AND meta_value LIKE %s', $wpdb->postmeta, '_wp_attached_file', $wpdb->esc_like( $name . '/' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	foreach ( (array) $rows as $row ) {
		$path = $base . $row->meta_value;
		if ( ! is_file( $path ) ) {
			continue; // Nothing here to move or to protect.
		}
		$was = (string) get_post_meta( (int) $row->post_id, '_aluleth_video_was', true );
		$dir = '' !== $was ? dirname( $base . ltrim( wp_normalize_path( $was ), '/' ) ) : wp_normalize_path( (string) $up['path'] );
		// Only a file of the protected folder, moved back to a folder of the uploads (not the protected one).
		$safe  = aluleth_video_uninstall_inside( $path, $folder ) && aluleth_video_uninstall_inside( $dir . '/x', $uploads ) && ! aluleth_video_uninstall_inside( $dir . '/x', $folder );
		$moved = false;
		$dest  = '';
		if ( $safe && wp_mkdir_p( $dir ) ) {
			$dest  = trailingslashit( $dir ) . wp_unique_filename( $dir, preg_replace( '/^[a-z0-9]{8}-/', '', basename( $path ) ) );
			$moved = aluleth_video_uninstall_inside( $dest, $uploads ) && @rename( $path, $dest ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename
		}
		if ( $moved && ! is_file( $path ) ) {
			update_attached_file( (int) $row->post_id, $dest );
			delete_post_meta( (int) $row->post_id, '_aluleth_video_was' );
		} else {
			$failed[] = array(
				'attachment' => (int) $row->post_id,
				'file'       => (string) $row->meta_value,
				'was'        => $was,
			);
		}
	}
	$guards = aluleth_video_uninstall_guards();
	$left   = array();
	if ( is_dir( $folder ) ) {
		foreach ( (array) scandir( $folder ) as $item ) {
			$listed = in_array( $name . '/' . $item, array_column( $failed, 'file' ), true );
			$legacy = 'index.php' === $item && @file_get_contents( $folder . '/index.php' ) === aluleth_video_uninstall_legacy_index(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( ! $listed && ! $legacy && ! in_array( $item, array( '.', '..', 'check.txt', 'check.mp4', 'RECOVERY.txt' ), true ) && ! isset( $guards[ $item ] ) && ! ( 'check' === $item && aluleth_video_uninstall_only_probes( $folder . '/check' ) ) ) {
				$left[] = (string) $item;
			}
		}
	}
	if ( $failed || $left ) {
		// Keep the folder closed (files listed in $failed, anything else in $left): put back any guard file that is missing.
		$writable = is_dir( $folder ) && ! is_link( $folder ) && wp_is_writable( $folder );
		foreach ( $writable ? $guards : array() as $file => $body ) {
			if ( ! is_file( $folder . '/' . $file ) ) {
				file_put_contents( $folder . '/' . $file, $body ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			}
		}
		$note = "Aluleth Video was uninstalled, but these files could not be moved back to the media library,\n"
			. "so this folder stays closed to the web. Install Aluleth Video again: it finds this folder and\n"
			. "plays and restores the files as before. Or move each file back by hand to the place shown.\n\n";
		foreach ( $failed as $f ) {
			$note .= 'Attachment ' . $f['attachment'] . ': ' . $f['file'] . ( '' !== $f['was'] ? ' -> ' . $f['was'] : '' ) . "\n";
		}
		foreach ( $left as $item ) {
			$note .= 'Also in the folder: ' . $item . "\n";
		}
		if ( $writable ) {
			file_put_contents( $folder . '/RECOVERY.txt', $note ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		update_option(
			'aluleth_video_recovery',
			array(
				'dir'   => $name,
				'files' => $failed,
				'left'  => $left,
				'time'  => time(),
			),
			false
		);
		return false;
	}
	foreach ( array_merge( array_keys( $guards ), array( 'check.txt', 'check.mp4', 'check/seg0000.ts', 'check/enc.key', 'RECOVERY.txt' ) ) as $file ) {
		if ( is_file( $folder . '/' . $file ) ) {
			wp_delete_file( $folder . '/' . $file );
		}
	}
	if ( is_file( $folder . '/index.php' ) && @file_get_contents( $folder . '/index.php' ) === aluleth_video_uninstall_legacy_index() ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		wp_delete_file( $folder . '/index.php' );
	}
	if ( is_dir( $folder . '/check' ) ) {
		@rmdir( $folder . '/check' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	}
	if ( is_dir( $folder ) && count( (array) scandir( $folder ) ) <= 2 ) {
		@rmdir( $folder ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	}
	delete_option( 'aluleth_video_recovery' );
	return true;
}

/**
 * Cleans the current site.
 *
 * @return void
 */
function aluleth_video_uninstall_site() {
	global $wpdb;
	if ( aluleth_video_uninstall_kept() ) {
		aluleth_core_uninstall( __DIR__ );
		return;
	}
	wp_unschedule_hook( 'aluleth_video_daily' );
	foreach ( array( 'alvid_notice_' ) as $aluleth_video_prefix ) {
		foreach ( array( '_transient_', '_transient_timeout_' ) as $aluleth_video_kind ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name LIKE %s', $wpdb->options, $wpdb->esc_like( $aluleth_video_kind . $aluleth_video_prefix ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}
	delete_option( 'aluleth_video_db_lock' );
	$aluleth_video_released = aluleth_video_uninstall_release();
	if ( get_option( 'aluleth_video_delete_data' ) ) {
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'aluleth_vid_views' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT ID FROM %i WHERE post_type = %s', $wpdb->posts, 'aluleth_video' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( (array) $ids as $aluleth_video_id ) {
			wp_delete_post( (int) $aluleth_video_id, true );
		}
		// The name of a folder that still holds protected files stays, to find them again.
		$aluleth_video_options = $aluleth_video_released ? array( 'settings', 'db_version', 'delete_data', 'dir', 'dir_check' ) : array( 'settings', 'db_version', 'delete_data' );
		foreach ( $aluleth_video_options as $aluleth_video_option ) {
			delete_option( 'aluleth_video_' . $aluleth_video_option );
		}
	}
	aluleth_core_uninstall( __DIR__ );
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $aluleth_video_site ) {
		switch_to_blog( $aluleth_video_site );
		aluleth_video_uninstall_site();
		restore_current_blog();
	}
} else {
	aluleth_video_uninstall_site();
}
