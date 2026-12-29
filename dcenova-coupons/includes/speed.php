<?php
/**
 * 2.25.0: a faster first screen on phones (owner, 29/12). Nothing looks different; three things load sooner or smaller:
 *
 * 1. The stylesheet of the WPConsent cookie bar is asked for at once. WPConsent asks for it only after its script has
 *    run, behind the measuring scripts, and the bar's text is the largest text of a phone's first screen. Its text,
 *    buttons and how a choice is stored are not touched.
 * 2. The theme's font (Manrope) comes as a small file with the letters the site uses; the theme's full file is only
 *    fetched for a page with other letters.
 * 3. Store logos and product pictures are served as light WebP copies. The originals stay as they are.
 *
 * @package DCENOVA_Coupons
 */

defined( 'ABSPATH' ) || exit;

/* ---------- 1. Cookie bar ---------- */

/** Address of the cookie bar's stylesheet, exactly as WPConsent's own script builds it ('' when not known). */
function dcn_speed_cookie_css_url() {
	$data = (string) wp_scripts()->get_data( 'wpconsent-frontend-js', 'data' );
	if ( ! preg_match( '/var wpconsent\s*=\s*(\{.*\});/', $data, $m ) ) {
		return '';
	}
	$cfg = json_decode( $m[1], true );
	if ( empty( $cfg['css_url'] ) || empty( $cfg['enable_consent_banner'] ) || 0 !== strpos( $cfg['css_url'], home_url( '/' ) ) ) {
		return '';
	}
	return $cfg['css_url'] . ( empty( $cfg['css_version'] ) ? '' : '?ver=' . rawurlencode( $cfg['css_version'] ) );
}

add_action( 'wp_head', 'dcn_speed_cookie_preload', 2 );
function dcn_speed_cookie_preload() {
	$url = dcn_speed_cookie_css_url();
	if ( '' === $url && wp_script_is( 'wpconsent-frontend-js', 'registered' ) ) {
		$url = (string) get_option( 'dcn_cookie_css', '' ); // known from an earlier page, see below
	}
	if ( '' !== $url ) {
		echo '<link rel="preload" href="' . esc_url( $url ) . '" as="style" />' . "\n";
	}
}

/* WPConsent may only fill in its settings after the head: remember the address for the next page. */
add_action( 'wp_footer', 'dcn_speed_cookie_remember', 999 );
function dcn_speed_cookie_remember() {
	if ( ! wp_script_is( 'wpconsent-frontend-js', 'registered' ) ) {
		return;
	}
	$url = dcn_speed_cookie_css_url();
	if ( get_option( 'dcn_cookie_css', '' ) !== $url ) {
		update_option( 'dcn_cookie_css', $url );
	}
}

/* ---------- 2. Font ---------- */

/** The letters in fonts/manrope-latin.woff2, and the other letters the theme's own file has. */
const DCN_FONT_LATIN = 'U+0020-007E,U+00A0-00FF,U+0131,U+0152-0153,U+2010-2015,U+2018-201E,U+2020-2022,U+2026,U+2030,U+2032-2033,U+2039-203A,U+20AC,U+2122,U+2190-2193,U+2212';
const DCN_FONT_REST  = 'U+0100-0130,U+0132-0151,U+0154-058F,U+1E00-1EFF,U+2070-20AB,U+20AD-20CF';

/** Splits the Manrope rule in two. Anything that does not look as expected is given back unchanged. */
function dcn_speed_font_css( $css ) {
	$out = preg_replace_callback(
		'/@font-face\{[^{}]*\}/',
		function ( $m ) {
			$rule = $m[0];
			if ( ! preg_match( '/font-family:\s*["\']?Manrope["\']?\s*;/i', $rule ) || false !== stripos( $rule, 'unicode-range' ) || false !== stripos( $rule, 'font-style:italic' ) ) {
				return $rule;
			}
			$latin = preg_replace( '#url\(\s*[\'"]?[^\'")]*Manrope-VariableFont_wght\.woff2[\'"]?\s*\)#i', "url('" . esc_url( DCN_URL . 'fonts/manrope-latin.woff2' ) . "')", $rule, 1, $n );
			if ( ! $n ) {
				return $rule;
			}
			$with = function ( $r, $range ) {
				return rtrim( substr( $r, 0, -1 ), '; ' ) . ';unicode-range:' . $range . ';}';
			};
			return $with( $latin, DCN_FONT_LATIN ) . "\n" . $with( $rule, DCN_FONT_REST );
		},
		(string) $css
	);
	return null === $out ? $css : $out;
}

