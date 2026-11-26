<?php
/**
 * Statistics: while a video plays, the player sends a small "beat" every 15 seconds and when it
 * stops (seconds watched since the last beat, position, length). No IP address and no personal data
 * is kept: a viewer is a hash of a random id kept by the browser, plus the user id when logged in.
 *
 * @package Aluleth\Video
 */

namespace Aluleth\Video;

defined( 'ABSPATH' ) || exit;

/**
 * Stats.
 */
final class Stats {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function hooks() {
		add_action( 'rest_api_init', array( __CLASS__, 'route' ) );
		add_action( 'aluleth_video_daily', array( __CLASS__, 'prune' ) );
	}

	/**
	 * The REST route.
	 *
	 * @return void
	 */
	public static function route() {
		register_rest_route(
			'aluleth-video/v1',
			'/beat',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'beat' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Device kind from the browser's user agent.
	 *
	 * @param string $ua User agent.
	 * @return string desktop, mobile or tablet.
	 */
	public static function device( $ua ) {
		if ( preg_match( '/iPad|Tablet|Nexus (7|9|10)|SM-T|Kindle|Silk/i', $ua ) ) {
			return 'tablet';
		}
		return preg_match( '/Mobi|Android|iPhone|iPod|Windows Phone/i', $ua ) ? 'mobile' : 'desktop';
	}

	/**
	 * Ticket of the beats of a video for one person, printed with the player.
	 *
	 * @param int $video_id Video.
	 * @param int $user_id  User (0 = visitor).
	 * @return string
	 */
	public static function ticket( $video_id, $user_id ) {
		return substr( hash_hmac( 'sha256', 'beat|' . (int) $video_id . '|' . (int) $user_id, wp_salt( 'auth' ) ), 0, 24 );
	}

	/**
	 * REST: one beat.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function beat( $request ) {
		$p     = $request->get_json_params();
		$p     = is_array( $p ) ? $p : $request->get_body_params();
		$video = isset( $p['v'] ) ? (int) $p['v'] : 0;
		// The ticket comes with the player, which is only printed for people who may watch the video.
		if ( ! hash_equals( self::ticket( $video, get_current_user_id() ), isset( $p['t'] ) ? (string) $p['t'] : '' ) ) {
			return new \WP_REST_Response( array( 'ok' => false ), 403 );
		}
		$r = self::handle(
			array(
				'video'    => $video,
				'browser'  => isset( $p['b'] ) && is_string( $p['b'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', $p['b'] ) : '',
				'session'  => isset( $p['s'] ) && is_string( $p['s'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', $p['s'] ) : '',
				'watched'  => isset( $p['w'] ) ? (float) $p['w'] : 0,
				'position' => isset( $p['p'] ) ? (float) $p['p'] : 0,
				'duration' => isset( $p['d'] ) ? (float) $p['d'] : 0,
				'ended'    => ! empty( $p['e'] ),
				'page'     => isset( $p['pg'] ) ? (int) $p['pg'] : 0,
				'user'     => get_current_user_id(),
				'device'   => self::device( isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '' ),
			)
		);
		return new \WP_REST_Response( array( 'ok' => (bool) $r ), 200 );
	}

	/**
	 * Handles a beat. Two separate things happen, after the same checks (a published video, a person
	 * who may watch it; the ticket was checked by beat()):
	 *  - what Pro keeps for its features ("aluleth_video/beat": where a signed-in viewer stopped;
	 *    "aluleth_video/finished": lessons of courses), always, even when the statistics are off;
	 *  - the statistics (a row in the views table, and "aluleth_video/progress" for CRM tags and
	 *    Insights events), only when they are on.
	 *
	 * @param array $b video, browser, session, watched, position, duration, ended, page, user, device.
	 * @return bool Whether the beat was taken.
	 */
	public static function handle( array $b ) {
		$video = Videos::get( (int) $b['video'] );
		if ( ! $video || ! Videos::published( $video ) || ! Videos::can_watch( $video, (int) $b['user'] ) ) {
			return false;
		}
		if ( Settings::get( 'stats' ) ) {
			self::record( $b );
		}
		$duration = (int) round( max( 0, min( 86400, (float) $b['duration'] ) ) );
		$position = (int) round( max( 0, min( $duration ? $duration : 86400, (float) $b['position'] ) ) );
		$user     = (int) $b['user'];
		// The first beat of a YouTube or Vimeo video (nothing watched yet) says nothing of a position.
		if ( $position > 0 || (float) $b['watched'] > 0 || ! empty( $b['ended'] ) ) {
			/**
			 * A viewer is at a point of a video (Pro: remember where people stopped). Fires whether
			 * the statistics are on or off.
			 *
			 * @param array $video    Video.
			 * @param int   $user_id  User (0 = visitor).
			 * @param int   $position Seconds.
			 * @param int   $duration Seconds.
			 */
			do_action( 'aluleth_video/beat', $video, $user, $position, $duration );
		}
		if ( ! empty( $b['ended'] ) || ( $duration > 0 && $position >= 0.97 * $duration ) ) {
			/**
			 * A viewer reached the end of a video (Pro: a lesson of a course is finished). Fires
			 * whether the statistics are on or off.
			 *
			 * @param array $video   Video.
			 * @param int   $user_id User (0 = visitor).
			 */
			do_action( 'aluleth_video/finished', $video, $user );
		}
		return true;
	}

	/**
	 * Records a beat in the statistics (only when they are on).
	 *
	 * @param array $b video, browser, session, watched, position, duration, page, user, device.
	 * @return bool
	 */
	public static function record( array $b ) {
		global $wpdb;
		if ( ! Settings::get( 'stats' ) || ! preg_match( '/^[A-Za-z0-9]{16,40}$/', (string) $b['browser'] ) || ! preg_match( '/^[A-Za-z0-9]{8,16}$/', (string) $b['session'] ) ) {
			return false;
		}
		$video = Videos::get( (int) $b['video'] );
		// Only a published video, by someone who may watch it: nothing is written and no hook fires
		// for a draft, a members video seen by a visitor or a pay per view video not bought.
		if ( ! $video || ! Videos::published( $video ) || ! Videos::can_watch( $video, (int) $b['user'] ) ) {
			return false;
		}
		$t        = Installer::table( 'views' );
		$viewer   = md5( wp_salt( 'nonce' ) . '|' . $b['browser'] );
		$session  = substr( (string) $b['session'], 0, 16 );
		$duration = (int) round( max( 0, min( 86400, (float) $b['duration'] ) ) );
		$position = (int) round( max( 0, min( $duration ? $duration : 86400, (float) $b['position'] ) ) );
		$watched  = (int) round( max( 0, min( 60, (float) $b['watched'] ) ) );
		$now      = current_time( 'mysql', true );
		$row      = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE video_id = %d AND viewer = %s AND session = %s', $t, $video['id'], $viewer, $session ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$furthest = max( $position, $row ? (int) $row['furthest'] : 0 );
		$quarters = $row ? (int) $row['quarters'] : 0;
		if ( $duration > 0 ) {
			foreach ( array(
				1 => 0.25,
				2 => 0.5,
				4 => 0.75,
				8 => 0.97,
			) as $bit => $share ) {
				if ( $furthest >= $share * $duration ) {
					$quarters |= $bit;
				}
			}
		}
		if ( $row ) {
			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$t,
				array(
					'watched'    => min( 86400, (int) $row['watched'] + $watched ),
					'furthest'   => $furthest,
					'duration'   => max( (int) $row['duration'], $duration ),
					'quarters'   => $quarters,
					'updated_at' => $now,
				),
				array( 'id' => (int) $row['id'] )
			);
		} else {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$t,
				array(
					'video_id'   => $video['id'],
					'viewer'     => $viewer,
					'session'    => $session,
					'user_id'    => (int) $b['user'],
					'page_id'    => max( 0, (int) $b['page'] ),
					'device'     => in_array( $b['device'], array( 'desktop', 'mobile', 'tablet' ), true ) ? $b['device'] : '',
					'watched'    => $watched,
					'furthest'   => $furthest,
					'duration'   => $duration,
					'quarters'   => $quarters,
					'created_at' => $now,
					'updated_at' => $now,
				)
			);
		}
		$new = $quarters & ~( $row ? (int) $row['quarters'] : 0 );
		if ( $new ) {
			/**
			 * A viewer reached 25, 50, 75 or 100 % of a video (Pro: CRM tags, Insights events).
			 *
			 * @param array $video   Video.
			 * @param int   $user_id User (0 = visitor).
			 * @param int[] $reached Percentages newly reached.
			 */
			do_action( 'aluleth_video/progress', $video, (int) $b['user'], self::percents( $new ) );
		}
		return true;
	}

