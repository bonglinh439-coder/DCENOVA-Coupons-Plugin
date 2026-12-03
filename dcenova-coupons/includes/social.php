<?php
/**
 * 2.15.5: social channel links (Facebook, YouTube...) as small icons in the footer.
 * The owner pastes the links in Stores > Settings. Only adds footer links: no change to SEO tags,
 * sitemap, canonical, GA4 or GTM.
 *
 * @package DCENOVA_Coupons
 */

defined( 'ABSPATH' ) || exit;

/** Supported channels: key => array( label, host pattern, SVG path ). */
function dcn_social_networks() {
	return array(
		'facebook'  => array( 'Facebook', '/(^|\.)(facebook\.com|fb\.com|fb\.me)$/', 'M14 8h3V4h-3c-2.8 0-4 1.7-4 4.3V10H7v4h3v8h4v-8h3l1-4h-4V8.6c0-.4.3-.6.7-.6z' ),
		'youtube'   => array( 'YouTube', '/(^|\.)(youtube\.com|youtu\.be)$/', 'M22 8.2a3 3 0 0 0-2.1-2.1C18 5.6 12 5.6 12 5.6s-6 0-7.9.5A3 3 0 0 0 2 8.2 31 31 0 0 0 1.6 12 31 31 0 0 0 2 15.8a3 3 0 0 0 2.1 2.1c1.9.5 7.9.5 7.9.5s6 0 7.9-.5a3 3 0 0 0 2.1-2.1c.3-1.2.4-2.5.4-3.8s-.1-2.6-.4-3.8zM10 15V9l5.2 3z' ),
		'instagram' => array( 'Instagram', '/(^|\.)instagram\.com$/', 'M12 7.3A4.7 4.7 0 1 0 16.7 12 4.7 4.7 0 0 0 12 7.3zm0 7.7a3 3 0 1 1 3-3 3 3 0 0 1-3 3zm4.9-9a1.1 1.1 0 1 0 1.1 1.1 1.1 1.1 0 0 0-1.1-1.1zM21 7.4a5.4 5.4 0 0 0-1.5-3.9A5.4 5.4 0 0 0 15.6 2H8.4a5.4 5.4 0 0 0-3.9 1.5A5.4 5.4 0 0 0 3 7.4v9.2a5.4 5.4 0 0 0 1.5 3.9A5.4 5.4 0 0 0 8.4 22h7.2a5.4 5.4 0 0 0 3.9-1.5 5.4 5.4 0 0 0 1.5-3.9zm-1.8 9.2a3.6 3.6 0 0 1-3.6 3.6H8.4a3.6 3.6 0 0 1-3.6-3.6V7.4a3.6 3.6 0 0 1 3.6-3.6h7.2a3.6 3.6 0 0 1 3.6 3.6z' ),
		'tiktok'    => array( 'TikTok', '/(^|\.)tiktok\.com$/', 'M16.6 5.8A4.3 4.3 0 0 1 15.5 3h-3.1v12.4a2.6 2.6 0 1 1-2.6-2.6 2.7 2.7 0 0 1 .8.1V9.7a5.8 5.8 0 0 0-.8-.1 5.7 5.7 0 1 0 5.7 5.7V9a7.4 7.4 0 0 0 4.3 1.4V7.3a4.3 4.3 0 0 1-3.2-1.5z' ),
		'pinterest' => array( 'Pinterest', '/(^|\.)(pinterest\.[a-z.]+|pin\.it)$/', 'M12 2a10 10 0 0 0-3.6 19.3 9.6 9.6 0 0 1 0-2.9l1.2-5s-.3-.6-.3-1.5c0-1.4.8-2.4 1.8-2.4.9 0 1.3.6 1.3 1.4 0 .9-.5 2.2-.8 3.4-.2 1 .5 1.8 1.5 1.8 1.8 0 3.2-1.9 3.2-4.7 0-2.4-1.8-4.2-4.3-4.2a4.5 4.5 0 0 0-4.7 4.5 4 4 0 0 0 .8 2.4.3.3 0 0 1 .1.3l-.3 1.2c0 .2-.2.3-.4.2-1.3-.6-2.1-2.5-2.1-4 0-3.3 2.4-6.3 6.9-6.3 3.6 0 6.4 2.6 6.4 6 0 3.6-2.3 6.5-5.4 6.5-1.1 0-2.1-.6-2.4-1.2l-.7 2.5a11 11 0 0 1-1.2 2.6A10 10 0 1 0 12 2z' ),
		'x'         => array( 'X', '/(^|\.)(x\.com|twitter\.com)$/', 'M17.8 3h3.1l-6.8 7.8 8 10.2h-6.3l-4.9-6.4L5.3 21H2.2l7.3-8.3L1.8 3h6.4l4.4 5.8zm-1.1 16.2h1.7L7.4 4.7H5.6z' ),
	);
}

