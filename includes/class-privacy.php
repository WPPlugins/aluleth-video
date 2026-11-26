<?php
/**
 * Privacy: a suggested text for the privacy policy, and the viewing records of a user in the
 * WordPress export and erase tools.
 *
 * @package Aluleth\Video
 */

namespace Aluleth\Video;

defined( 'ABSPATH' ) || exit;

/**
 * Privacy.
 */
final class Privacy {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function hooks() {
		add_action( 'admin_init', array( __CLASS__, 'policy' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'erasers' ) );
	}

	/**
	 * Suggested text.
	 *
	 * @return void
	 */
	public static function policy() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$days = (int) Settings::get( 'stats_days' );
		/* translators: %d: number of days */
		$text = '<p class="privacy-policy-tutorial">' . esc_html( sprintf( __( 'Aluleth Video counts how videos are watched: which video, on which page, how long, how far, and the kind of device. It keeps no IP address: a visitor is a random id kept in the browser (local storage). A view of a logged-in person is linked to their user id, so the administrators of the site can see whose views they are (with Aluleth Video Pro: their name and email, in the statistics and in a CSV export). Views are deleted after %d days (the setting "Keep the views for"). Protected videos use a session cookie (alvid_s) that ties their short-lived links to the browser. YouTube and Vimeo videos load from these platforms only when the visitor presses play. Change this text to match your own settings.', 'aluleth-video' ), $days ) ) . '</p>'
			. '<p><strong class="privacy-policy-tutorial">' . esc_html__( 'Suggested text:', 'aluleth-video' ) . ' </strong>'
			/* translators: %d: number of days */
			. esc_html( sprintf( __( 'When you watch a video on this site, we count the views and how much of the video was watched, to know which videos are useful. We keep no IP address. If you are logged in, your views are linked to your account, and the people who run this site can see and export them. Views are kept for %d days. A session cookie is used to play protected videos. Videos from YouTube or Vimeo load from these services only when you press play, and their privacy policies then apply.', 'aluleth-video' ), $days ) ) . '</p>';
		wp_add_privacy_policy_content( __( 'Aluleth Video', 'aluleth-video' ), wp_kses_post( $text ) );
	}

	/**
	 * Exporter.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public static function exporters( $exporters ) {
		$exporters['aluleth-video'] = array(
			'exporter_friendly_name' => __( 'Videos watched', 'aluleth-video' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public static function erasers( $erasers ) {
		$erasers['aluleth-video'] = array(
			'eraser_friendly_name' => __( 'Videos watched', 'aluleth-video' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Export of a user's views.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page.
	 * @return array
	 */
	public static function export( $email, $page = 1 ) {
		global $wpdb;
		$user  = get_user_by( 'email', $email );
		$items = array();
		$done  = true;
		if ( $user ) {
			$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE user_id = %d ORDER BY id LIMIT 200 OFFSET %d', Installer::table( 'views' ), $user->ID, 200 * ( max( 1, (int) $page ) - 1 ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			foreach ( $rows as $r ) {
				$v       = Videos::get( (int) $r['video_id'] );
				$items[] = array(
					'group_id'    => 'aluleth-video',
					'group_label' => __( 'Videos watched', 'aluleth-video' ),
					'item_id'     => 'alvid-view-' . (int) $r['id'],
					'data'        => array(
						array(
							'name'  => __( 'Video', 'aluleth-video' ),
							'value' => $v ? $v['title'] : '#' . (int) $r['video_id'],
						),
						array(
							'name'  => __( 'Date', 'aluleth-video' ),
							'value' => $r['created_at'],
						),
						array(
							'name'  => __( 'Seconds watched', 'aluleth-video' ),
							'value' => (int) $r['watched'],
						),
					),
				);
			}
			$done = count( $rows ) < 200;
		}
		return array(
			'data' => $items,
			'done' => $done,
		);
	}

	/**
	 * Erases a user's views.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page.
	 * @return array
	 */
	public static function erase( $email, $page = 1 ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WordPress passes the page.
		global $wpdb;
		$user = get_user_by( 'email', $email );
		$n    = 0;
		if ( $user ) {
			$n = (int) $wpdb->delete( Installer::table( 'views' ), array( 'user_id' => $user->ID ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		return array(
			'items_removed'  => $n,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}
}
