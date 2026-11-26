<?php
/**
 * Aluleth Video settings (one option).
 *
 * @package Aluleth\Video
 */

namespace Aluleth\Video;

defined( 'ABSPATH' ) || exit;

/**
 * Settings.
 */
final class Settings {

	/**
	 * Option name.
	 */
	const OPTION = 'aluleth_video_settings';

	/**
	 * Cache.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Defaults.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'accent'       => '#3858e9',
			'logo_id'      => 0,
			'logo_link'    => '',
			'speeds'       => array( 0.5, 0.75, 1, 1.25, 1.5, 2 ),
			'sticky'       => true,
			'keyboard'     => true,
			'protect'      => true,
			'no_menu'      => true,
			'link_minutes' => 240,
			'sendfile'     => 'php',
			'stats'        => true,
			'stats_days'   => 365,
		);
	}

	/**
	 * Every setting.
	 *
	 * @return array
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$saved       = get_option( self::OPTION, array() );
			self::$cache = array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
		}
		return self::$cache;
	}

	/**
	 * One setting.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Saves settings (only known keys, cleaned).
	 *
	 * @param array $values Values.
	 * @return void
	 */
	public static function save( array $values ) {
		$all = self::all();
		foreach ( $values as $key => $v ) {
			switch ( $key ) {
				case 'accent':
					$color       = sanitize_hex_color( (string) $v );
					$all[ $key ] = $color ? $color : '#3858e9';
					break;
				case 'logo_id':
					$all[ $key ] = max( 0, (int) $v );
					break;
				case 'logo_link':
					$all[ $key ] = esc_url_raw( trim( (string) $v ) );
					break;
				case 'speeds':
					$list = is_array( $v ) ? $v : preg_split( '/[\s,;]+/', (string) $v );
					$out  = array();
					foreach ( (array) $list as $s ) {
						$s = round( (float) str_replace( ',', '.', (string) $s ), 2 );
						if ( $s >= 0.25 && $s <= 4 ) {
							$out[] = $s;
						}
					}
					$out[] = 1;
					$out   = array_values( array_unique( $out, SORT_REGULAR ) );
					sort( $out );
					$all[ $key ] = array_slice( $out, 0, 10 );
					break;
				case 'sticky':
				case 'keyboard':
				case 'protect':
				case 'no_menu':
				case 'stats':
					$all[ $key ] = (bool) $v;
					break;
				case 'link_minutes':
					$all[ $key ] = min( 1440, max( 15, (int) $v ) );
					break;
				case 'sendfile':
					$all[ $key ] = in_array( $v, array( 'php', 'x-sendfile', 'x-accel' ), true ) ? $v : 'php';
					break;
				case 'stats_days':
					$all[ $key ] = min( 1825, max( 30, (int) $v ) );
					break;
			}
		}
		update_option( self::OPTION, $all, false );
		self::$cache = null;
	}

	/**
	 * Forgets the cache (tests).
	 *
	 * @return void
	 */
	public static function flush() {
		self::$cache = null;
	}
}