	/**
	 * Percentages of a bit mask.
	 *
	 * @param int $mask Mask.
	 * @return int[]
	 */
	public static function percents( $mask ) {
		$out = array();
		foreach ( array(
			1 => 25,
			2 => 50,
			4 => 75,
			8 => 100,
		) as $bit => $pct ) {
			if ( $mask & $bit ) {
				$out[] = $pct;
			}
		}
		return $out;
	}

	/**
	 * Totals over a period.
	 *
	 * @param int $days     Last days.
	 * @param int $video_id One video (0 = all).
	 * @return array views, viewers, watched, completion (0..1), reached (25/50/75/100 => views).
	 */
	public static function totals( $days, $video_id = 0 ) {
		global $wpdb;
		$t     = Installer::table( 'views' );
		$since = gmdate( 'Y-m-d H:i:s', time() - max( 1, (int) $days ) * DAY_IN_SECONDS );
		$row   = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*) views, COUNT(DISTINCT viewer) viewers, COALESCE(SUM(watched),0) watched, AVG(CASE WHEN duration <= 0 THEN NULL WHEN furthest >= duration THEN 1.0 ELSE furthest * 1.0 / duration END) completion, SUM(CASE WHEN (quarters & 1) > 0 THEN 1 ELSE 0 END) q25, SUM(CASE WHEN (quarters & 2) > 0 THEN 1 ELSE 0 END) q50, SUM(CASE WHEN (quarters & 4) > 0 THEN 1 ELSE 0 END) q75, SUM(CASE WHEN (quarters & 8) > 0 THEN 1 ELSE 0 END) q100 FROM %i WHERE created_at >= %s AND ( %d = 0 OR video_id = %d )', $t, $since, $video_id, $video_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return array(
			'views'      => (int) $row['views'],
			'viewers'    => (int) $row['viewers'],
			'watched'    => (int) $row['watched'],
			'completion' => null === $row['completion'] ? 0.0 : (float) $row['completion'],
			'reached'    => array(
				25  => (int) $row['q25'],
				50  => (int) $row['q50'],
				75  => (int) $row['q75'],
				100 => (int) $row['q100'],
			),
		);
	}

	/**
	 * Views per video over a period, most viewed first.
	 *
	 * @param int $days  Last days.
	 * @param int $limit Rows.
	 * @return array[] video_id, views, viewers, watched, completion.
	 */
	public static function per_video( $days, $limit = 50 ) {
		global $wpdb;
		$since = gmdate( 'Y-m-d H:i:s', time() - max( 1, (int) $days ) * DAY_IN_SECONDS );
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT video_id, COUNT(*) views, COUNT(DISTINCT viewer) viewers, SUM(watched) watched, AVG(CASE WHEN duration <= 0 THEN NULL WHEN furthest >= duration THEN 1.0 ELSE furthest * 1.0 / duration END) completion FROM %i WHERE created_at >= %s GROUP BY video_id ORDER BY views DESC LIMIT %d', Installer::table( 'views' ), $since, (int) $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Views per day over a period (site time zone).
	 *
	 * @param int $days     Last days.
	 * @param int $video_id One video (0 = all).
	 * @return array Y-m-d => views (every day, oldest first).
	 */
	public static function per_day( $days, $video_id = 0 ) {
		global $wpdb;
		$days  = max( 1, (int) $days );
		$since = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT SUBSTR(created_at, 1, 13) h, COUNT(*) n FROM %i WHERE created_at >= %s AND ( %d = 0 OR video_id = %d ) GROUP BY h', Installer::table( 'views' ), $since, $video_id, $video_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$out   = array();
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$out[ wp_date( 'Y-m-d', time() - $i * DAY_IN_SECONDS ) ] = 0;
		}
		foreach ( $rows as $r ) {
			$day = get_date_from_gmt( $r['h'] . ':00:00', 'Y-m-d' );
			if ( isset( $out[ $day ] ) ) {
				$out[ $day ] += (int) $r['n'];
			}
		}
		return $out;
	}

	/**
	 * Deletes views older than the setting (daily).
	 *
	 * @return void
	 */
	public static function prune() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', Installer::table( 'views' ), gmdate( 'Y-m-d H:i:s', time() - (int) Settings::get( 'stats_days' ) * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Deletes the views of a video.
	 *
	 * @param int $video_id Video.
	 * @return void
	 */
	public static function forget( $video_id ) {
		global $wpdb;
		$wpdb->delete( Installer::table( 'views' ), array( 'video_id' => (int) $video_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
}
