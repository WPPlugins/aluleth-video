<?php
/**
 * Aluleth Video tables.
 *
 * @package Aluleth\Video
 */

namespace Aluleth\Video;

defined( 'ABSPATH' ) || exit;

/**
 * Installer.
 */
final class Installer {

	/**
	 * Database version of the tables.
	 */
	const DB_VERSION = '0.1.0';

	/**
	 * Table name with the site prefix.
	 *
	 * @param string $name views.
	 * @return string
	 */
	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'aluleth_vid_' . $name;
	}

	/**
	 * Every table of the plugin.
	 *
	 * @return string[]
	 */
	public static function tables() {
		return array_map( array( __CLASS__, 'table' ), array( 'views' ) );
	}

	/**
	 * Creates or updates the tables.
	 *
	 * - views: one viewing of one video by one browser. viewer = a hash of a random cookie (no IP is
	 *   kept), user_id when logged in. watched = seconds really played; furthest = the furthest second
	 *   reached; duration = length of the video; quarters = bit mask of 25/50/75/100 % reached.
	 *
	 * @return void
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();
		dbDelta(
			'CREATE TABLE ' . self::table( 'views' ) . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				video_id bigint(20) unsigned NOT NULL DEFAULT 0,
				viewer char(32) NOT NULL DEFAULT '',
				session char(16) NOT NULL DEFAULT '',
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				page_id bigint(20) unsigned NOT NULL DEFAULT 0,
				device varchar(10) NOT NULL DEFAULT '',
				watched int(11) unsigned NOT NULL DEFAULT 0,
				furthest int(11) unsigned NOT NULL DEFAULT 0,
				duration int(11) unsigned NOT NULL DEFAULT 0,
				quarters tinyint(3) unsigned NOT NULL DEFAULT 0,
				created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
				updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
				PRIMARY KEY  (id),
				KEY video (video_id, created_at),
				KEY viewing (video_id, viewer, session)
			) $c;"
		);
		update_option( 'aluleth_video_db_version', self::DB_VERSION );
	}
}