add_action( 'init', 'dcn_speed_font_hook' );
function dcn_speed_font_hook() {
	if ( file_exists( DCN_DIR . 'fonts/manrope-latin.woff2' ) && remove_action( 'wp_head', 'wp_print_font_faces', 50 ) ) {
		add_action( 'wp_head', 'dcn_speed_print_fonts', 50 );
	}
}
function dcn_speed_print_fonts() {
	ob_start();
	wp_print_font_faces();
	echo dcn_speed_font_css( ob_get_clean() ); // phpcs:ignore WordPress.Security.EscapeOutput -- WordPress' own output
}

/* ---------- 3. Light copies of logos and product pictures ---------- */

/** What is stored for a picture: array( 'src' => file name, 'files' => array( 300 => array( name, width ) ) ), or null when not made yet. */
function dcn_light_info( $att ) {
	$info = get_post_meta( $att, '_dcn_light', true );
	$file = (string) get_post_meta( $att, '_wp_attached_file', true );
	return is_array( $info ) && isset( $info['src'], $info['files'] ) && wp_basename( $file ) === $info['src'] ? $info : null;
}

/** Makes the light copies of one picture. A copy that is not clearly smaller than what is shown now is not kept. */
function dcn_light_make( $att ) {
	$file = get_attached_file( $att );
	if ( ! $file || ! file_exists( $file ) ) {
		return false;
	}
	$info = array( 'src' => wp_basename( $file ), 'files' => array() );
	// Stored first: a picture that stops PHP (too large) is not tried again and again.
	update_post_meta( $att, '_dcn_light', $info );
	$type = get_post_mime_type( $att );
	if ( ! in_array( $type, array( 'image/jpeg', 'image/png', 'image/webp' ), true ) || ! wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) ) ) {
		return true;
	}
	$medium = image_get_intermediate_size( $att, 'medium' );
	$shown  = $medium && ! empty( $medium['file'] ) ? dirname( $file ) . '/' . wp_basename( $medium['file'] ) : $file;
	$shown  = file_exists( $shown ) ? (int) filesize( $shown ) : (int) filesize( $file );
	foreach ( array( 300, 480 ) as $max ) {
		$editor = wp_get_image_editor( $file );
		if ( is_wp_error( $editor ) ) {
			break;
		}
		$size = $editor->get_size();
		$big  = max( (int) $size['width'], (int) $size['height'] );
		if ( 480 === $max && ( $big <= 300 || empty( $info['files'][300] ) ) ) {
			break;
		}
		if ( $big > $max && is_wp_error( $editor->resize( $max, $max, false ) ) ) {
			break;
		}
		if ( $big <= $max && 'image/png' === $type && "\x03" === (string) file_get_contents( $file, false, null, 25, 1 ) ) {
			break; // a small PNG with a colour table: light already, and GD cannot save it as WebP
		}
		$editor->set_quality( 82 );
		$to    = dirname( $file ) . '/' . pathinfo( $file, PATHINFO_FILENAME ) . '-dcnlight' . $max . '.webp';
		$saved = $editor->save( $to, 'image/webp' );
		if ( is_wp_error( $saved ) || empty( $saved['path'] ) || ! file_exists( $saved['path'] ) ) {
			break;
		}
		$bytes = (int) filesize( $saved['path'] );
		if ( ! $bytes || 'image/webp' !== $saved['mime-type'] || ( 300 === $max && $bytes > 0.9 * $shown ) ) {
			wp_delete_file( $saved['path'] );
			break;
		}
		$info['files'][ $max ] = array( wp_basename( $saved['path'] ), (int) $saved['width'] );
	}
	update_post_meta( $att, '_dcn_light', $info );
	return true;
}

/**
 * Shows the light copy in an <img> made by WordPress; without one the tag stays as it is.
 *
 * @param bool $two Offer the 480px copy too (product pictures are shown larger than logos).
 */
