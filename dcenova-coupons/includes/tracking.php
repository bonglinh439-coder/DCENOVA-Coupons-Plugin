<?php
/**
 * 2.14.0: where each button really leads, and the data the page hands to Google Tag Manager.
 *
 * - dcn_resolve_target(): ONE place that decides where /go/c/ID and /go/s/ID lead and what kind of link that is
 *   (affiliate / merchant / internal / invalid). The /go/ redirect and the button data both use it.
 * - dcn_track_attr(): a small data-dcn-track="{...}" attribute on every offer/store button. It only holds facts the
 *   page already shows (store, offer ID, type, the destination domain) - never the code, never a full affiliate URL.
 * - Tracking mode: "legacy" (default) = the page sends nothing to the dataLayer; GTM v5 keeps measuring by CSS clicks.
 *   "data_layer" = the page pushes dcn_* events (see assets/dcenova.js). The mode is printed in the HTML before any
 *   button, so a page always uses one mode.
 *
 * @package DCENOVA_Coupons
 */

defined( 'ABSPATH' ) || exit;

/** Saved settings with their defaults. Only keys listed here are ever stored. */
function dcn_coupon_settings() {
	$defaults = array(
		'tracking_mode' => 'legacy',   // legacy | data_layer.
		'reveal'        => 'popup',    // popup | inline.
		'new_tab'       => 1,          // open the store in a new tab.
	);
	$saved = get_option( 'dcn_coupon_behavior', array() );
	$saved = is_array( $saved ) ? array_intersect_key( $saved, $defaults ) : array();
	$s     = array_merge( $defaults, $saved );
	$s['tracking_mode'] = in_array( $s['tracking_mode'], array( 'legacy', 'data_layer' ), true ) ? $s['tracking_mode'] : 'legacy';
	$s['reveal']        = in_array( $s['reveal'], array( 'popup', 'inline' ), true ) ? $s['reveal'] : 'popup';
	$s['new_tab']       = $s['new_tab'] ? 1 : 0;
	return $s;
}

function dcn_tracking_mode() {
	return dcn_coupon_settings()['tracking_mode'];
}

/* ---------- Where a /go/ link leads ---------- */

/**
 * Is this a link we may send a shopper to? http(s), a real host, no spaces or control characters, and not one of our
 * own /go/ links (that would loop).
 */
