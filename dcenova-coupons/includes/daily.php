<?php
/**
 * 2.13: daily checks that run by themselves (WP-Cron, a few stores each hour so a shared host is never busy).
 * - Product prices: re-read from the store's own public product list. A price older than 2 days is not shown.
 *
 * Nothing here opens an affiliate or short link: only the store's own website is read.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'init', 'dcn_daily_schedule' );
function dcn_daily_schedule() {
	if ( ! wp_next_scheduled( 'dcn_hourly_checks' ) ) {
		wp_schedule_event( time() + 600, 'hourly', 'dcn_hourly_checks' );
	}
}
add_action( 'dcn_hourly_checks', 'dcn_run_hourly_checks' );
function dcn_run_hourly_checks() {
	if ( get_transient( 'dcn_checks_lock' ) ) {
		return;
	}
	set_transient( 'dcn_checks_lock', 1, 10 * MINUTE_IN_SECONDS );
	if ( function_exists( 'set_time_limit' ) ) {
		set_time_limit( 240 );
	}
	do_action( 'dcn_hourly_batch' );
	delete_transient( 'dcn_checks_lock' );
}

/** Is a "Y-m-d" date today or yesterday? */
function dcn_is_fresh_date( $ymd, $days = 1 ) {
	return is_string( $ymd ) && '' !== $ymd && $ymd >= dcn_add_days( dcn_today(), -1 * (int) $days );
}

/* ---------- Product prices ---------- */

/** Products whose price was checked lately (older ones are hidden, so a wrong price is never shown). */
function dcn_fresh_products( $store_id ) {
	$items = array_filter( (array) get_post_meta( $store_id, '_dcn_products', true ), 'is_array' );
	if ( ! $items || ! dcn_is_fresh_date( (string) get_post_meta( $store_id, '_dcn_products_checked', true ), (int) apply_filters( 'dcn_price_days', 1 ) ) ) {
		return array();
	}
	return array_values(
		array_filter(
			$items,
			function ( $it ) {
				return ! isset( $it['available'] ) || $it['available'];
			}
		)
	);
}

