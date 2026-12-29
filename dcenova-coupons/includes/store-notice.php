<?php
/**
 * 2.24.3: one line under the store name that says who we are: an independent coupon site, not the brand's own store,
 * and that we may earn a commission. Nobody should take a store page for the brand's website.
 *
 * It takes the place of the commission line under the offer list on store pages (the footer keeps its own).
 *
 * @package DCENOVA_Coupons
 */

defined( 'ABSPATH' ) || exit;

/** "DCENOVA is an independent coupon site, not the official Honeycomb store." */
function dcn_store_notice_text( $name ) {
	// "Sea-Gull Watch Official" -> "Sea-Gull Watch"; "Vilvah Store" -> no second "store".
	$brand = trim( preg_replace( '/\s+official$/iu', '', trim( (string) $name ) ) );
	$end   = preg_match( '/\b(store|shop)$/iu', $brand ) ? '' : ' store';
	return 'DCENOVA is an independent coupon site, not the official ' . $brand . $end . '. We may earn a commission when you buy through our links.';
}

add_filter( 'dcn_store_after_title', 'dcn_store_notice', 5, 3 );
function dcn_store_notice( $html, $store_id, $name ) {
	dcn_disclosure_html(); // counts as shown, so the line under the offers does not say the same again
	return '<p class="dcn-store-notice">' . esc_html( dcn_store_notice_text( $name ) ) . '</p>' . $html;
}

add_action( 'wp_enqueue_scripts', 'dcn_store_notice_style', 30 );
function dcn_store_notice_style() {
	wp_add_inline_style( 'dcenova-coupons', '.dcn .dcn-store-notice { margin: 0 0 16px; font-size: 14px; line-height: 1.5; color: #374151; }' );
}
