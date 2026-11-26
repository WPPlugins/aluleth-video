<?php
/**
 * Aluleth Video admin tabs.
 *
 * @package Aluleth\Video
 */

namespace Aluleth\Video;

defined( 'ABSPATH' ) || exit;

/**
 * Screens.
 */
final class Screens {

	/**
	 * Name of the source of a video.
	 *
	 * @param array $v Video.
	 * @return string
	 */
	public static function source_label( array $v ) {
		/**
		 * Name of the source of a video (Pro names its streaming services). Empty for the default.
		 *
		 * @param string $label Label.
		 * @param array  $v     Video.
		 */
		$label = (string) apply_filters( 'aluleth_video/source_label', '', $v );
		if ( '' !== $label ) {
			return $label;
		}
		if ( 'youtube' === $v['source'] ) {
			return 'YouTube';
		}
		if ( 'vimeo' === $v['source'] ) {
			return 'Vimeo';
		}
		if ( 'url' === $v['source'] ) {
			return preg_match( '/\.m3u8(\?|$)/i', $v['url'] ) ? __( 'HLS stream', 'aluleth-video' ) : __( 'Address', 'aluleth-video' );
		}
		return 'audio' === $v['kind'] ? __( 'Audio file', 'aluleth-video' ) : __( 'Video file', 'aluleth-video' );
	}

	/**
	 * Name of who may watch.
	 *
	 * @param array $v Video.
	 * @return string
	 */
	public static function access_label( array $v ) {
		$labels = array(
			'all'    => __( 'Everyone', 'aluleth-video' ),
			'users'  => __( 'Logged-in people', 'aluleth-video' ),
			'roles'  => __( 'Chosen roles', 'aluleth-video' ),
			'levels' => __( 'Members', 'aluleth-video' ),
		);
		/**
		 * Name of who may watch a video (Pro: buyers).
		 *
		 * @param string $label Label.
		 * @param array  $v     Video.
		 */
		return (string) apply_filters( 'aluleth_video/access_label', isset( $labels[ $v['access'] ] ) ? $labels[ $v['access'] ] : __( 'Administrators only', 'aluleth-video' ), $v );
	}

	/**
	 * A duration in words (1 h 05 min, 3 min 20 s).
	 *
	 * @param int $s Seconds.
	 * @return string
	 */
	public static function duration( $s ) {
		$s = (int) $s;
		if ( $s >= 3600 ) {
			/* translators: 1: hours, 2: minutes */
			return sprintf( __( '%1$d h %2$02d min', 'aluleth-video' ), floor( $s / 3600 ), floor( ( $s % 3600 ) / 60 ) );
		}
		if ( $s >= 60 ) {
			/* translators: 1: minutes, 2: seconds */
			return sprintf( __( '%1$d min %2$02d s', 'aluleth-video' ), floor( $s / 60 ), $s % 60 );
		}
		/* translators: %d: seconds */
		return sprintf( __( '%d s', 'aluleth-video' ), $s );
	}