add_action( 'dcn_hourly_batch', 'dcn_refresh_prices_batch' );
function dcn_refresh_prices_batch() {
	$ids = get_posts(
		array(
			'post_type'      => 'dcn_store',
			'post_status'    => 'publish',
			'posts_per_page' => 200,
			'fields'         => 'ids',
			'meta_query'     => array( array( 'key' => '_dcn_products', 'compare' => 'EXISTS' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
		)
	);
	$n = 0;
	foreach ( $ids as $id ) {
		if ( get_post_meta( $id, '_dcn_products_checked', true ) === dcn_today() ) {
			continue;
		}
		dcn_refresh_store_prices( $id );
		if ( ++$n >= (int) apply_filters( 'dcn_prices_per_hour', 8 ) ) {
			break;
		}
	}
}

/**
 * Read the store's product list again and update price, sale price and stock of the products we show.
 *
 * @return string What happened (for the log).
 */
function dcn_refresh_store_prices( $store_id ) {
	$items = array_filter( (array) get_post_meta( $store_id, '_dcn_products', true ), 'is_array' );
	if ( ! $items ) {
		return 'no products';
	}
	$first = reset( $items );
	$base  = preg_replace( '#^(https?://[^/]+).*$#', '$1', (string) $first['url'] );
	$res   = wp_safe_remote_get(
		$base . '/products.json?limit=250',
		array(
			'timeout'    => 12,
			'user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36',
		)
	);
	$data = is_wp_error( $res ) ? null : json_decode( (string) wp_remote_retrieve_body( $res ), true );
	if ( empty( $data['products'] ) || ! is_array( $data['products'] ) ) {
		// Could not read today: keep the old date, so after 2 days the prices stop showing by themselves.
		return 'not readable';
	}
	$by_handle = array();
	foreach ( $data['products'] as $p ) {
		if ( ! empty( $p['handle'] ) ) {
			$by_handle[ (string) $p['handle'] ] = $p;
		}
	}
	$currency = (string) get_post_meta( $store_id, '_dcn_currency', true );
	$changed  = 0;
	foreach ( $items as $k => $it ) {
		$handle = rawurldecode( basename( (string) wp_parse_url( $it['url'], PHP_URL_PATH ) ) );
		if ( ! isset( $by_handle[ $handle ] ) ) {
			$items[ $k ]['available'] = false; // gone from the store
			continue;
		}
		$p     = $by_handle[ $handle ];
		$avail = false;
		foreach ( (array) ( $p['variants'] ?? array() ) as $v ) {
			if ( ! isset( $v['available'] ) || $v['available'] ) {
				$avail = true;
				break;
			}
		}
		$price   = (string) ( $p['variants'][0]['price'] ?? '' );
		$compare = (float) ( $p['variants'][0]['compare_at_price'] ?? 0 );
		$cur     = $currency ? $currency : dcn_guess_currency_from_price( (string) $it['price'] );
		$new     = array(
			'price'     => '' !== $price ? dcn_money( $price, $cur ) : '',
			'was'       => $compare > (float) $price ? dcn_money( $compare, $cur ) : '',
			'available' => $avail,
		);
		foreach ( $new as $key => $val ) {
			if ( ! isset( $it[ $key ] ) || $it[ $key ] !== $val ) {
				$items[ $k ][ $key ] = $val;
				++$changed;
			}
		}
	}
	update_post_meta( $store_id, '_dcn_products', array_values( $items ) );
	update_post_meta( $store_id, '_dcn_products_checked', dcn_today() );
	dcn_bump_cache_version();
	return $changed ? $changed . ' changes' : 'no change';
}

/** The currency sign of a saved price like "$29.99" or "€19,00" (the store's currency is not always saved). */
function dcn_guess_currency_from_price( $price ) {
	$map = array(
		'£'  => 'GBP',
		'€'  => 'EUR',
		'A$' => 'AUD',
		'C$' => 'CAD',
		'₹'  => 'INR',
		'¥'  => 'JPY',
		'$'  => 'USD',
	);
	foreach ( $map as $sign => $code ) {
		if ( false !== strpos( $price, $sign ) ) {
			return $code;
		}
	}
	return 'USD';
}

/* ---------- Codes whose saving is not known ---------- */

/**
 * A code with no saving in its title ("{Store} Promo Code"): look for the code itself on the store's own homepage
 * ("Use code SAVE15 for 15% off"). Only a match next to the code counts - a site-wide "10% off" banner may be for
 * another code, so it is never used.
 */
add_action( 'dcn_hourly_batch', 'dcn_find_code_values_batch' );
function dcn_find_code_values_batch() {
	$ids = get_posts(
		array(
			'post_type'      => 'dcn_coupon',
			'post_status'    => 'publish',
			'posts_per_page' => 300,
			'fields'         => 'ids',
			'meta_query'     => array( array( 'key' => '_dcn_code', 'value' => '', 'compare' => '!=' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
		)
	);
	$n = 0;
	foreach ( $ids as $id ) {
		$offer = get_post( $id );
		if ( dcn_offer_number( $offer )[1] || 'SHIPPING' === dcn_offer_value( $offer )[1] ) {
			continue; // saving already known
		}
		$checked = (string) get_post_meta( $id, '_dcn_value_checked', true );
		if ( $checked && $checked > dcn_add_days( dcn_today(), -7 ) ) {
			continue; // looked this week
		}
		update_post_meta( $id, '_dcn_value_checked', dcn_today() );
		dcn_find_code_value( $id );
		if ( ++$n >= 5 ) {
			break;
		}
	}
}

/** @return string The new title, or '' when nothing reliable was found. */
function dcn_find_code_value( $coupon_id ) {
	$code     = trim( (string) get_post_meta( $coupon_id, '_dcn_code', true ) );
	$store_id = (int) get_post_meta( $coupon_id, '_dcn_store_id', true );
	$website  = dcn_clean_url( get_post_meta( $store_id, '_dcn_website', true ) );
	if ( strlen( $code ) < 3 || ! $website ) {
		return '';
	}
	$text  = dcn_page_text( dcn_fetch_home_html( $website ) );
	$value = dcn_value_next_to_code( $text, $code );
	if ( ! $value ) {
		return '';
	}
	$title = $value . ' Off Your Order';
	wp_update_post(
		array(
			'ID'         => $coupon_id,
			'post_title' => $title,
		)
	);
	update_post_meta( $coupon_id, '_dcn_value_found', $website . ' ' . dcn_today() );
	update_post_meta( $coupon_id, '_dcn_note', 'Saving "' . $value . '" found next to the code on ' . $website . ' on ' . dcn_today() . '.' );
	dcn_bump_cache_version();
	return $title;
}

/** Visible text of a page (scripts, styles and tags removed, spaces squeezed). */
function dcn_page_text( $html ) {
	$html = preg_replace( '#<(script|style|noscript|svg)[^>]*>.*?</\1>#is', ' ', (string) $html );
	$text = html_entity_decode( wp_strip_all_tags( str_replace( '>', '> ', $html ) ), ENT_QUOTES, 'UTF-8' );
	return trim( preg_replace( '/\s+/u', ' ', $text ) );
}

/** "15%" or "$20" written in the same sentence as the code (and close to it), else ''. */
function dcn_value_next_to_code( $text, $code ) {
	$found    = array();
	$code_re  = '/(?<![A-Za-z0-9])' . preg_quote( $code, '/' ) . '(?![A-Za-z0-9])/i';
	$pieces   = preg_split( '/(?<=[.!?])\s+|\s*[|•·]\s*|\s{2,}/u', (string) $text );
	foreach ( $pieces as $sentence ) {
		if ( strlen( $sentence ) > 220 || ! preg_match( $code_re, $sentence ) ) {
			continue;
		}
		if ( preg_match_all( '/(?<![\d.])(\d{1,2})\s?%\s*(?:off|discount)/i', $sentence, $p ) ) {
			foreach ( $p[1] as $v ) {
				$found[ $v . '%' ] = true;
			}
		}
		if ( preg_match_all( '/([$£€])\s?(\d{1,3})(?:\.00)?\s*off/i', $sentence, $p2, PREG_SET_ORDER ) ) {
			foreach ( $p2 as $v ) {
				$found[ $v[1] . $v[2] ] = true;
			}
		}
	}
	// Two different savings next to the same code = not sure which one: use none.
	return 1 === count( $found ) ? (string) key( $found ) : '';
}
