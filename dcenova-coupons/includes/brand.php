<?php
/**
 * 2.10: DCENOVA logo (D + %), site icon, share previews (Open Graph), live store suggestions,
 * and the slim sticky bar on phones.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ---------- Logo ---------- */

/** Inline copy of a logo file, with its clip ids made unique (the logo can appear several times on a page). */
function dcn_logo_inline( $file, $class ) {
	static $files = array();
	static $n     = 0;
	if ( ! isset( $files[ $file ] ) ) {
		$path            = DCN_DIR . 'assets/logo/' . $file;
		$files[ $file ] = file_exists( $path ) ? (string) file_get_contents( $path ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions
	}
	if ( '' === $files[ $file ] ) {
		return '';
	}
	++$n;
	$svg = preg_replace( "/id='([a-z]+)'/", "id='$1-" . $n . "'", $files[ $file ] );
	$svg = preg_replace( '/url\(#([a-z]+)\)/', 'url(#$1-' . $n . ')', $svg );
	return str_replace( '<svg ', '<svg class="' . esc_attr( $class ) . '" aria-hidden="true" focusable="false" ', $svg );
}

/** The cut D on its own (white D, green cut) - phone bar. */
function dcn_logo_mark_svg( $on_dark = true, $class = 'dcn-logo-mark' ) {
	return dcn_logo_inline( $on_dark ? 'mark-dark.svg' : 'mark-light.svg', $class );
}

/** Logo link: the DCENOVA wordmark whose D is "slashed" like a cut price. */
function dcn_logo_html( $class = 'dcn-wordmark' ) {
	$name = get_bloginfo( 'name' );
	$logo = dcn_logo_inline( 'wordmark-dark.svg', 'dcn-logo-word' );
	return '<a class="' . esc_attr( $class ) . '" href="' . esc_url( home_url( '/' ) ) . '" aria-label="' . esc_attr( $name ) . ' home">' . ( $logo ? $logo . '<span class="screen-reader-text">' . esc_html( $name ) . '</span>' : esc_html( $name ) ) . '</a>';
}

/* The new icon replaces our own older DCENOVA site icon once (an icon you chose yourself is kept). */
add_action( 'admin_init', 'dcn_upgrade_site_icon' );
function dcn_upgrade_site_icon() {
	if ( '3' === get_option( 'dcn_icon_version' ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$current = (int) get_option( 'site_icon' );
	if ( $current && 'DCENOVA icon' === get_the_title( $current ) && function_exists( 'dcn_setup_site_icon' ) ) {
		delete_option( 'site_icon' );
		dcn_setup_site_icon();
		if ( ! get_option( 'site_icon' ) ) {
			update_option( 'site_icon', $current ); // could not add the new one: keep the old
		}
	}
	update_option( 'dcn_icon_version', '3', false );
}

/* Browsers that ask for /favicon.ico or have no site icon set still get the mark. */
add_action( 'wp_head', 'dcn_fallback_icon', 2 );
function dcn_fallback_icon() {
	if ( ! has_site_icon() ) {
		echo '<link rel="icon" href="' . esc_url( DCN_URL . 'assets/logo/icon-dark.svg' ) . '" type="image/svg+xml">' . "\n";
	}
}

/* ---------- Share previews (Facebook, Zalo, Messenger, X) ---------- */

add_action( 'wp_head', 'dcn_open_graph', 5 );
function dcn_open_graph() {
	if ( function_exists( 'dcn_seo_plugin_active' ) && dcn_seo_plugin_active() ) {
		return; // the SEO plugin prints its own
	}
	$site  = get_bloginfo( 'name' );
	$title = wp_get_document_title();
	$url   = is_singular() ? get_permalink() : home_url( add_query_arg( array() ) );
	$desc  = get_bloginfo( 'description' );
	$image = DCN_URL . 'assets/logo/og-default.png';
	$w     = 1200;
	$h     = 630;
	if ( is_singular() ) {
		$id = get_queried_object_id();
		if ( 'dcn_store' === get_post_type( $id ) ) {
			$best = dcn_store_best_label( $id );
			$desc = sprintf( '%1$s coupon codes and deals%2$s - updated every day by %3$s.', get_the_title( $id ), $best && 0 === strpos( $best, 'Up to' ) ? ': ' . strtolower( $best ) : '', $site );
		} elseif ( has_excerpt( $id ) ) {
			$desc = get_the_excerpt( $id );
		}
		// Guides and pages with a featured image share that image; stores keep the branded card (logos are small).
		if ( 'dcn_store' !== get_post_type( $id ) && has_post_thumbnail( $id ) ) {
			$src = wp_get_attachment_image_src( get_post_thumbnail_id( $id ), 'large' );
			if ( $src ) {
				list( $image, $w, $h ) = $src;
			}
		}
	}
	$tags = array(
		'og:site_name'   => $site,
		'og:type'        => is_singular( 'post' ) ? 'article' : 'website',
		'og:title'       => $title,
		'og:description' => wp_strip_all_tags( html_entity_decode( (string) $desc ) ),
		'og:url'         => $url,
		'og:image'       => $image,
		'og:image:width' => $w,
		'og:image:height' => $h,
	);
	foreach ( $tags as $k => $v ) {
		echo '<meta property="' . esc_attr( $k ) . '" content="' . esc_attr( $v ) . '">' . "\n";
	}
	echo '<meta name="twitter:card" content="summary_large_image">' . "\n";
}

/* ---------- Live store suggestions ---------- */

add_action( 'rest_api_init', 'dcn_register_suggest_route' );
function dcn_register_suggest_route() {
	register_rest_route(
		'dcenova/v1',
		'/suggest',
		array(
			'methods'             => 'GET',
			'permission_callback' => '__return_true',
			'args'                => array( 'q' => array( 'type' => 'string', 'required' => true ) ),
			'callback'            => 'dcn_rest_suggest',
		)
	);
}

/** Every published store as [ name, url, logo, label, search key ], built once and cached. */
function dcn_suggest_index() {
	$key   = 'dcn_suggest_' . dcn_cache_version() . '_' . dcn_today();
	$index = get_transient( $key );
	if ( is_array( $index ) ) {
		return $index;
	}
	$ids = get_posts(
		array(
			'post_type'      => 'dcn_store',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'orderby'        => 'title',
			'order'          => 'ASC',
		)
	);
	dcn_prime_store_logos( $ids );
	$index = array();
	foreach ( $ids as $id ) {
		$thumb   = get_the_post_thumbnail_url( $id, 'thumbnail' );
		$name    = html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' );
		$index[] = array(
			'n' => $name,
			'u' => get_permalink( $id ),
			'l' => $thumb ? $thumb : '',
			'b' => (string) sanitize_hex_color( (string) get_post_meta( $id, '_dcn_brand_color', true ) ),
			's' => dcn_store_best_label( $id ),
			'k' => strtolower( remove_accents( $name ) ),
		);
	}
	set_transient( $key, $index, DAY_IN_SECONDS );
	return $index;
}

function dcn_rest_suggest( WP_REST_Request $req ) {
	$q = strtolower( remove_accents( trim( sanitize_text_field( (string) $req->get_param( 'q' ) ) ) ) );
	if ( strlen( $q ) < 1 ) {
		return rest_ensure_response( array() );
	}
	$starts = array();
	$inside = array();
	foreach ( dcn_suggest_index() as $row ) {
		$pos = strpos( $row['k'], $q );
		if ( 0 === $pos || false !== strpos( $row['k'], ' ' . $q ) ) {
			$starts[] = $row;
		} elseif ( false !== $pos && strlen( $q ) >= 2 ) {
			$inside[] = $row;
		}
		if ( count( $starts ) >= 8 ) {
			break;
		}
	}
	$out = array_slice( array_merge( $starts, $inside ), 0, 8 );
	foreach ( $out as &$row ) {
		unset( $row['k'] );
	}
	$res = rest_ensure_response( $out );
	$res->header( 'Cache-Control', 'public, max-age=300' );
	return $res;
}

add_action( 'wp_enqueue_scripts', 'dcn_suggest_script_data', 20 );
function dcn_suggest_script_data() {
	wp_add_inline_script(
		'dcenova-coupons',
		'window.dcnSuggest=' . wp_json_encode(
			array(
				'url'    => esc_url_raw( rest_url( 'dcenova/v1/suggest' ) ),
				'all'    => esc_url_raw( home_url( '/?post_type=dcn_store&s=' ) ),
				'stores' => esc_url_raw( get_permalink( get_page_by_path( 'stores' ) ) ? get_permalink( get_page_by_path( 'stores' ) ) : home_url( '/' ) ),
			)
		) . ';',
		'before'
	);
}

/* ---------- Slim sticky bar for phones (logo, search, menu) ---------- */

function dcn_minibar_html( $links ) {
	return '<div class="dcn dcn-minibar" aria-hidden="true">'
		. '<a class="dcn-minibar__logo" href="' . esc_url( home_url( '/' ) ) . '" tabindex="-1" aria-label="' . esc_attr( get_bloginfo( 'name' ) ) . ' home">' . dcn_logo_mark_svg() . '</a>'
		. '<form class="dcn-minibar__search" role="search" method="get" action="' . esc_url( home_url( '/' ) ) . '">'
		. '<input type="search" name="s" placeholder="Search stores or products" tabindex="-1" autocomplete="off" aria-label="Search stores or products"><input type="hidden" name="post_type" value="dcn_store">'
		. '<button type="submit" tabindex="-1" aria-label="Search"><svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><circle cx="11" cy="11" r="7" fill="none" stroke="currentColor" stroke-width="2.2"/><path d="M20 20l-3.5-3.5" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg></button></form>'
		. '<button type="button" class="dcn-minibar__menu" tabindex="-1" aria-expanded="false" aria-label="Menu"><span aria-hidden="true"></span></button>'
		. '<nav class="dcn-minibar__nav" aria-label="Menu"><ul>' . $links . '</ul></nav>'
		. '</div>';
}