function dcn_light_img( $html, $att, $two = false ) {
	$info = $html && $att && ! is_admin() ? dcn_light_info( $att ) : null;
	if ( ! $info || empty( $info['files'][300] ) ) {
		return $html;
	}
	$rel  = (string) get_post_meta( $att, '_wp_attached_file', true );
	$dir  = trim( dirname( $rel ), '.' );
	$up   = wp_get_upload_dir();
	$urls = array();
	foreach ( $info['files'] as $max => $f ) {
		$path = ( '' === $dir ? '' : trailingslashit( $dir ) ) . $f[0];
		if ( file_exists( trailingslashit( $up['basedir'] ) . $path ) ) {
			$urls[ $max ] = array( set_url_scheme( trailingslashit( $up['baseurl'] ) . $path ), (int) $f[1] );
		}
	}
	if ( empty( $urls[300] ) ) {
		return $html;
	}
	$srcset = $two && ! empty( $urls[480] ) ? $urls[300][0] . ' ' . $urls[300][1] . 'w, ' . $urls[480][0] . ' ' . $urls[480][1] . 'w' : '';
	$tag    = new WP_HTML_Tag_Processor( $html );
	if ( ! $tag->next_tag( 'img' ) ) {
		return $html;
	}
	$tag->set_attribute( 'src', $urls[300][0] );
	if ( $srcset ) {
		$tag->set_attribute( 'srcset', $srcset );
		if ( ! $tag->get_attribute( 'sizes' ) ) {
			$tag->set_attribute( 'sizes', 'lazy' === $tag->get_attribute( 'loading' ) ? 'auto, 300px' : '300px' );
		}
	} else {
		$tag->remove_attribute( 'srcset' );
		$tag->remove_attribute( 'sizes' );
	}
	return $tag->get_updated_html();
}

/** Pictures the site shows that have no light copy yet (or whose file was replaced). */
function dcn_light_todo() {
	$ids = array();
	foreach ( get_posts( array( 'post_type' => 'dcn_store', 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids', 'no_found_rows' => true ) ) as $sid ) {
		$ids[] = (int) get_post_thumbnail_id( $sid );
		foreach ( (array) get_post_meta( $sid, '_dcn_products', true ) as $it ) {
			$ids[] = is_array( $it ) && ! empty( $it['image'] ) ? (int) $it['image'] : 0;
		}
	}
	$ids = array_unique( array_filter( $ids ) );
	update_meta_cache( 'post', $ids );
	return array_values(
		array_filter(
			$ids,
			function ( $id ) {
				return ! dcn_light_info( $id ) && file_exists( (string) get_attached_file( $id ) );
			}
		)
	);
}

/* In the background, about 20 seconds at a time; every hour for new logos. */
add_action( 'dcn_light_batch', 'dcn_light_batch' );
add_action( 'dcn_hourly_batch', 'dcn_light_batch', 60 );
function dcn_light_batch() {
	if ( ! dcn_light_lock() ) {
		return;
	}
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$end  = microtime( true ) + 20;
	$todo = dcn_light_todo();
	while ( $todo && microtime( true ) < $end ) {
		dcn_light_make( array_shift( $todo ) );
	}
	delete_transient( 'dcn_light_lock' );
	if ( $todo ) {
		if ( ! wp_next_scheduled( 'dcn_light_batch' ) ) {
			wp_schedule_single_event( time() + 30, 'dcn_light_batch' );
		}
		return;
	}
	if ( ! get_option( 'dcn_light_done' ) ) {
		// All copies are there for the first time: visitors get pages that use them.
		update_option( 'dcn_light_done', 1 );
		dcn_bump_cache_version();
		do_action( 'litespeed_purge_all' );
	}
}
function dcn_light_lock() {
	if ( get_transient( 'dcn_light_lock' ) ) {
		return false;
	}
	set_transient( 'dcn_light_lock', 1, 5 * MINUTE_IN_SECONDS );
	return true;
}

/* First time after the update: start soon, not only at the next hourly round. */
add_action( 'init', 'dcn_light_first', 20 );
function dcn_light_first() {
	if ( ! get_option( 'dcn_light_done' ) && ! wp_next_scheduled( 'dcn_light_batch' ) ) {
		wp_schedule_single_event( time() + 60, 'dcn_light_batch' );
	}
}

/* A deleted picture takes its light copies with it. */
add_action( 'delete_attachment', 'dcn_light_delete' );
function dcn_light_delete( $att ) {
	$info = get_post_meta( $att, '_dcn_light', true );
	$file = get_attached_file( $att );
	if ( $file && is_array( $info ) && ! empty( $info['files'] ) ) {
		foreach ( $info['files'] as $f ) {
			wp_delete_file( dirname( $file ) . '/' . wp_basename( $f[0] ) );
		}
	}
}

/* ---------- Fix: wide logos in the tiles of the homepage banner ---------- */

/* A wide logo that fills its own colour (Hume Health) was cut to the middle letters, one without a known background was squeezed: show all of it. */
add_action( 'wp_enqueue_scripts', 'dcn_speed_tile_style', 30 );
function dcn_speed_tile_style() {
	wp_add_inline_style( 'dcenova-coupons', '.dcn .dcn-htile__logo:not(.dcn-lb--square):not(.dcn-lb--photo) img { object-fit: contain; }' );
}