/** Saved links (only valid https links of the right site). */
function dcn_social_links() {
	$saved = (array) get_option( 'dcn_social_links', array() );
	$out   = array();
	foreach ( dcn_social_networks() as $key => $net ) {
		$url = isset( $saved[ $key ] ) ? (string) $saved[ $key ] : '';
		if ( '' !== $url ) {
			$out[ $key ] = $url;
		}
	}
	return $out;
}

/** Checks one pasted link: https, right site. Returns the clean link or ''. */
function dcn_social_clean_link( $key, $url ) {
	$nets = dcn_social_networks();
	$url  = trim( (string) $url );
	if ( '' === $url || ! isset( $nets[ $key ] ) ) {
		return '';
	}
	if ( ! preg_match( '#^https?://#i', $url ) ) {
		$url = 'https://' . $url;
	}
	$url  = esc_url_raw( preg_replace( '#^http://#i', 'https://', $url ) );
	$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
	return ( $host && preg_match( $nets[ $key ][1], $host ) ) ? $url : '';
}

/* ---------- Settings (Stores > Settings) ---------- */

add_action( 'dcn_settings_rows', 'dcn_social_settings_rows' );
function dcn_social_settings_rows() {
	$saved = dcn_social_links();
	echo '<tr><th scope="row">Social channels<br><small>Mạng xã hội (hiện ở chân trang)</small></th><td>';
	foreach ( dcn_social_networks() as $key => $net ) {
		echo '<p><label style="display:inline-block;min-width:90px" for="dcn_social_' . esc_attr( $key ) . '">' . esc_html( $net[0] ) . '</label> ';
		echo '<input type="url" class="regular-text" id="dcn_social_' . esc_attr( $key ) . '" name="dcn_social[' . esc_attr( $key ) . ']" value="' . esc_attr( $saved[ $key ] ?? '' ) . '" placeholder="https://"></p>';
	}
	echo '<p class="description">Dán link trang của bạn (bỏ trống = không hiện). Biểu tượng hiện ở chân trang, mở tab mới. Không ảnh hưởng SEO, sitemap, GA4, GTM.</p></td></tr>';
}

add_action( 'dcn_settings_save', 'dcn_social_settings_save' );
function dcn_social_settings_save() {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by the settings handler.
	$in  = isset( $_POST['dcn_social'] ) && is_array( $_POST['dcn_social'] ) ? wp_unslash( $_POST['dcn_social'] ) : array();
	$out = array();
	foreach ( array_keys( dcn_social_networks() ) as $key ) {
		$clean = dcn_social_clean_link( $key, $in[ $key ] ?? '' );
		if ( '' !== $clean ) {
			$out[ $key ] = $clean;
		}
	}
	update_option( 'dcn_social_links', $out, false );
}

/* ---------- Footer icons ---------- */

add_filter( 'dcn_footer_brand_extra', 'dcn_social_footer_icons' );
function dcn_social_footer_icons( $html ) {
	$links = dcn_social_links();
	if ( ! $links ) {
		return $html;
	}
	$nets  = dcn_social_networks();
	$items = '';
	foreach ( $links as $key => $url ) {
		$label  = sprintf( '%s on %s', get_bloginfo( 'name' ), $nets[ $key ][0] );
		$items .= '<li><a href="' . esc_url( $url ) . '" target="_blank" rel="noopener me" aria-label="' . esc_attr( $label ) . '" title="' . esc_attr( $nets[ $key ][0] ) . '">'
			. '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path fill="currentColor" d="' . esc_attr( $nets[ $key ][2] ) . '"/></svg></a></li>';
	}
	$css = '<style>.dcn-social{display:flex;gap:10px;list-style:none;margin:12px 0 0;padding:0}.dcn-social a{display:inline-flex;align-items:center;justify-content:center;width:36px;height:36px;border-radius:50%;border:1px solid currentColor;opacity:.8;color:inherit}.dcn-social a:hover,.dcn-social a:focus{opacity:1}</style>';
	return $html . $css . '<ul class="dcn-social" aria-label="Follow us">' . $items . '</ul>';
}