function dcn_valid_target_url( $url ) {
	$url = (string) $url;
	if ( '' === $url || preg_match( '/[\s\x00-\x1f\x7f]/', $url ) ) {
		return false;
	}
	$parts = wp_parse_url( $url );
	if ( ! is_array( $parts ) || empty( $parts['host'] ) || empty( $parts['scheme'] ) || ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) ) {
		return false;
	}
	$home = strtolower( preg_replace( '#^www\.#', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
	$host = strtolower( preg_replace( '#^www\.#', '', $parts['host'] ) );
	if ( $host === $home ) {
		$path = '/' . ltrim( (string) ( $parts['path'] ?? '' ), '/' );
		$home_path = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		if ( str_starts_with( $path, $home_path . '/go/' ) || str_contains( (string) ( $parts['query'] ?? '' ), 'dcn_go_type' ) ) {
			return false; // our own redirect: it would send the shopper round in a loop.
		}
	}
	return true;
}

/**
 * Where a /go/ link leads, and why.
 *
 * @param string $kind 'c' (offer) or 's' (store).
 * @param int    $id   Post ID.
 * @return array url, link_kind (affiliate|merchant|internal|invalid), target_source
 *               (coupon_affiliate|store_affiliate|merchant_fallback|null), fallback (page to use when url is empty),
 *               store_id, coupon_id.
 */
function dcn_resolve_target( $kind, $id ) {
	static $cache = array();
	$id  = absint( $id );
	$key = $kind . $id;
	if ( isset( $cache[ $key ] ) ) {
		return $cache[ $key ];
	}
	$out = array(
		'url'           => '',
		'link_kind'     => 'invalid',
		'target_source' => null,
		'fallback'      => home_url( '/' ),
		'store_id'      => 0,
		'coupon_id'     => 0,
	);
	$pick = function ( $url, $kind_name, $source ) use ( &$out ) {
		$url = dcn_clean_url( $url );
		if ( '' !== $url && dcn_valid_target_url( $url ) ) {
			$out['url']           = $url;
			$out['link_kind']     = $kind_name;
			$out['target_source'] = $source;
			return true;
		}
		return false;
	};
	$store_ok = function ( $store_id ) {
		return $store_id && 'dcn_store' === get_post_type( $store_id ) && 'publish' === get_post_status( $store_id );
	};

	if ( 'c' === $kind && $id && 'dcn_coupon' === get_post_type( $id ) && 'publish' === get_post_status( $id ) ) {
		$store_id         = (int) get_post_meta( $id, '_dcn_store_id', true );
		$out['coupon_id'] = $id;
		$out['store_id']  = $store_id;
		if ( $store_ok( $store_id ) ) {
			$out['fallback'] = get_permalink( $store_id );
		}
		// Same order as before 2.14: the offer's own link, then the store's affiliate link, then the store website.
		// A store that is not published lends nothing (the offer's own link still works).
		if ( ! $pick( get_post_meta( $id, '_dcn_affiliate_url', true ), 'affiliate', 'coupon_affiliate' ) && $store_ok( $store_id ) ) {
			if ( ! $pick( get_post_meta( $store_id, '_dcn_affiliate_url', true ), 'affiliate', 'store_affiliate' ) ) {
				$pick( get_post_meta( $store_id, '_dcn_website', true ), 'merchant', 'merchant_fallback' );
			}
		}
	} elseif ( 's' === $kind && $store_ok( $id ) ) {
		$out['store_id'] = $id;
		$out['fallback'] = get_permalink( $id );
		if ( ! $pick( get_post_meta( $id, '_dcn_affiliate_url', true ), 'affiliate', 'store_affiliate' ) ) {
			$pick( get_post_meta( $id, '_dcn_website', true ), 'merchant', 'merchant_fallback' );
		}
	}
	if ( '' === $out['url'] && 'invalid' === $out['link_kind'] && ( $out['coupon_id'] || $out['store_id'] ) ) {
		$out['link_kind'] = 'internal'; // the button only leads back to a page on this site.
	}
	$cache[ $key ] = $out;
	return $out;
}

/** Host only, "www." removed: "alpha.example". */
function dcn_url_domain( $url ) {
	return strtolower( preg_replace( '#^www\.#', '', (string) wp_parse_url( (string) $url, PHP_URL_HOST ) ) );
}

/** The destination people see: the store's own website domain (the affiliate host is a network, not the store). */
function dcn_destination_domain( $store_id, $fallback_url = '' ) {
	$site = $store_id ? dcn_url_domain( get_post_meta( $store_id, '_dcn_website', true ) ) : '';
	return $site ? $site : ( $fallback_url ? dcn_url_domain( $fallback_url ) : null );
}

/* ---------- Product links (store-media.php, guides.php) ---------- */

/** Query keys that carry a real referral. UTM tags alone only label traffic - they earn nothing. */
function dcn_affiliate_query_keys() {
	return (array) apply_filters( 'dcn_affiliate_query_keys', array( 'ref', 'aff', 'affiliate', 'sca_ref', 'aff_id', 'affid', 'irclickid' ) );
}

/** Does this URL carry a referral parameter (not only UTM)? */
function dcn_url_has_referral( $url ) {
	$query = (string) wp_parse_url( (string) $url, PHP_URL_QUERY );
	if ( '' === $query ) {
		return false;
	}
	parse_str( $query, $params );
	foreach ( (array) $params as $k => $v ) {
		if ( is_scalar( $v ) && '' !== (string) $v && in_array( strtolower( (string) $k ), dcn_affiliate_query_keys(), true ) ) {
			return true;
		}
	}
	return false;
}

/**
 * What kind of link a product button has.
 *
 * @return array link_kind, target_source.
 */
function dcn_classify_product_link( $store_id, $href ) {
	$href = (string) $href;
	if ( preg_match( '#/go/(c|s)/(\d+)/?#', (string) wp_parse_url( $href, PHP_URL_PATH ), $m ) || preg_match( '/dcn_go_type=(c|s)&(?:amp;)?dcn_go_id=(\d+)/', $href, $m ) ) {
		$r = dcn_resolve_target( $m[1], (int) $m[2] );
		return array( $r['link_kind'], $r['target_source'] );
	}
	if ( $store_id ) {
		$aff = dcn_clean_url( get_post_meta( $store_id, '_dcn_affiliate_url', true ) );
		if ( $aff && untrailingslashit( $aff ) === untrailingslashit( dcn_clean_url( $href ) ) ) {
			return array( 'affiliate', 'store_affiliate' );
		}
	}
	if ( dcn_url_has_referral( $href ) ) {
		return array( 'affiliate', 'product_affiliate' );
	}
	$site = $store_id ? dcn_url_domain( get_post_meta( $store_id, '_dcn_website', true ) ) : '';
	if ( $site && dcn_url_domain( $href ) === $site ) {
		return array( 'merchant', 'merchant_fallback' );
	}
	return array( 'unknown', null );
}

/* ---------- Button data ---------- */

/** The page we are on, in a few words (used for button_location). */
function dcn_page_type() {
	if ( is_front_page() ) {
		return 'home';
	}
	if ( is_singular( 'dcn_store' ) ) {
		return 'store';
	}
	if ( is_tax( 'dcn_category' ) ) {
		return 'category';
	}
	if ( is_search() ) {
		return 'search';
	}
	if ( is_singular( 'post' ) ) {
		return 'guide';
	}
	if ( is_page() ) {
		return 'listing';
	}
	return 'other';
}

/** Path of one of our /go/ links (no host): "/go/c/123/". */
function dcn_link_path( $url ) {
	$path  = (string) wp_parse_url( (string) $url, PHP_URL_PATH );
	$query = (string) wp_parse_url( (string) $url, PHP_URL_QUERY );
	if ( $query && preg_match( '/dcn_go_type=(c|s)&dcn_go_id=(\d+)/', $query, $m ) ) {
		return ( $path ? $path : '/' ) . '?dcn_go_type=' . $m[1] . '&dcn_go_id=' . $m[2];
	}
	return $path ? $path : null;
}

/**
 * The facts a button carries for the dataLayer.
 *
 * @param int    $coupon_id 0 for a store button.
 * @param int    $store_id  Store post ID.
 * @param string $link_url  Where the button points (a /go/ link or a direct link).
 * @param array  $over      Overrides (link_kind, target_source, label, offer_type ...).
 */
function dcn_track_data( $coupon_id, $store_id, $link_url = '', $over = array() ) {
	$coupon_id = absint( $coupon_id );
	$store_id  = absint( $store_id );
	$resolved  = $coupon_id ? dcn_resolve_target( 'c', $coupon_id ) : ( $store_id ? dcn_resolve_target( 's', $store_id ) : null );
	$type      = $coupon_id ? dcn_coupon_type( $coupon_id ) : null;
	$expiry    = $coupon_id ? (string) get_post_meta( $coupon_id, '_dcn_expiry', true ) : '';
	$store     = $store_id ? get_post( $store_id ) : null;
	$data      = array(
		'store_id'           => $store_id ? (string) $store_id : null,
		'store_name'         => $store ? html_entity_decode( get_the_title( $store ), ENT_QUOTES, 'UTF-8' ) : null,
		'store_slug'         => $store ? $store->post_name : null,
		'coupon_id'          => $coupon_id ? (string) $coupon_id : null,
		'offer_type'         => $type,
		'expired'            => $coupon_id ? ( '' !== $expiry && $expiry < dcn_today() ) : null,
		'link_url'           => $link_url ? dcn_link_path( $link_url ) : null,
		'link_kind'          => $resolved ? $resolved['link_kind'] : 'unknown',
		'target_source'      => $resolved ? $resolved['target_source'] : null,
		'destination_domain' => $resolved && $resolved['url'] ? dcn_destination_domain( $store_id, $resolved['url'] ) : null,
		'label'              => $type ? dcn_button_label( $type ) : null,
	);
	foreach ( $over as $k => $v ) {
		if ( array_key_exists( $k, $data ) ) {
			$data[ $k ] = $v;
		}
	}
	return $data;
}

/** ' data-dcn-track="{...}"' (escaped). */
function dcn_track_attr( $coupon_id, $store_id, $link_url = '', $over = array() ) {
	return ' data-dcn-track="' . esc_attr( wp_json_encode( dcn_track_data( $coupon_id, $store_id, $link_url, $over ) ) ) . '"';
}

/** Button kind for the click listener: deal | visit_store | product | go_to_store. */
function dcn_action_attr( $action ) {
	return ' data-dcn-action="' . esc_attr( $action ) . '"';
}

/* ---------- The marker GTM reads ---------- */

add_action( 'wp_enqueue_scripts', 'dcn_tracking_marker', 20 );
function dcn_tracking_marker() {
	if ( ! wp_script_is( 'dcenova-coupons', 'enqueued' ) ) {
		return;
	}
	$s   = dcn_coupon_settings();
	$cfg = array(
		'mode'    => $s['tracking_mode'],
		'schema'  => 'dcn_v1',
		'version' => DCN_VERSION,
		'page'    => dcn_page_type(),
		'reveal'  => $s['reveal'],
		'newTab'  => (bool) $s['new_tab'],
	);
	wp_add_inline_script( 'dcenova-coupons', 'window.dcnTracking=' . wp_json_encode( $cfg ) . ';window.dcnTrackingMode=' . wp_json_encode( $cfg['mode'] ) . ';', 'before' );
}

/* ---------- "Verified": the offer was checked against an official source ---------- */

/**
 * Where an offer comes from (2.14.1). Read from the meta each importer already sets, so older offers need no migration:
 * claude = found by Claude on the store's own website (tab "MÃ CLAUDE TÌM"); store_site = automatic deal seen on the
 * store's own website; network = listed by the affiliate network; partner = the owner's own code / offer from the brand's
 * affiliate program (main Google Sheet tab); '' = added by hand.
 */
function dcn_offer_origin( $coupon_id ) {
	// 2.14.2: the owner's own Sheet code comes first (one offer can carry several marks).
	if ( get_post_meta( $coupon_id, '_dcn_sheet', true ) ) {
		return 'partner';
	}
	if ( get_post_meta( $coupon_id, '_dcn_claude', true ) ) {
		return 'claude';
	}
	if ( get_post_meta( $coupon_id, '_dcn_auto', true ) ) {
		return 'store_site';
	}
	if ( get_post_meta( $coupon_id, '_dcn_net', true ) ) {
		return 'network';
	}
	return '';
}

/** How the date was set by hand on the offer screen ("manual") - see admin.php. */
function dcn_verify_src( $coupon_id ) {
	return (string) get_post_meta( $coupon_id, '_dcn_verify_src', true );
}

/** The owner's own code from the brand's affiliate program: shown with the "DCENOVA Code" label. */
function dcn_is_partner_code( $coupon_id ) {
	return 'partner' === dcn_offer_origin( $coupon_id ) && 'code' === dcn_coupon_type( $coupon_id );
}

/** Is a date within the last $days days? */
function dcn_within_days( $ymd, $days ) {
	return is_string( $ymd ) && '' !== $ymd && $ymd >= gmdate( 'Y-m-d', strtotime( dcn_today() . ' -' . (int) $days . ' days' ) );
}

/**
 * The green badge (2.16.0: it reads "Cart-tested"). Shown only when the offer was really tried:
 * - a code that went through in a real cart test in the last 7 days (cart-test log in the Google Sheet, see
 *   verification.php) - whatever the code's origin, the owner's own codes included;
 * - a date typed by hand on the offer screen ("I tried it myself"): for 7 days.
 * Being the owner's partner code, or being seen on the store's site, no longer gives the badge on its own: the line
 * under the offer still says where it comes from.
 */
function dcn_verified_badge( $coupon_id ) {
	if ( function_exists( 'dcn_cart_tested' ) && dcn_cart_tested( $coupon_id ) ) {
		return true;
	}
	if ( 'manual' === dcn_verify_src( $coupon_id ) ) {
		$date = (string) get_post_meta( $coupon_id, '_dcn_verified', true );
		return dcn_within_days( $date, function_exists( 'dcn_test_days' ) ? dcn_test_days() : 7 );
	}
	return false;
}

/**
 * The line under the offer that says where it comes from and when it was checked ('' without a date).
 * 2.16.0: followed by the cart test (" · Cart-tested Dec 14, 2026", or "Didn't apply in our cart test ...").
 */
function dcn_checked_label( $coupon_id ) {
	$label = dcn_origin_label( $coupon_id );
	$test  = function_exists( 'dcn_test_note' ) ? dcn_test_note( $coupon_id ) : '';
	if ( '' === $test ) {
		return $label;
	}
	if ( 'claude' === dcn_offer_origin( $coupon_id ) && 0 === strpos( $test, 'Cart-tested' ) ) {
		$label = str_replace( ' Apply it at checkout to confirm.', '', $label ); // it was confirmed in a cart
	}
	return '' === $label ? $test : rtrim( $label, '.' ) . ' · ' . $test;
}

/** Where the offer comes from and when it was last seen (the part before the cart test). */
function dcn_origin_label( $coupon_id ) {
	$date   = (string) get_post_meta( $coupon_id, '_dcn_verified', true );
	$origin = dcn_offer_origin( $coupon_id );
	if ( '' === $date && 'partner' === $origin ) {
		$date = get_the_date( 'Y-m-d', $coupon_id );
	}
	if ( '' === $date ) {
		return '';
	}
	$when = dcn_format_date( $date );
	if ( 'manual' === dcn_verify_src( $coupon_id ) ) {
		return 'Tried by our team ' . $when; // 2.16.0: a date typed by hand = the owner tried the code
	}
	switch ( $origin ) {
		case 'partner':
			return ( 'code' === dcn_coupon_type( $coupon_id ) ? 'Official partner code' : 'Official partner offer' ) . ' · added ' . $when;
		case 'claude':
			$store = (int) get_post_meta( $coupon_id, '_dcn_store_id', true );
			$name  = $store ? html_entity_decode( get_the_title( $store ), ENT_QUOTES, 'UTF-8' ) : 'the store';
			return sprintf( 'Found on %s\'s website %s. Apply it at checkout to confirm.', $name, $when );
		case 'store_site':
			return 'Seen on store site ' . $when;
		case 'network':
			$net = (string) get_post_meta( $coupon_id, '_dcn_net', true );
			return 'Listed by ' . ( function_exists( 'dcn_net_label' ) && $net ? dcn_net_label( $net ) : 'the affiliate network' ) . ' ' . $when;
	}
	return 'Updated ' . $when;
}
