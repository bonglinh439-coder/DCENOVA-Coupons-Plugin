<?php
/**
 * 2.23.0: the store page's name follows what the page really has (owner, 15/12).
 * - "<Store> Coupons & Promo Codes": the owner's own code is in the Sheet (MÃ COUPON / MÃ DISCOUNT), or another
 *   code on the page (MÃ CLAUDE TÌM, a public code) went through a real cart test in the last 7 days.
 * - "<Store> Coupons & Deals": everything else (untested or failed code, discount applied by the cart, link only).
 * No flip-flop: a page that says "Promo Codes" goes back to "Deals" only when its codes are gone, expired, or failed
 * the cart test twice in a row - never after one failed test.
 * Every change is kept (store, from, to, date) so the owner can compare Google visits two weeks later.
 * The heading (H1) and the page title change; tracking (GTM/GA4), SEO tags and the sitemap are not touched.
 *
 * @package DCENOVA_Coupons
 */

defined( 'ABSPATH' ) || exit;

/** 'codes' or 'deals' as saved for the store. Not worked out yet = 'codes' (how every page was named before 2.23.0). */
function dcn_store_title_mode( $store_id ) {
	$m = (string) get_post_meta( (int) $store_id, '_dcn_title_mode', true );
	return 'deals' === $m ? 'deals' : 'codes';
}

/** Live (published, not expired) offers of a store that carry a code. */
function dcn_title_mode_code_offers( $store_id ) {
	$ids = get_posts(
		array(
			'post_type'      => 'dcn_coupon',
			'post_status'    => 'publish',
			'posts_per_page' => 200,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array( 'key' => '_dcn_store_id', 'value' => (int) $store_id ),
			),
		)
	);
	$out = array();
	foreach ( $ids as $id ) {
		$id = (int) $id;
		if ( '' === trim( (string) get_post_meta( $id, '_dcn_code', true ) ) ) {
			continue;
		}
		$exp = (string) get_post_meta( $id, '_dcn_expiry', true );
		if ( '' !== $exp && $exp < dcn_today() ) {
			continue;
		}
		$out[] = $id;
	}
	return $out;
}

/**
 * Work out the name of one store page.
 *
 * @param int  $store_id Store.
 * @param bool $sticky   Keep "Promo Codes" while a code has not failed twice in a row (off for the very first run).
 * @return string 'codes' or 'deals'
 */
function dcn_title_mode_compute( $store_id, $sticky = true ) {
	$codes = dcn_title_mode_code_offers( $store_id );
	foreach ( $codes as $id ) {
		if ( get_post_meta( $id, '_dcn_sheet', true ) ) {
			return 'codes'; // the owner's own code
		}
		if ( function_exists( 'dcn_cart_tested' ) && dcn_cart_tested( $id ) ) {
			return 'codes'; // a public code that went through a real cart in the last 7 days
		}
	}
	if ( $sticky && 'codes' === dcn_store_title_mode( $store_id ) && '' !== (string) get_post_meta( $store_id, '_dcn_title_mode', true ) ) {
		foreach ( $codes as $id ) {
			// Still a live code that was cart-tested once and has not failed twice in a row: keep "Promo Codes".
			if ( '' !== (string) get_post_meta( $id, '_dcn_test_date', true ) && (int) get_post_meta( $id, '_dcn_test_fail_run', true ) < 2 ) {
				return 'codes';
			}
		}
	}
	return 'deals';
}

/** Re-check every store in the site; saves and logs the changes. Returns the number of pages renamed. */
function dcn_title_mode_refresh() {
	$stores = get_posts(
		array(
			'post_type'      => 'dcn_store',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		)
	);
	$log     = (array) get_option( 'dcn_title_mode_log', array() );
	$changed = 0;
	foreach ( $stores as $sid ) {
		$sid   = (int) $sid;
		$saved = (string) get_post_meta( $sid, '_dcn_title_mode', true );
		$first = '' === $saved;
		$new   = dcn_title_mode_compute( $sid, ! $first );
		$old   = $first ? 'codes' : $saved; // before 2.23.0 every page said "Promo Codes"
		if ( $first || $new !== $saved ) {
			update_post_meta( $sid, '_dcn_title_mode', $new );
		}
		if ( $new !== $old ) {
			update_post_meta( $sid, '_dcn_title_mode_since', dcn_today() );
			$log[] = array(
				'date'  => dcn_today(),
				'store' => html_entity_decode( get_the_title( $sid ), ENT_QUOTES, 'UTF-8' ),
				'url'   => get_permalink( $sid ),
				'from'  => 'codes' === $old ? 'Promo Codes' : 'Deals',
				'to'    => 'codes' === $new ? 'Promo Codes' : 'Deals',
			);
			++$changed;
		}
	}
	update_option( 'dcn_title_mode_log', array_slice( $log, -1000 ), false );
	if ( $changed ) {
		if ( function_exists( 'dcn_note_content_change' ) ) {
			dcn_note_content_change(); // fresh pages for visitors and Google
		}
		dcn_bump_cache_version();
	}
	return $changed;
}

/* The heading and the page title follow the saved mode. */
add_filter(
	'dcn_store_heading',
	function ( $heading, $name ) {
		$sid = is_singular( 'dcn_store' ) ? get_queried_object_id() : 0;
		if ( $sid && 'deals' === dcn_store_title_mode( $sid ) ) {
			return sprintf( '%s Coupons & Deals', $name );
		}
		return $heading;
	},
	10,
	2
);