	/**
	 * Tab: videos.
	 *
	 * @return void
	 */
	public static function videos() {
		$videos = Videos::all();
		$folder = Storage::last_check();
		if ( ! $videos ) {
			echo '<section class="al-card alvid-empty"><h2>' . esc_html__( 'Your first video', 'aluleth-video' ) . '</h2><p>' . esc_html__( 'Add a video or audio file of the media library, a YouTube or Vimeo video, or the address of a video. Then show it anywhere with the "Video player" block or its shortcode.', 'aluleth-video' ) . '</p>';
			if ( 'closed' !== $folder['state'] ) {
				echo '<p>' . esc_html__( 'To protect files, first check the protected folder in the settings: files are protected only once it is found closed to the web.', 'aluleth-video' ) . '</p><p><a class="button" href="' . esc_url( Admin::url( 'settings' ) ) . '">' . esc_html__( 'Check the protected folder', 'aluleth-video' ) . '</a> ';
			} else {
				echo '<p>';
			}
			echo '<a class="button button-primary" href="' . esc_url( Admin::url( 'edit' ) ) . '">' . esc_html__( 'Add a video', 'aluleth-video' ) . '</a></p></section>';
			return;
		}
		if ( in_array( $folder['state'], array( 'open', 'guard' ), true ) && Storage::private_ids() ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( Storage::state_text( $folder['state'] ) ) . ' <a href="' . esc_url( Admin::url( 'settings' ) ) . '">' . esc_html__( 'Check the protected folder', 'aluleth-video' ) . '</a></p></div>';
		}
		$counts = array();
		foreach ( Stats::per_video( 30, 500 ) as $r ) {
			$counts[ (int) $r['video_id'] ] = (int) $r['views'];
		}
		echo '<p><a class="button button-primary" href="' . esc_url( Admin::url( 'edit' ) ) . '">' . esc_html__( 'Add a video', 'aluleth-video' ) . '</a></p>';
		echo '<div class="alvid-table-wrap"><table class="widefat striped alvid-table"><thead><tr><th scope="col">' . esc_html__( 'Video', 'aluleth-video' ) . '</th><th scope="col">' . esc_html__( 'Source', 'aluleth-video' ) . '</th><th scope="col">' . esc_html__( 'Who may watch', 'aluleth-video' ) . '</th><th scope="col">' . esc_html__( 'Views (30 days)', 'aluleth-video' ) . '</th><th scope="col">' . esc_html__( 'Shortcode', 'aluleth-video' ) . '</th></tr></thead><tbody>';
		foreach ( $videos as $v ) {
			$thumb = $v['poster_id'] ? wp_get_attachment_image(
				$v['poster_id'],
				array( 96, 54 ),
				false,
				array(
					'class' => 'alvid-thumb',
					'alt'   => '',
				)
			) : '<span class="alvid-thumb alvid-thumb--none" aria-hidden="true"></span>';
			$prot  = Videos::streamed( $v ) && Storage::is_private( $v['file_id'] ) ? ' <span class="alvid-pill alvid-pill--lock">' . esc_html__( 'Protected', 'aluleth-video' ) . '</span>' : '';
			echo '<tr><td><div class="alvid-row">' . $thumb . '<div><a class="row-title" href="' . esc_url( Admin::url( 'edit', array( 'id' => $v['id'] ) ) ) . '">' . esc_html( $v['title'] ) . '</a>' . ( $v['duration'] ? '<br><span class="description">' . esc_html( self::duration( $v['duration'] ) ) . '</span>' : '' ) . '</div></div></td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with escaping.
			echo '<td>' . esc_html( self::source_label( $v ) ) . $prot . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with escaping.
			echo '<td>' . esc_html( self::access_label( $v ) ) . '</td>';
			echo '<td>' . esc_html( number_format_i18n( isset( $counts[ $v['id'] ] ) ? $counts[ $v['id'] ] : 0 ) ) . '</td>';
			echo '<td><code class="alvid-code">[aluleth_video id="' . (int) $v['id'] . '"]</code></td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Tab: add or edit a video.
	 *
	 * @return void
	 */
	public static function edit() {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$v  = $id ? Videos::get( $id ) : null;
		if ( $id && ! $v ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'This video was not found.', 'aluleth-video' ) . '</p></div>';
			return;
		}
		$v       = $v ? $v : array_merge(
			Videos::defaults(),
			array(
				'id'    => 0,
				'title' => '',
			)
		);
		$address = 'youtube' === $v['source'] ? 'https://www.youtube.com/watch?v=' . $v['remote'] : ( 'vimeo' === $v['source'] ? 'https://vimeo.com/' . str_replace( ':', '/', $v['remote'] ) : $v['url'] );
		$is_file = 'file' === $v['source'];
		$is_addr = in_array( $v['source'], array( 'youtube', 'vimeo', 'url' ), true );
		echo Admin::form( 'save', 'alvid-form' ) . '<input type="hidden" name="id" value="' . (int) $v['id'] . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with escaping.
		echo '<div class="alvid-grid"><div class="alvid-main">';

		// Video.
		echo '<section class="al-card"><h2>' . esc_html__( 'Video', 'aluleth-video' ) . '</h2>';
		echo '<p><label for="alvid-title">' . esc_html__( 'Title', 'aluleth-video' ) . '</label><input id="alvid-title" name="title" type="text" class="large-text" value="' . esc_attr( $v['title'] ) . '"></p>';
		echo '<fieldset class="alvid-source"><legend>' . esc_html__( 'Where the video is', 'aluleth-video' ) . '</legend>';
		echo '<p><label><input type="radio" name="source_kind" value="file"' . checked( $is_file, true, false ) . '> ' . esc_html__( 'A video or audio file of the media library', 'aluleth-video' ) . '</label></p>';
		$file_name = $v['file_id'] ? basename( (string) get_attached_file( $v['file_id'] ) ) : '';
		echo '<div data-alvid-when="file"><input type="hidden" name="file_id" value="' . (int) $v['file_id'] . '" data-alvid-file><p><button type="button" class="button" data-alvid-pick="file">' . esc_html__( 'Choose a file', 'aluleth-video' ) . '</button> <span class="alvid-filename" data-alvid-file-name>' . esc_html( preg_replace( '/^[a-z0-9]{8}-/', '', $file_name ) ) . '</span></p>';
		echo '<p class="description">' . esc_html__( 'MP4 (H.264 and AAC) plays everywhere. WebM, MOV, MP3, M4A and OGG work too. Large files: upload them with the media library, or by FTP and a media plugin.', 'aluleth-video' ) . '</p></div>';
		echo '<p><label><input type="radio" name="source_kind" value="address"' . checked( $is_addr, true, false ) . '> ' . esc_html__( 'A YouTube or Vimeo video, or the address of a video file or HLS stream (.m3u8)', 'aluleth-video' ) . '</label></p>';
		echo '<p data-alvid-when="address"><label class="screen-reader-text" for="alvid-address">' . esc_html__( 'Address', 'aluleth-video' ) . '</label><input id="alvid-address" name="address" type="url" class="large-text" placeholder="https://www.youtube.com/watch?v=…" value="' . esc_attr( $is_addr ? $address : '' ) . '"></p>';

		/**
		 * More places a video can be (Pro: streaming services). A choice is a radio named source_kind,
		 * and its fields carry data-alvid-when="<its value>".
		 *
		 * @param array $v Video.
		 */
		do_action( 'aluleth_video/source_choices', $v );
		echo '</fieldset>';
		$poster = $v['poster_id'] ? wp_get_attachment_image( $v['poster_id'], 'medium', false, array( 'alt' => '' ) ) : '';
		echo '<div class="alvid-label">' . esc_html__( 'Poster image', 'aluleth-video' ) . '</div><input type="hidden" name="poster_id" value="' . (int) $v['poster_id'] . '" data-alvid-poster><div class="alvid-poster" data-alvid-poster-view>' . $poster . '</div><p><button type="button" class="button" data-alvid-pick="poster">' . esc_html__( 'Choose an image', 'aluleth-video' ) . '</button> <button type="button" class="button-link alvid-danger" data-alvid-clear="poster"' . ( $poster ? '' : ' hidden' ) . '>' . esc_html__( 'Remove', 'aluleth-video' ) . '</button></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with escaping.
		echo '<p class="description">' . esc_html__( 'Shown before the video plays. For YouTube and Vimeo, the video\'s own picture is copied into your media library when you save, so visitors load nothing from these platforms before they press play.', 'aluleth-video' ) . '</p>';
		echo '</section>';

		// Chapters and subtitles.
		echo '<section class="al-card"><h2>' . esc_html__( 'Chapters and subtitles', 'aluleth-video' ) . '</h2>';
		echo '<p><label for="alvid-chapters">' . esc_html__( 'Chapters', 'aluleth-video' ) . '</label><textarea id="alvid-chapters" name="chapters" rows="5" class="large-text code" placeholder="' . esc_attr( implode( "\n", array( '0:00 ' . __( 'Introduction', 'aluleth-video' ), '1:30 ' . __( 'The first steps', 'aluleth-video' ), '12:05 ' . __( 'Questions', 'aluleth-video' ) ) ) ) . '">' . esc_textarea( $v['chapters'] ) . '</textarea></p>';
		echo '<p class="description">' . esc_html__( 'One chapter per line: its time, then its name. They show on the progress bar and in the Chapters menu. Not used for YouTube and Vimeo, which have their own.', 'aluleth-video' ) . '</p>';
		echo '<div class="alvid-label">' . esc_html__( 'Subtitles (.vtt files)', 'aluleth-video' ) . '</div><div class="alvid-tracks" data-alvid-tracks>';
		foreach ( (array) $v['tracks'] as $i => $t ) {
			echo self::track_row( $i, $t ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with escaping.
		}
		echo '</div><p><button type="button" class="button" data-alvid-pick="track">' . esc_html__( 'Add subtitles', 'aluleth-video' ) . '</button></p>';
		$template = self::track_row(
			'__i__',
			array(
				'id'    => 0,
				'lang'  => '',
				'label' => '',
			)
		);
		echo '<template data-alvid-track-template>' . $template . '</template>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with escaping.
		echo '</section>';

		/**
		 * More sections in the main column of a video (Pro).
		 *
		 * @param array $v Video.
		 */
		do_action( 'aluleth_video/edit_main', $v );
		echo '</div><div class="alvid-side">';

		// Who may watch.
		echo '<section class="al-card"><h2>' . esc_html__( 'Who may watch', 'aluleth-video' ) . '</h2><fieldset class="alvid-access"><legend class="screen-reader-text">' . esc_html__( 'Who may watch', 'aluleth-video' ) . '</legend>';
		$choices = array(
			'all'   => __( 'Everyone', 'aluleth-video' ),
			'users' => __( 'Logged-in people', 'aluleth-video' ),
			'roles' => __( 'People with these roles', 'aluleth-video' ),
		);
		$levels  = Videos::levels();
		if ( $levels ) {
			$choices['levels'] = __( 'Members of these levels (Aluleth Membership)', 'aluleth-video' );
		}
		/**
		 * Choices of "Who may watch" (Pro: buyers of a product).
		 *
		 * @param array $choices key => label.
		 */
		$choices = (array) apply_filters( 'aluleth_video/access_choices', $choices );
		foreach ( $choices as $key => $label ) {
			echo '<p><label><input type="radio" name="access" value="' . esc_attr( $key ) . '"' . checked( $v['access'], $key, false ) . '> ' . esc_html( $label ) . '</label></p>';
			if ( 'roles' === $key ) {
				echo '<div class="alvid-sub" data-alvid-for="roles">';
				foreach ( wp_roles()->get_names() as $role => $name ) {
					echo '<label><input type="checkbox" name="roles[]" value="' . esc_attr( $role ) . '"' . checked( in_array( $role, (array) $v['roles'], true ), true, false ) . '> ' . esc_html( translate_user_role( $name ) ) . '</label><br>';
				}
				echo '</div>';
			}
			if ( 'levels' === $key ) {
				echo '<div class="alvid-sub" data-alvid-for="levels">';
				foreach ( $levels as $lid => $name ) {
					echo '<label><input type="checkbox" name="levels[]" value="' . (int) $lid . '"' . checked( in_array( (int) $lid, array_map( 'intval', (array) $v['levels'] ), true ), true, false ) . '> ' . esc_html( $name ) . '</label><br>';
				}
				echo '</div>';
			}
			/**
			 * More fields under a choice of "Who may watch".
			 *
			 * @param string $key Choice.
			 * @param array  $v   Video.
			 */
			do_action( 'aluleth_video/access_fields', $key, $v );
		}
		echo '</fieldset><p><label for="alvid-denied">' . esc_html__( 'Text for the others', 'aluleth-video' ) . '</label><textarea id="alvid-denied" name="denied" rows="2" class="large-text" placeholder="' . esc_attr__( 'Log in to watch this video.', 'aluleth-video' ) . '">' . esc_textarea( $v['denied'] ) . '</textarea></p>';
		echo '<p class="description">' . esc_html__( 'Administrators always see the video.', 'aluleth-video' ) . '</p>';
		echo '<p class="description" data-alvid-when="address">' . esc_html__( 'Public playback: for a YouTube or Vimeo video or the address of a file on another site, these rules only keep the video out of the pages of this site. It stays public where it is hosted: anyone with its address can watch it there.', 'aluleth-video' ) . '</p></section>';

		// Protection.
		echo '<section class="al-card"><h2>' . esc_html__( 'Protection', 'aluleth-video' ) . '</h2>';
		echo '<p><label><input type="checkbox" name="protect" value="1"' . checked( $v['protect'], true, false ) . '> ' . esc_html__( 'Protect the file of this video', 'aluleth-video' ) . '</label></p>';
		echo '<p class="description">' . esc_html__( 'The file moves to a protected folder and plays through short-lived links made for each viewer: no address of the file in the page, no download button, no playing from another site or from a copied link. Only for files of the media library. No player can stop a screen recording.', 'aluleth-video' ) . '</p>';
		$folder = Storage::last_check();
		if ( 'closed' !== $folder['state'] ) {
			echo '<p class="alvid-warn">' . esc_html( Storage::state_text( $folder['state'] ) ) . ' ' . esc_html__( 'Files are protected only once the folder is checked and closed:', 'aluleth-video' ) . ' <a href="' . esc_url( Admin::url( 'settings' ) ) . '">' . esc_html__( 'Check the protected folder', 'aluleth-video' ) . '</a></p>';
		}
		if ( ! Settings::get( 'protect' ) ) {
			echo '<p class="alvid-warn">' . esc_html__( 'File protection is turned off for the whole site in Settings.', 'aluleth-video' ) . ' ' . esc_html__( 'A file already in the protected folder keeps playing through protected links until this video is saved: it then moves back to the media library.', 'aluleth-video' ) . '</p>';
		}
		echo '</section>';

		// Display.
		echo '<section class="al-card"><h2>' . esc_html__( 'Display', 'aluleth-video' ) . '</h2>';
		echo '<p><label for="alvid-ratio">' . esc_html__( 'Shape', 'aluleth-video' ) . '</label><select id="alvid-ratio" name="ratio">';
		foreach ( array(
			'auto' => __( 'Wide (16:9)', 'aluleth-video' ),
			'4:3'  => '4:3',
			'1:1'  => __( 'Square (1:1)', 'aluleth-video' ),
			'9:16' => __( 'Vertical (9:16)', 'aluleth-video' ),
			'21:9' => __( 'Cinema (21:9)', 'aluleth-video' ),
		) as $k => $label ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $v['ratio'], $k, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></p>';
		echo '<p><label for="alvid-start">' . esc_html__( 'Start at (m:ss)', 'aluleth-video' ) . '</label><input id="alvid-start" name="start" type="text" class="small-text" value="' . esc_attr( $v['start'] ? gmdate( $v['start'] >= 3600 ? 'G:i:s' : 'i:s', $v['start'] ) : '' ) . '" placeholder="0:00"></p>';
		echo '<p><label><input type="checkbox" name="autoplay" value="1"' . checked( $v['autoplay'], true, false ) . '> ' . esc_html__( 'Play by itself when it comes into view (without sound)', 'aluleth-video' ) . '</label><br>';
		echo '<label><input type="checkbox" name="muted" value="1"' . checked( $v['muted'], true, false ) . '> ' . esc_html__( 'Start without sound', 'aluleth-video' ) . '</label><br>';
		echo '<label><input type="checkbox" name="loop" value="1"' . checked( $v['loop'], true, false ) . '> ' . esc_html__( 'Play again from the start at the end', 'aluleth-video' ) . '</label></p>';
		echo '<p><label for="alvid-sticky">' . esc_html__( 'Small player in the corner while scrolling', 'aluleth-video' ) . '</label><select id="alvid-sticky" name="sticky">';
		foreach ( array(
			'default' => __( 'As in the settings', 'aluleth-video' ),
			'on'      => __( 'Yes', 'aluleth-video' ),
			'off'     => __( 'No', 'aluleth-video' ),
		) as $k => $label ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $v['sticky'], $k, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></p></section>';
		/**
		 * More sections in the side column of a video (Pro).
		 *
		 * @param array $v Video.
		 */
		do_action( 'aluleth_video/edit_side', $v );
		echo '</div></div>';
		echo '<p class="alvid-submit"><button class="button button-primary">' . esc_html( $v['id'] ? __( 'Save the video', 'aluleth-video' ) : __( 'Add the video', 'aluleth-video' ) ) . '</button>';
		if ( $v['id'] ) {
			echo ' <span class="alvid-use">' . esc_html__( 'Show it with the "Video player" block, or this shortcode:', 'aluleth-video' ) . ' <code class="alvid-code">[aluleth_video id="' . (int) $v['id'] . '"]</code></span>';
		}
		echo '</p></form>';
		if ( $v['id'] ) {
			echo '<section class="al-card alvid-preview"><h2>' . esc_html__( 'Preview', 'aluleth-video' ) . '</h2>' . Player::render( $v['id'] ) . '</section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with escaping.
			$t = Stats::totals( 30, $v['id'] );
			/* translators: 1: views, 2: watch time */
			echo '<p class="description">' . esc_html( sprintf( __( 'Last 30 days: %1$s views, %2$s watched.', 'aluleth-video' ), number_format_i18n( $t['views'] ), self::duration( $t['watched'] ) ) ) . ' <a href="' . esc_url( Admin::url( 'stats', array( 'video' => $v['id'] ) ) ) . '">' . esc_html__( 'Statistics', 'aluleth-video' ) . '</a></p>';
			echo Admin::form( 'delete', 'alvid-delete' ) . '<input type="hidden" name="id" value="' . (int) $v['id'] . '"><button class="button alvid-danger" data-alvid-confirm>' . esc_html__( 'Delete the video', 'aluleth-video' ) . '</button></form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with escaping.
		}
	}

	/**
	 * One row of subtitles.
	 *
	 * @param int|string $i Index.
	 * @param array      $t id, lang, label.
	 * @return string
	 */
	private static function track_row( $i, array $t ) {
		$name = $t['id'] ? basename( (string) get_attached_file( (int) $t['id'] ) ) : '';
		$base = 'tracks[' . $i . ']';
		return '<div class="alvid-track"><input type="hidden" name="' . esc_attr( $base ) . '[id]" value="' . (int) $t['id'] . '" data-alvid-track-id><span class="alvid-filename" data-alvid-track-name>' . esc_html( $name ) . '</span>'
			. '<label>' . esc_html__( 'Language code', 'aluleth-video' ) . ' <input type="text" class="small-text" name="' . esc_attr( $base ) . '[lang]" value="' . esc_attr( $t['lang'] ) . '" placeholder="fr" maxlength="10"></label>'
			. '<label>' . esc_html__( 'Name in the menu', 'aluleth-video' ) . ' <input type="text" name="' . esc_attr( $base ) . '[label]" value="' . esc_attr( $t['label'] ) . '" placeholder="Français" maxlength="40"></label>'
			. '<button type="button" class="button-link alvid-danger" data-alvid-remove-track>' . esc_html__( 'Remove', 'aluleth-video' ) . '</button></div>';
	}

	/**
	 * Tab: statistics.
	 *
	 * @return void
	 */
	public static function stats() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$days = isset( $_GET['days'] ) ? absint( $_GET['days'] ) : 30;
		$days = in_array( $days, array( 7, 30, 90, 365 ), true ) ? $days : 30;
		$vid  = isset( $_GET['video'] ) ? absint( $_GET['video'] ) : 0;
		// phpcs:enable
		$one = $vid ? Videos::get( $vid ) : null;
		$vid = $one ? $vid : 0;
		if ( ! Settings::get( 'stats' ) ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html__( 'Statistics are turned off in Settings: nothing new is counted.', 'aluleth-video' ) . '</p></div>';
		}
		echo '<form method="get" class="alvid-filter"><input type="hidden" name="page" value="' . esc_attr( Admin::PAGE ) . '"><input type="hidden" name="tab" value="stats">';
		echo '<label for="alvid-days">' . esc_html__( 'Period', 'aluleth-video' ) . '</label> <select id="alvid-days" name="days">';
		foreach ( array( 7, 30, 90, 365 ) as $d ) {
			/* translators: %d: number of days */
			echo '<option value="' . (int) $d . '"' . selected( $days, $d, false ) . '>' . esc_html( sprintf( _n( 'Last %d day', 'Last %d days', $d, 'aluleth-video' ), $d ) ) . '</option>';
		}
		echo '</select> <label for="alvid-video">' . esc_html__( 'Video', 'aluleth-video' ) . '</label> <select id="alvid-video" name="video"><option value="0">' . esc_html__( 'Every video', 'aluleth-video' ) . '</option>';
		foreach ( Videos::all() as $v ) {
			echo '<option value="' . (int) $v['id'] . '"' . selected( $vid, $v['id'], false ) . '>' . esc_html( $v['title'] ) . '</option>';
		}
		echo '</select> <button class="button">' . esc_html__( 'Show', 'aluleth-video' ) . '</button></form>';
		$t = Stats::totals( $days, $vid );
		echo '<div class="alvid-cards">';
		$cards = array(
			array( __( 'Views', 'aluleth-video' ), number_format_i18n( $t['views'] ) ),
			array( __( 'Viewers', 'aluleth-video' ), number_format_i18n( $t['viewers'] ) ),
			array( __( 'Watch time', 'aluleth-video' ), self::duration( $t['watched'] ) ),
			array( __( 'Watched on average', 'aluleth-video' ), number_format_i18n( 100 * $t['completion'] ) . ' %' ),
		);
		foreach ( $cards as $c ) {
			echo '<div class="al-card alvid-card"><span class="alvid-card__label">' . esc_html( $c[0] ) . '</span><strong class="alvid-card__value">' . esc_html( $c[1] ) . '</strong></div>';
		}
		echo '</div>';
		$series = Stats::per_day( $days, $vid );
		$max    = max( 1, max( $series ) );
		echo '<section class="al-card"><h2>' . esc_html__( 'Views per day', 'aluleth-video' ) . '</h2><div class="alvid-chart" role="img" aria-label="' . esc_attr__( 'Views per day', 'aluleth-video' ) . '">';
		foreach ( $series as $day => $n ) {
			$label = wp_date( get_option( 'date_format' ), strtotime( $day . ' 12:00:00' ) ) . ': ' . $n;
			echo '<span class="alvid-chart__bar" style="height:' . esc_attr( (string) round( 100 * $n / $max, 1 ) ) . '%" title="' . esc_attr( $label ) . '"></span>';
		}
		echo '</div></section>';
		echo '<section class="al-card"><h2>' . esc_html__( 'How far people watch', 'aluleth-video' ) . '</h2><ul class="alvid-reach">';
		foreach ( $t['reached'] as $pct => $n ) {
			$share = $t['views'] ? round( 100 * $n / $t['views'] ) : 0;
			/* translators: %d: percentage of the video */
			echo '<li><span>' . esc_html( sprintf( __( '%d %% of the video', 'aluleth-video' ), $pct ) ) . '</span><span class="alvid-reach__bar"><span style="width:' . (int) $share . '%"></span></span><span>' . esc_html( $share . ' %' ) . '</span></li>';
		}
		echo '</ul><p class="description">' . esc_html__( 'Share of the views that reached each point. For YouTube and Vimeo, the time comes from their player once the visitor presses play: how long and how far are counted as for files, and a view whose player sent no time counts only the play.', 'aluleth-video' ) . '</p></section>';
		if ( ! $vid ) {
			$rows = Stats::per_video( $days, 50 );
			echo '<section class="al-card"><h2>' . esc_html__( 'Most watched', 'aluleth-video' ) . '</h2>';
			if ( 50 === count( $rows ) ) {
				echo '<p class="description">' . esc_html__( 'The 50 most watched videos of the period. Choose a video above for its own numbers.', 'aluleth-video' ) . '</p>';
			}
			if ( ! $rows ) {
				echo '<p>' . esc_html__( 'No views in this period yet.', 'aluleth-video' ) . '</p>';
			} else {
				echo '<div class="alvid-table-wrap"><table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Video', 'aluleth-video' ) . '</th><th scope="col">' . esc_html__( 'Views', 'aluleth-video' ) . '</th><th scope="col">' . esc_html__( 'Viewers', 'aluleth-video' ) . '</th><th scope="col">' . esc_html__( 'Watch time', 'aluleth-video' ) . '</th><th scope="col">' . esc_html__( 'Watched on average', 'aluleth-video' ) . '</th></tr></thead><tbody>';
				foreach ( $rows as $r ) {
					$v = Videos::get( (int) $r['video_id'] );
					echo '<tr><td>' . ( $v ? '<a href="' . esc_url(
						Admin::url(
							'stats',
							array(
								'video' => $v['id'],
								'days'  => $days,
							)
						)
					) . '">' . esc_html( $v['title'] ) . '</a>' : esc_html__( '(deleted)', 'aluleth-video' ) ) . '</td><td>' . esc_html( number_format_i18n( (int) $r['views'] ) ) . '</td><td>' . esc_html( number_format_i18n( (int) $r['viewers'] ) ) . '</td><td>' . esc_html( self::duration( (int) $r['watched'] ) ) . '</td><td>' . esc_html( number_format_i18n( 100 * (float) $r['completion'] ) . ' %' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with escaping.
				}
				echo '</tbody></table></div>';
			}
			echo '</section>';
		}
		/* translators: %d: number of days */
		echo '<p class="description">' . esc_html( sprintf( __( 'A view is one play of a video on one page. Each view keeps the video, the page, the kind of device, how long and how far it was watched, and when. No IP address is kept: a visitor is a random id kept by their browser. A view of a logged-in person is linked to their account (user id), so administrators can see whose views they are: Aluleth Video Pro lists them by name and email and puts them in its CSV file. Views older than %d days are deleted (Settings › Statistics).', 'aluleth-video' ), (int) Settings::get( 'stats_days' ) ) ) . '</p>';
	}

	/**
	 * Tab: settings.
	 *
	 * @return void
	 */
	public static function settings() {
		$s = Settings::all();
		echo Admin::form( 'settings', 'alvid-settings' ) . '<div class="alvid-grid alvid-grid--settings">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with escaping.
		// Look.
		echo '<section class="al-card"><h2>' . esc_html__( 'Look', 'aluleth-video' ) . '</h2>';
		echo '<p><label for="alvid-accent">' . esc_html__( 'Accent colour', 'aluleth-video' ) . '</label><input id="alvid-accent" name="accent" type="color" value="' . esc_attr( $s['accent'] ) . '"></p>';
		$logo = $s['logo_id'] ? wp_get_attachment_image( $s['logo_id'], 'thumbnail', false, array( 'alt' => '' ) ) : '';
		echo '<div class="alvid-label">' . esc_html__( 'Logo on the videos', 'aluleth-video' ) . '</div><input type="hidden" name="logo_id" value="' . (int) $s['logo_id'] . '" data-alvid-poster><div class="alvid-poster alvid-poster--small" data-alvid-poster-view>' . $logo . '</div><p><button type="button" class="button" data-alvid-pick="poster">' . esc_html__( 'Choose an image', 'aluleth-video' ) . '</button> <button type="button" class="button-link alvid-danger" data-alvid-clear="poster"' . ( $logo ? '' : ' hidden' ) . '>' . esc_html__( 'Remove', 'aluleth-video' ) . '</button></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with escaping.
		echo '<p><label for="alvid-logo-link">' . esc_html__( 'Link of the logo (optional)', 'aluleth-video' ) . '</label><input id="alvid-logo-link" name="logo_link" type="url" class="regular-text" value="' . esc_attr( $s['logo_link'] ) . '" placeholder="https://"></p>';
		echo '<p><label for="alvid-speeds">' . esc_html__( 'Speeds in the menu', 'aluleth-video' ) . '</label><input id="alvid-speeds" name="speeds" type="text" class="regular-text" value="' . esc_attr( implode( ', ', array_map( 'strval', (array) $s['speeds'] ) ) ) . '"></p>';
		echo '<p><label><input type="checkbox" name="sticky" value="1"' . checked( $s['sticky'], true, false ) . '> ' . esc_html__( 'Small player in the corner while a video plays and the page scrolls', 'aluleth-video' ) . '</label><br>';
		echo '<label><input type="checkbox" name="keyboard" value="1"' . checked( $s['keyboard'], true, false ) . '> ' . esc_html__( 'Keyboard shortcuts (space, arrows, M, F, C, 0–9)', 'aluleth-video' ) . '</label></p></section>';
		// Protection.
		$check = Storage::last_check();
		echo '<section class="al-card"><h2>' . esc_html__( 'Protection', 'aluleth-video' ) . '</h2>';
		echo '<p><label><input type="checkbox" name="protect" value="1"' . checked( $s['protect'], true, false ) . '> ' . esc_html__( 'Protect the files of videos that ask for it', 'aluleth-video' ) . '</label><br>';
		echo '<label><input type="checkbox" name="no_menu" value="1"' . checked( $s['no_menu'], true, false ) . '> ' . esc_html__( 'No right-click menu on the player (no "Save video as")', 'aluleth-video' ) . '</label></p>';
		echo '<p><label for="alvid-minutes">' . esc_html__( 'A link to a protected file works for (minutes)', 'aluleth-video' ) . '</label><input id="alvid-minutes" name="link_minutes" type="number" min="15" max="1440" class="small-text" value="' . (int) $s['link_minutes'] . '"></p>';
		echo '<p class="description">' . esc_html__( 'The player asks for a new link by itself when a video is paused longer than that.', 'aluleth-video' ) . '</p>';
		echo '<p><label for="alvid-sendfile">' . esc_html__( 'Who sends the files', 'aluleth-video' ) . '</label><select id="alvid-sendfile" name="sendfile">';
		foreach ( array(
			'php'        => __( 'WordPress, in pieces of 4 MB (works everywhere)', 'aluleth-video' ),
			'x-sendfile' => __( 'The web server: X-Sendfile (Apache with mod_xsendfile, LiteSpeed)', 'aluleth-video' ),
			'x-accel'    => __( 'The web server: X-Accel-Redirect (Nginx, with the rule below)', 'aluleth-video' ),
		) as $k => $label ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $s['sendfile'], $k, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></p>';
		$tone = array(
			'closed'  => 'good',
			'open'    => 'bad',
			'guard'   => 'bad',
			'unknown' => 'warn',
		);
		$text = Storage::check_text( $check );
		echo '<p class="alvid-state alvid-state--' . esc_attr( isset( $tone[ $check['state'] ] ) ? $tone[ $check['state'] ] : 'warn' ) . '">' . esc_html( $text ) . ( $check['time'] ? ' <span class="description">' . esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $check['time'] ) ) . '</span>' : '' ) . '</p>';
		echo '<p class="description">' . esc_html__( 'Check the folder before you protect the first video: a file is protected, and a stream encrypted, only once a check found the folder closed. The check asks for four test files of the folder over the web (an original, a segment and a key file of a stream), as a visitor would; each one must be refused.', 'aluleth-video' ) . '</p>';
		if ( $check['answers'] ) {
			echo '<ul class="alvid-checks">';
			foreach ( Storage::probes() as $probe ) {
				$code = isset( $check['answers'][ $probe ] ) ? (int) $check['answers'][ $probe ] : 0;
				/* translators: 1: test file, 2: HTTP status, or "no answer" */
				echo '<li><code>' . esc_html( $probe ) . '</code> ' . esc_html( $code ? sprintf( __( 'answered %d', 'aluleth-video' ), $code ) : __( 'no answer', 'aluleth-video' ) ) . '</li>';
			}
			echo '</ul>';
		}
		echo '<details class="alvid-more"><summary>' . esc_html__( 'Check it yourself', 'aluleth-video' ) . '</summary><p class="description">' . esc_html__( 'Open these addresses in a private window: each one must show an error page (403 Forbidden or 404), never the words aluleth-video-check.', 'aluleth-video' ) . '</p><pre class="alvid-pre">' . esc_html( implode( "\n", Storage::probe_urls() ) ) . '</pre></details>';
		echo '<details class="alvid-more"><summary>' . esc_html__( 'Rule for Nginx', 'aluleth-video' ) . '</summary><pre class="alvid-pre">' . esc_html( Storage::nginx_rule() ) . '</pre></details>';
		echo '</section>';
		// Statistics.
		echo '<section class="al-card"><h2>' . esc_html__( 'Statistics', 'aluleth-video' ) . '</h2>';
		echo '<p><label><input type="checkbox" name="stats" value="1"' . checked( $s['stats'], true, false ) . '> ' . esc_html__( 'Count views and watch time', 'aluleth-video' ) . '</label></p>';
		echo '<p><label for="alvid-days-keep">' . esc_html__( 'Keep the views for (days)', 'aluleth-video' ) . '</label><input id="alvid-days-keep" name="stats_days" type="number" min="30" max="1825" class="small-text" value="' . (int) $s['stats_days'] . '"></p>';
		echo '<p class="description">' . esc_html__( 'No IP address is kept: a visitor is a random id kept by their browser. Views of logged-in people are linked to their account (user id): administrators can see them, and Aluleth Video Pro shows their name and email and exports them in a CSV file. Views older than this are deleted every day; a person\'s views are in the WordPress export and erase tools.', 'aluleth-video' ) . '</p></section>';
		/**
		 * More sections in the settings (Pro).
		 *
		 * @param array $s Settings.
		 */
		do_action( 'aluleth_video/settings_sections', $s );
		echo '</div><p><button class="button button-primary">' . esc_html__( 'Save the settings', 'aluleth-video' ) . '</button></p></form>';
		echo Admin::form( 'check', 'alvid-inline' ) . '<button class="button">' . esc_html__( 'Check the protected folder', 'aluleth-video' ) . '</button></form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with escaping.
	}
}
